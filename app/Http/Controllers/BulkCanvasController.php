<?php

namespace App\Http\Controllers;

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Services\BulkAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class BulkCanvasController extends Controller
{
    private const MAX_IMAGE_BYTES = 26214400; // 25 MB

    public function __construct(
        private readonly BulkAiService $bulkAiService,
    ) {}

    /**
     * Generate (or reuse/regenerate) a Google Canvas share link for a saved bulk draft.
     */
    public function createLink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'draft_id' => ['required', 'integer', 'exists:local_drafts,id'],
            'regenerate' => ['nullable', 'boolean'],
        ]);

        /** @var LocalDraft $draft */
        $draft = LocalDraft::query()->findOrFail((int) $validated['draft_id']);
        if ($draft->kind !== 'bulk') {
            return response()->json([
                'ok' => false,
                'message' => 'Link Google Canvas hanya tersedia untuk draft Bulk Post.',
            ], 422);
        }

        $regenerate = (bool) ($validated['regenerate'] ?? false);
        $payload = is_array($draft->payload) ? $draft->payload : [];
        $changed = false;

        $nonce = trim((string) ($payload['canvas_nonce'] ?? ''));
        if ($regenerate || $nonce === '') {
            $nonce = Str::random(32);
            $payload['canvas_nonce'] = $nonce;
            $changed = true;
        }

        $assetId = trim((string) ($payload['manual_asset_id'] ?? ($payload['uploaded_asset_info']['asset_id'] ?? '')));
        if ($assetId === '' || ! Str::isUuid($assetId)) {
            $assetId = (string) Str::uuid();
            $payload['manual_asset_id'] = $assetId;
            $changed = true;
        }

        if ($changed) {
            $draft->update(['payload' => $payload]);
            $draft = $draft->fresh();
        }

        $token = 'cbd_'.$draft->id.'_'.$nonce;
        $stats = $this->summarizeDraft($draft);
        $canvasUrl = $this->draftUrlWithToken($draft->id, $token);
        $uploadByTokenUrl = route('api.ext.bulk_canvas.upload_by_token').'?token='.urlencode($token);
        $referenceUrl = $stats['has_reference']
            ? route('api.ext.bulk_canvas.reference', ['draftOrToken' => $draft->id]).'?token='.urlencode($token)
            : null;

        return response()->json([
            'ok' => true,
            'draft_id' => (int) $draft->id,
            'token' => $token,
            'canvas_url' => $canvasUrl,
            'upload_url' => $canvasUrl,
            'upload_by_token_url' => $uploadByTokenUrl,
            'reference_url' => $referenceUrl,
            'total_items' => $stats['total_items'],
            'missing_count' => $stats['missing_count'],
            'ready_count' => $stats['ready_count'],
            'published_count' => $stats['published_count'],
        ]);
    }

    /**
     * Public CORS endpoint (GET /api/ext/bulk-canvas/{draftOrToken}?token=...) consumed by Google Canvas app
     * to fetch the list of bulk post items that do not have an image yet along with upload tokens/URLs per post.
     */
    public function show(Request $request, string $draftOrToken): JsonResponse
    {
        $resolved = $this->resolveDraftFromRequest($request, $draftOrToken);
        if (! $resolved['ok']) {
            return response()->json([
                'ok' => false,
                'message' => $resolved['message'],
            ], $resolved['status']);
        }

        /** @var LocalDraft $draft */
        $draft = $resolved['draft'];
        $draft->reconcileDeletedGalleryMedia(null, true);
        $draft = $draft->fresh() ?? $draft;
        $token = $resolved['token'];
        $payload = is_array($draft->payload) ? $draft->payload : [];
        $stats = $this->summarizeDraft($draft);
        $imagePrompt = trim((string) ($payload['image_prompt'] ?? ''));
        $fixedRules = trim((string) ($payload['fixed_rules'] ?? ''));

        $allItems = [];
        $missingItems = [];

        foreach ((array) ($payload['batch_items'] ?? []) as $idx => $rawItem) {
            if (! is_array($rawItem)) {
                continue;
            }
            $serialized = $this->serializeCanvasItem($rawItem, $idx, $imagePrompt, $fixedRules, $payload, $draft->id, $token);
            $allItems[] = $serialized;
            if ($serialized['needs_image']) {
                $missingItems[] = $serialized;
            }
        }

        $endpointUrl = $this->draftUrlWithToken($draft->id, $token);

        return response()->json([
            'ok' => true,
            'draft_id' => (int) $draft->id,
            'draft_title' => (string) $draft->title,
            'workspace_id' => $draft->profile_id,
            'token' => $token,
            'endpoint_url' => $endpointUrl,
            'upload_url' => $endpointUrl,
            'upload_by_token_url' => route('api.ext.bulk_canvas.upload_by_token').'?token='.urlencode($token),
            'reference_image_url' => $stats['has_reference']
                ? route('api.ext.bulk_canvas.reference', ['draftOrToken' => $draft->id]).'?token='.urlencode($token)
                : null,
            'image_prompt' => $imagePrompt,
            'fixed_rules' => $fixedRules,
            'total_items' => $stats['total_items'],
            'missing_count' => $stats['missing_count'],
            'ready_count' => $stats['ready_count'],
            'published_count' => $stats['published_count'],
            'items' => $missingItems,
            'all_items' => $allItems,
            'gallery_url' => route('gallery.index'),
        ]);
    }

    /**
     * Serve reference image associated with the bulk draft (CORS-enabled via ExternalApiCors).
     */
    public function referenceImage(Request $request, string $draftOrToken): HttpResponse
    {
        $resolved = $this->resolveDraftFromRequest($request, $draftOrToken);
        if (! $resolved['ok']) {
            abort($resolved['status'] === 401 ? 401 : 404);
        }

        /** @var LocalDraft $draft */
        $draft = $resolved['draft'];
        $payload = is_array($draft->payload) ? $draft->payload : [];
        $refInfo = is_array($payload['uploaded_asset_info'] ?? null) ? $payload['uploaded_asset_info'] : [];
        $assetId = (string) ($refInfo['asset_id'] ?? '');
        $refFile = basename((string) ($refInfo['reference_file'] ?? ''));

        if ($assetId === '' || ! Str::isUuid($assetId) || $refFile === '') {
            abort(404);
        }

        $path = 'bulk_assets/'.$assetId.'/'.$refFile;
        if (! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        $ext = strtolower(pathinfo($refFile, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return response((string) Storage::disk('local')->get($path), 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Upload using only the token (POST /api/ext/bulk-canvas/upload via ?token=, Bearer header, or JSON token).
     */
    public function uploadByToken(Request $request): JsonResponse
    {
        return $this->handleUpload($request, null, null);
    }

    /**
     * Upload directly to one post item inside the draft (POST /api/ext/bulk-canvas/{draftOrToken}/posts/{itemUid}).
     */
    public function uploadToPost(Request $request, string $draftOrToken, string $itemUid): JsonResponse
    {
        return $this->handleUpload($request, $draftOrToken, $itemUid);
    }

    /**
     * Public CORS endpoint (POST /api/ext/bulk-canvas/{draftOrToken}) that receives generated image(s)
     * incrementally from Google Canvas, auto-saves to Galeri (`media_assets`), and binds them to the draft items.
     */
    public function upload(Request $request, string $draftOrToken): JsonResponse
    {
        return $this->handleUpload($request, $draftOrToken, null);
    }

    private function handleUpload(Request $request, ?string $draftOrToken, ?string $routeItemUid): JsonResponse
    {
        $resolved = $this->resolveDraftFromRequest($request, $draftOrToken);
        if (! $resolved['ok']) {
            return response()->json([
                'ok' => false,
                'message' => $resolved['message'],
            ], $resolved['status']);
        }

        /** @var LocalDraft $resolvedDraft */
        $resolvedDraft = $resolved['draft'];

        $incoming = $this->extractIncomingImageEntries($request, $routeItemUid);
        if ($incoming === []) {
            return response()->json([
                'ok' => false,
                'message' => 'Kirim minimal 1 gambar valid (image_base64, images_base64, multipart image/file, atau image_url).',
            ], 422);
        }

        $result = DB::transaction(function () use ($resolvedDraft, $incoming): array {
            /** @var LocalDraft|null $draft */
            $draft = LocalDraft::query()->lockForUpdate()->find($resolvedDraft->id);
            if (! $draft) {
                return ['ok' => false, 'status' => 404, 'message' => 'Draft tidak ditemukan.'];
            }

            $payload = is_array($draft->payload) ? $draft->payload : [];
            $assetId = trim((string) ($payload['manual_asset_id'] ?? ($payload['uploaded_asset_info']['asset_id'] ?? '')));
            if ($assetId === '' || ! Str::isUuid($assetId)) {
                $assetId = (string) Str::uuid();
                $payload['manual_asset_id'] = $assetId;
            }

            $batchItems = is_array($payload['batch_items'] ?? null) ? array_values($payload['batch_items']) : [];
            $recentUploads = is_array($payload['canvas_recent_uploads'] ?? null) ? array_values($payload['canvas_recent_uploads']) : [];
            $savedRecords = [];

            foreach ($incoming as $seq => $entry) {
                $bytes = $entry['bytes'];
                $ext = $entry['ext'];
                $origName = $entry['orig_name'];

                $targetIdx = $this->findMatchingItemIndex($batchItems, $entry['item_uid'], $entry['index']);
                $targetItem = $targetIdx !== null && is_array($batchItems[$targetIdx] ?? null)
                    ? $batchItems[$targetIdx]
                    : [];

                $renamedName = $this->resolveFormattedFilename(
                    $payload,
                    $targetItem,
                    $targetIdx ?? $seq,
                    $ext,
                    (string) ($entry['filename'] !== '' ? $entry['filename'] : pathinfo($origName, PATHINFO_FILENAME))
                );

                $fileSlug = Str::limit(pathinfo($renamedName, PATHINFO_FILENAME), 50, '') ?: 'canvas-'.($seq + 1);
                $storedFile = $fileSlug.'-'.Str::lower(Str::random(4)).'.'.$ext;
                $diskPath = 'bulk_assets/'.$assetId.'/'.$storedFile;

                Storage::disk('local')->put($diskPath, $bytes);

                $assetAttrs = [
                    'asset_id' => $assetId,
                    'stored_file' => $storedFile,
                    'disk_path' => $diskPath,
                    'original_name' => $origName,
                    'renamed_name' => $renamedName,
                    'mime_type' => $entry['mime'],
                    'source_type' => 'gemini_canvas',
                ];
                if ($draft->user_id && Schema::hasColumn('media_assets', 'user_id')) {
                    $assetAttrs['user_id'] = $draft->user_id;
                }
                if ($draft->profile_id && Schema::hasColumn('media_assets', 'workspace_id')) {
                    $assetAttrs['workspace_id'] = $draft->profile_id;
                }

                $asset = MediaAsset::recordAsset($assetAttrs, $bytes);
                $previewUrl = route('api.bulk.preview', ['assetId' => $assetId, 'file' => $storedFile]);

                $matchedUid = null;
                $matchedIndex = null;
                if ($targetIdx !== null) {
                    $batchItems[$targetIdx]['asset_id'] = $assetId;
                    $batchItems[$targetIdx]['manual_file'] = $storedFile;
                    $batchItems[$targetIdx]['generated_file'] = $storedFile;
                    $batchItems[$targetIdx]['media_asset_id'] = $asset?->id;
                    $batchItems[$targetIdx]['preview_url'] = $previewUrl;
                    $batchItems[$targetIdx]['filename'] = $renamedName;
                    $batchItems[$targetIdx]['status'] = 'ready';
                    $batchItems[$targetIdx]['error'] = '';
                    unset($batchItems[$targetIdx]['media_deleted']);

                    $matchedUid = (string) ($batchItems[$targetIdx]['uid'] ?? '');
                    $matchedIndex = (int) ($batchItems[$targetIdx]['index'] ?? ($targetIdx + 1));
                }

                $record = [
                    'item_uid' => $matchedUid,
                    'index' => $matchedIndex,
                    'media_asset_id' => $asset?->id,
                    'asset_id' => $assetId,
                    'stored_file' => $storedFile,
                    'filename' => $renamedName,
                    'preview_url' => $previewUrl,
                    'gallery_preview_url' => $asset ? route('gallery.preview', $asset) : $previewUrl,
                    'uploaded_at_wib' => now('Asia/Jakarta')->format('H:i:s').' WIB',
                ];
                $savedRecords[] = $record;
                array_unshift($recentUploads, $record);
            }

            $payload['batch_items'] = $batchItems;
            $payload['canvas_recent_uploads'] = array_slice($recentUploads, 0, 20);
            $draft->update([
                'payload' => $payload,
                'items_count' => max(1, count($batchItems)),
            ]);

            $stats = $this->summarizeDraft($draft->fresh());

            return [
                'ok' => true,
                'status' => 201,
                'draft_id' => (int) $draft->id,
                'saved_count' => count($savedRecords),
                'items' => $savedRecords,
                'item' => $savedRecords[0] ?? null,
                'media_asset_id' => $savedRecords[0]['media_asset_id'] ?? null,
                'preview_url' => $savedRecords[0]['preview_url'] ?? null,
                'total_items' => $stats['total_items'],
                'missing_count' => $stats['missing_count'],
                'ready_count' => $stats['ready_count'],
                'published_count' => $stats['published_count'],
                'message' => count($savedRecords).' gambar dari Google Canvas tersimpan ke Galeri & draft Bulk Post.',
            ];
        });

        $httpStatus = (int) ($result['status'] ?? 201);
        unset($result['status']);

        return response()->json($result, $httpStatus);
    }

    private function draftUrlWithToken(int $draftId, string $token): string
    {
        return route('api.ext.bulk_canvas.show', ['draftOrToken' => $draftId]).'?token='.urlencode($token);
    }

    /**
     * Resolve draft and token from path (`cbd_...` or numeric `{draft_id}`) + query/Bearer/header/body token.
     *
     * @return array{ok:bool, status:int, message:string, draft?:LocalDraft, token?:string}
     */
    private function resolveDraftFromRequest(Request $request, ?string $draftOrToken = null): array
    {
        if (! LocalDraft::tableReady()) {
            return ['ok' => false, 'status' => 404, 'message' => 'Link draft Google Canvas tidak valid atau sudah kedaluwarsa.'];
        }

        $pathParam = trim((string) ($draftOrToken ?? ''));
        $tokenCandidates = [
            trim((string) $request->query('token', '')),
            str_starts_with($pathParam, 'cbd_') ? $pathParam : '',
            trim((string) ($request->bearerToken() ?? '')),
            trim((string) $request->header('X-Extension-Token', '')),
            trim((string) $request->header('X-Canvas-Token', '')),
            trim((string) $request->header('X-API-Key', '')),
            trim((string) $request->input('token', '')),
        ];

        $token = '';
        foreach ($tokenCandidates as $cand) {
            if ($cand !== '') {
                $token = $cand;
                break;
            }
        }

        if ($token === '') {
            return ['ok' => false, 'status' => 401, 'message' => 'Token draft Google Canvas wajib disertakan (query ?token= atau Bearer token).'];
        }

        if (! preg_match('/^cbd_(\d+)_([A-Za-z0-9]{16,64})$/', $token, $m)) {
            return ['ok' => false, 'status' => 404, 'message' => 'Link atau token draft Google Canvas tidak valid atau sudah kedaluwarsa.'];
        }

        $tokenDraftId = (int) $m[1];
        $nonce = $m[2];

        if ($pathParam !== '' && ctype_digit($pathParam) && (int) $pathParam !== $tokenDraftId) {
            return ['ok' => false, 'status' => 404, 'message' => 'Token tidak cocok dengan ID draft yang diminta.'];
        }

        $draft = LocalDraft::query()->where('kind', 'bulk')->find($tokenDraftId);
        if (! $draft) {
            return ['ok' => false, 'status' => 404, 'message' => 'Link draft Google Canvas tidak valid atau sudah kedaluwarsa.'];
        }

        $storedNonce = (string) ($draft->payload['canvas_nonce'] ?? '');
        if ($storedNonce === '' || ! hash_equals($storedNonce, $nonce)) {
            return ['ok' => false, 'status' => 404, 'message' => 'Link draft Google Canvas tidak valid atau sudah kedaluwarsa.'];
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => '',
            'draft' => $draft,
            'token' => $token,
        ];
    }

    /**
     * @return array{total_items:int, missing_count:int, ready_count:int, published_count:int, has_reference:bool}
     */
    private function summarizeDraft(LocalDraft $draft): array
    {
        $payload = is_array($draft->payload) ? $draft->payload : [];
        $items = is_array($payload['batch_items'] ?? null) ? $payload['batch_items'] : [];

        $missing = 0;
        $ready = 0;
        $published = 0;

        foreach ($items as $it) {
            if (! is_array($it)) {
                continue;
            }
            $st = (string) ($it['status'] ?? 'pending');
            $hasImg = trim((string) ($it['generated_file'] ?? '')) !== '' || trim((string) ($it['manual_file'] ?? '')) !== '';
            if ($st === 'published') {
                $published++;
            } elseif ($hasImg) {
                $ready++;
            } else {
                $missing++;
            }
        }

        $refInfo = is_array($payload['uploaded_asset_info'] ?? null) ? $payload['uploaded_asset_info'] : [];
        $refAssetId = (string) ($refInfo['asset_id'] ?? '');
        $refFile = basename((string) ($refInfo['reference_file'] ?? ''));
        $hasRef = $refAssetId !== '' && Str::isUuid($refAssetId) && $refFile !== ''
            && Storage::disk('local')->exists('bulk_assets/'.$refAssetId.'/'.$refFile);

        return [
            'total_items' => count($items),
            'missing_count' => $missing,
            'ready_count' => $ready,
            'published_count' => $published,
            'has_reference' => $hasRef,
        ];
    }

    /**
     * @param  array<string, mixed>  $rawItem
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function serializeCanvasItem(
        array $rawItem,
        int $offset,
        string $imagePrompt,
        string $fixedRules,
        array $payload = [],
        ?int $draftId = null,
        string $token = ''
    ): array {
        $status = (string) ($rawItem['status'] ?? 'pending');
        $hasImage = trim((string) ($rawItem['generated_file'] ?? '')) !== ''
            || trim((string) ($rawItem['manual_file'] ?? '')) !== '';
        $needsImage = $status !== 'published' && ! $hasImage;

        $vars = is_array($rawItem['variables'] ?? null) ? $rawItem['variables'] : [];
        $keyword = trim((string) ($vars['keyword'] ?? $vars['kata_kunci'] ?? ''));
        $title = trim((string) ($rawItem['title'] ?? ''));
        $caption = trim((string) ($rawItem['caption'] ?? ''));

        $accs = is_array($rawItem['accounts'] ?? null) && $rawItem['accounts'] !== []
            ? $rawItem['accounts']
            : (is_array($rawItem['account'] ?? null) ? [$rawItem['account']] : []);
        $firstAcc = $accs[0] ?? [];
        $platform = strtolower((string) ($firstAcc['platform'] ?? 'instagram'));
        $platformLabel = count($accs) > 1
            ? collect($accs)->pluck('platform_label')->filter()->implode(' + ')
            : (string) ($firstAcc['platform_label'] ?? ucfirst($platform));
        $accountName = count($accs) > 1
            ? collect($accs)->pluck('display_name')->filter()->implode(', ')
            : (string) ($firstAcc['display_name'] ?? '');

        $formattedFilename = $this->resolveFormattedFilename($payload, $rawItem, $offset, 'png');
        $uid = (string) ($rawItem['uid'] ?? 'item-'.($offset + 1));
        $itemUploadUrl = ($draftId && $token !== '')
            ? route('api.ext.bulk_canvas.upload_item', ['draftOrToken' => $draftId, 'itemUid' => $uid]).'?token='.urlencode($token)
            : '';

        $promptParts = [];
        if ($imagePrompt !== '') {
            $promptParts[] = $this->bulkAiService->interpolateAndSpin($imagePrompt, $vars);
        } elseif ($keyword !== '') {
            $promptParts[] = "Buat gambar promosi media sosial yang menarik untuk topik: {$keyword}".($title !== '' ? " ({$title})" : '');
        } elseif ($title !== '' || $caption !== '') {
            $promptParts[] = 'Buat gambar promosi media sosial untuk: '.Str::limit($title !== '' ? $title : $caption, 140);
        }
        if ($fixedRules !== '') {
            $promptParts[] = 'Elemen wajib dipertahankan: '.$this->bulkAiService->interpolateAndSpin($fixedRules, $vars);
        }

        return [
            'uid' => $uid,
            'index' => (int) ($rawItem['index'] ?? ($offset + 1)),
            'keyword' => $keyword,
            'variables' => $vars,
            'platform' => $platform,
            'platform_label' => $platformLabel,
            'account_name' => $accountName,
            'title' => $title,
            'caption' => $caption,
            'hashtags' => (string) ($rawItem['hashtags'] ?? ''),
            'filename' => $formattedFilename,
            'scheduled_at' => (string) ($rawItem['scheduled_at'] ?? ''),
            'status' => $status,
            'has_image' => $hasImage,
            'needs_image' => $needsImage,
            'preview_url' => (string) ($rawItem['preview_url'] ?? ''),
            'token' => $token,
            'upload_url' => $itemUploadUrl,
            'suggested_prompt' => implode(' ', array_filter($promptParts)),
        ];
    }

    /**
     * Enforce Tab 2 Format Nama File (item.filename or draft filename_prompt template) so generated Gemini images
     * always follow the configured naming rule before optional generic fallbacks.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $rawItem
     */
    private function resolveFormattedFilename(
        array $payload,
        array $rawItem,
        int $offset,
        string $ext = 'png',
        string $fallbackIncoming = ''
    ): string {
        $existingFilename = trim((string) ($rawItem['filename'] ?? ''));
        if ($existingFilename !== '' && ! preg_match('/\{[a-zA-Z0-9_|]+\}/', $existingFilename)) {
            return $this->bulkAiService->sanitizeFilename($existingFilename, $ext);
        }

        $accs = is_array($rawItem['accounts'] ?? null) && $rawItem['accounts'] !== []
            ? $rawItem['accounts']
            : (is_array($rawItem['account'] ?? null) ? [$rawItem['account']] : []);
        $platform = strtolower((string) ($accs[0]['platform'] ?? 'default'));

        $tplFilename = '';
        $platTpls = is_array($payload['platform_templates'] ?? null) ? $payload['platform_templates'] : [];
        if (! empty($platTpls[$platform]['custom']) && trim((string) ($platTpls[$platform]['filename'] ?? '')) !== '') {
            $tplFilename = trim((string) $platTpls[$platform]['filename']);
        } elseif (trim((string) ($payload['default_template']['filename'] ?? '')) !== '') {
            $tplFilename = trim((string) $payload['default_template']['filename']);
        } elseif (trim((string) ($payload['filename_prompt'] ?? '')) !== '') {
            $tplFilename = trim((string) $payload['filename_prompt']);
        } elseif ($existingFilename !== '') {
            $tplFilename = $existingFilename;
        }

        $vars = [];
        foreach ((array) ($rawItem['variables'] ?? []) as $k => $v) {
            $vars[(string) $k] = (string) $v;
        }
        $idxNum = (int) ($rawItem['index'] ?? ($offset + 1));
        $vars['index'] = $vars['index'] ?? str_pad((string) $idxNum, 2, '0', STR_PAD_LEFT);
        $vars['no'] = $vars['no'] ?? (string) $idxNum;

        if ($tplFilename !== '') {
            $interpolated = trim($this->bulkAiService->interpolateAndSpin($tplFilename, $vars));
            if ($interpolated !== '') {
                return $this->bulkAiService->sanitizeFilename($interpolated, $ext);
            }
        }

        $keyword = trim((string) ($vars['keyword'] ?? $vars['kata_kunci'] ?? ''));
        $rawFallback = $fallbackIncoming !== ''
            ? $fallbackIncoming
            : ($keyword !== '' ? "{$keyword}-{$vars['index']}" : "canvas-{$vars['index']}");

        return $this->bulkAiService->sanitizeFilename($rawFallback, $ext);
    }

    /**
     * @param  array<int, array<string, mixed>>  $batchItems
     */
    private function findMatchingItemIndex(array $batchItems, ?string $itemUid, ?int $itemIndex): ?int
    {
        if ($itemUid !== null && $itemUid !== '') {
            foreach ($batchItems as $i => $it) {
                if ((string) ($it['uid'] ?? '') === $itemUid) {
                    return $i;
                }
            }
        }

        if ($itemIndex !== null && $itemIndex > 0) {
            foreach ($batchItems as $i => $it) {
                if ((int) ($it['index'] ?? 0) === $itemIndex) {
                    return $i;
                }
            }
        }

        // Default fallback: first non-published item without an assigned image
        foreach ($batchItems as $i => $it) {
            $st = (string) ($it['status'] ?? 'pending');
            $hasImg = trim((string) ($it['generated_file'] ?? '')) !== '' || trim((string) ($it['manual_file'] ?? '')) !== '';
            if ($st !== 'published' && ! $hasImg) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Extract 1 or multiple uploaded/base64/URL image payloads from JSON or multipart requests.
     *
     * @return array<int, array{bytes:string, mime:string, ext:string, orig_name:string, item_uid:?string, index:?int, filename:string}>
     */
    private function extractIncomingImageEntries(Request $request, ?string $routeItemUid = null): array
    {
        $entries = [];
        $fallbackUid = trim((string) ($routeItemUid ?? ''));
        $defaultUid = trim((string) ($request->input('item_uid') ?? $request->input('uid') ?? $fallbackUid));
        $defaultIndex = is_numeric($request->input('index')) ? (int) $request->input('index') : null;
        $defaultFilename = trim((string) ($request->input('filename') ?? $request->input('name') ?? ''));

        // 1. Structured batch array: items: [{ item_uid, index, image_base64, image_url, filename }]
        $rawItems = $request->input('items');
        if (is_array($rawItems)) {
            foreach (array_slice($rawItems, 0, 25) as $idx => $row) {
                if (! is_array($row)) {
                    continue;
                }
                $uid = trim((string) ($row['item_uid'] ?? $row['uid'] ?? ''));
                $rowIdx = is_numeric($row['index'] ?? null) ? (int) $row['index'] : null;
                $fname = trim((string) ($row['filename'] ?? $row['name'] ?? ''));
                $parsed = $this->decodeImageSource($row['image_base64'] ?? ($row['data'] ?? null), $row['image_url'] ?? null, $fname, $idx + 1);
                if ($parsed !== null) {
                    $parsed['item_uid'] = $uid !== '' ? $uid : null;
                    $parsed['index'] = $rowIdx;
                    $parsed['filename'] = $fname;
                    $entries[] = $parsed;
                }
            }
        }

        // 2. Multipart files (`images[]`, `files[]`, `image`, `file`)
        foreach (['images', 'files', 'image', 'file'] as $key) {
            if (! $request->hasFile($key)) {
                continue;
            }
            $fileOrList = $request->file($key);
            $list = is_array($fileOrList) ? $fileOrList : [$fileOrList];
            foreach ($list as $idx => $file) {
                if (! $file instanceof UploadedFile || ! $file->isValid()) {
                    continue;
                }
                $bytes = @file_get_contents($file->getRealPath() ?: $file->getPathname());
                $validated = is_string($bytes) ? $this->validateImageBytes($bytes) : null;
                if ($validated !== null) {
                    $entries[] = [
                        'bytes' => $bytes,
                        'mime' => $validated['mime'],
                        'ext' => $validated['ext'],
                        'orig_name' => $file->getClientOriginalName() ?: ('gemini-canvas-'.($idx + 1).'.'.$validated['ext']),
                        'item_uid' => $defaultUid !== '' ? $defaultUid : null,
                        'index' => $defaultIndex,
                        'filename' => $defaultFilename,
                    ];
                }
            }
        }

        // 3. Single or array JSON base64 / URL fields (`image_base64`, `images_base64[]`, `image_url`, `image_urls[]`)
        if ($request->filled('image_base64') || $request->filled('image_url')) {
            $parsed = $this->decodeImageSource($request->input('image_base64'), $request->input('image_url'), $defaultFilename, 1);
            if ($parsed !== null) {
                $parsed['item_uid'] = $defaultUid !== '' ? $defaultUid : null;
                $parsed['index'] = $defaultIndex;
                $parsed['filename'] = $defaultFilename;
                $entries[] = $parsed;
            }
        }

        if (is_array($request->input('images_base64'))) {
            foreach (array_slice($request->input('images_base64'), 0, 25) as $idx => $b64) {
                $uid = is_array($b64) ? trim((string) ($b64['item_uid'] ?? $b64['uid'] ?? '')) : $defaultUid;
                $rowIdx = is_array($b64) && is_numeric($b64['index'] ?? null) ? (int) $b64['index'] : $defaultIndex;
                $fname = is_array($b64) ? trim((string) ($b64['filename'] ?? $b64['name'] ?? '')) : $defaultFilename;
                $parsed = $this->decodeImageSource($b64, null, $fname, $idx + 1);
                if ($parsed !== null) {
                    $parsed['item_uid'] = $uid !== '' ? $uid : null;
                    $parsed['index'] = $rowIdx;
                    $parsed['filename'] = $fname;
                    $entries[] = $parsed;
                }
            }
        }

        return $entries;
    }

    /**
     * @return array{bytes:string, mime:string, ext:string, orig_name:string}|null
     */
    private function decodeImageSource(mixed $base64Input, mixed $urlInput, string $hintFilename, int $seq): ?array
    {
        $raw = '';
        $filename = $hintFilename;

        if (is_array($base64Input)) {
            $raw = trim((string) ($base64Input['data'] ?? $base64Input['base64'] ?? ''));
            if ($filename === '') {
                $filename = trim((string) ($base64Input['filename'] ?? $base64Input['name'] ?? ''));
            }
        } elseif (is_string($base64Input)) {
            $raw = trim($base64Input);
        }

        if ($raw !== '') {
            if (preg_match('/^data:image\/[a-zA-Z0-9.+-]+;base64,(.+)$/s', $raw, $m)) {
                $raw = $m[1];
            }
            $decoded = base64_decode(preg_replace('/\s+/', '', $raw) ?: '', true);
            $validated = is_string($decoded) ? $this->validateImageBytes($decoded) : null;
            if ($validated !== null) {
                return [
                    'bytes' => $decoded,
                    'mime' => $validated['mime'],
                    'ext' => $validated['ext'],
                    'orig_name' => $filename !== '' ? basename($filename) : "gemini-canvas-{$seq}.{$validated['ext']}",
                ];
            }
        }

        $url = is_string($urlInput) ? trim($urlInput) : '';
        if ($url !== '') {
            $parsed = parse_url($url);
            $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
            $host = strtolower((string) ($parsed['host'] ?? ''));
            if (in_array($scheme, ['http', 'https'], true) && $host !== '' && ! in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
                $resolvedIp = @gethostbyname($host);
                $isPublicIp = is_string($resolvedIp) && filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
                if ($isPublicIp) {
                    try {
                        $res = Http::timeout(20)->get($url);
                        if ($res->successful()) {
                            $bytes = $res->body();
                            $validated = $this->validateImageBytes($bytes);
                            if ($validated !== null) {
                                return [
                                    'bytes' => $bytes,
                                    'mime' => $validated['mime'],
                                    'ext' => $validated['ext'],
                                    'orig_name' => $filename !== '' ? basename($filename) : "gemini-canvas-{$seq}.{$validated['ext']}",
                                ];
                            }
                        }
                    } catch (Throwable) {
                        return null;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @return array{mime:string, ext:string}|null
     */
    private function validateImageBytes(string $bytes): ?array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_IMAGE_BYTES) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        if (! is_array($info) || empty($info['mime'])) {
            return null;
        }

        $mime = strtolower((string) $info['mime']);
        $ext = match ($mime) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'image/png' => 'png',
            default => '',
        };

        if ($ext === '') {
            return null;
        }

        return ['mime' => $mime, 'ext' => $ext];
    }
}
