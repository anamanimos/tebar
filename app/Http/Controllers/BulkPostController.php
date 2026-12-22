<?php

namespace App\Http\Controllers;

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Models\User;
use App\Services\BulkAiService;
use App\Services\MediaRetentionService;
use App\Services\SpreadsheetReaderService;
use App\Services\TebarAccountService;
use App\Services\TebarPostService;
use App\Services\TelegramStorageService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;
use ZipArchive;

class BulkPostController extends Controller
{
    public function __construct(
        private readonly TebarAccountService $accountService,
        private readonly TebarPostService $postService,
        private readonly SpreadsheetReaderService $spreadsheetReader,
        private readonly BulkAiService $bulkAiService,
        private readonly TelegramStorageService $telegramStorage,
        private readonly MediaRetentionService $retentionService,
    ) {}

    /**
     * Render the dedicated Bulk Post AI Generator & Scheduler page (/posts/bulk).
     */
    public function index(Request $request): View|RedirectResponse
    {
        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $accountsPayload = $this->accountService->listAccounts($sessionKey, $sessionProfile, $request->boolean('refresh'));

        $activeWorkspaceId = trim((string) ($accountsPayload['profile_id'] ?? ''));
        if ($activeWorkspaceId === '') {
            $activeWorkspaceId = app(WorkspaceContextResolver::class)->activeWorkspaceId($request, $request->user());
        }

        $sessionAi = (array) $request->session()->get('tebar_bulk_ai', []);
        $effectiveAi = $this->bulkAiService->resolveConfig($sessionAi);

        $bulkDraftsCount = LocalDraft::tableReady()
            ? LocalDraft::query()->where('kind', 'bulk')->accessibleBy($request->user(), $activeWorkspaceId)->count()
            : 0;

        $initialDraft = null;
        $draftId = (int) $request->query('draft', 0);
        if ($draftId > 0 && LocalDraft::tableReady()) {
            $found = LocalDraft::query()->where('kind', 'bulk')->find($draftId);
            if ($found) {
                if ($activeWorkspaceId !== '' && ! $found->belongsToWorkspace($activeWorkspaceId)) {
                    return redirect()->route('posts.bulk')
                        ->with('toast', "Draft #{$draftId} milik workspace lain dan tidak dapat dibuka di workspace ini.");
                }
                if ($found->canBeAccessedBy($request->user(), $activeWorkspaceId !== '' ? $activeWorkspaceId : null)) {
                    $initialDraft = $found->toSummaryArray(true);
                }
            }
        }

        $activeAi = $effectiveAi['active'] ?? $effectiveAi['openai'];
        $settingsUserId = app(WorkspaceContextResolver::class)->effectiveSettingsUserId($activeWorkspaceId !== '' ? $activeWorkspaceId : null, $request->user());
        $autoDeletePolicy = $this->retentionService->resolveDefaultPolicy($settingsUserId, $activeWorkspaceId !== '' ? $activeWorkspaceId : null);

        return view('posts-bulk', [
            'payload' => $accountsPayload,
            'activeNav' => 'posts',
            'bulkDraftsCount' => $bulkDraftsCount,
            'initialDraft' => $initialDraft,
            'autoDeletePolicy' => $autoDeletePolicy,
            'autoDeleteOptions' => MediaRetentionService::compactOptions(),
            'aiUiConfig' => [
                'provider' => $effectiveAi['provider'],
                'provider_label' => (string) ($activeAi['label'] ?? BulkAiService::providerLabel((string) $effectiveAi['provider'])),
                'openai_base_url' => $effectiveAi['openai']['base_url'],
                'openai_text_model' => $effectiveAi['openai']['text_model'],
                'openai_image_model' => $effectiveAi['openai']['image_model'],
                'has_openai_key' => $effectiveAi['openai']['api_key'] !== '',
                'has_active_key' => ($activeAi['api_key'] ?? $activeAi['api_token'] ?? '') !== '' || ! ($activeAi['requires_api_key'] ?? true),
                'cloudflare_account_id' => $effectiveAi['cloudflare']['account_id'],
                'cloudflare_text_model' => $effectiveAi['cloudflare']['text_model'],
                'cloudflare_image_model' => $effectiveAi['cloudflare']['image_model'],
                'has_cloudflare_token' => $effectiveAi['cloudflare']['api_token'] !== '',
            ],
        ]);
    }

    /**
     * Save AI provider credentials & defaults (OpenAI-compatible & Cloudflare Workers AI) to `settings` table.
     */
    public function saveAiConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'in:openai,cloudflare'],
            'openai_base_url' => ['nullable', 'url', 'max:255'],
            'openai_api_key' => ['nullable', 'string', 'max:300'],
            'openai_text_model' => ['nullable', 'string', 'max:120'],
            'openai_image_model' => ['nullable', 'string', 'max:120'],
            'cloudflare_account_id' => ['nullable', 'string', 'max:120'],
            'cloudflare_api_token' => ['nullable', 'string', 'max:300'],
            'cloudflare_text_model' => ['nullable', 'string', 'max:150'],
            'cloudflare_image_model' => ['nullable', 'string', 'max:150'],
        ]);

        $pairs = [
            'ai.provider' => $validated['provider'],
        ];

        $optionalMap = [
            'openai_base_url' => ['key' => 'ai.openai.base_url', 'default' => 'https://api.openai.com/v1'],
            'openai_text_model' => ['key' => 'ai.openai.text_model', 'default' => 'gpt-4o-mini'],
            'openai_image_model' => ['key' => 'ai.openai.image_model', 'default' => 'gpt-image-1'],
            'cloudflare_account_id' => ['key' => 'ai.cloudflare.account_id', 'default' => ''],
            'cloudflare_text_model' => ['key' => 'ai.cloudflare.text_model', 'default' => '@cf/meta/llama-3.3-70b-instruct-fp8-fast'],
            'cloudflare_image_model' => ['key' => 'ai.cloudflare.image_model', 'default' => '@cf/runwayml/stable-diffusion-v1-5-img2img'],
        ];

        foreach ($optionalMap as $input => $meta) {
            if ($request->exists($input)) {
                $pairs[$meta['key']] = $validated[$input] ?? $meta['default'];
            }
        }

        if (trim((string) ($validated['openai_api_key'] ?? '')) !== '') {
            $pairs['ai.openai.api_key'] = trim((string) $validated['openai_api_key']);
        }

        if (trim((string) ($validated['cloudflare_api_token'] ?? '')) !== '') {
            $pairs['ai.cloudflare.api_token'] = trim((string) $validated['cloudflare_api_token']);
        }

        $resolver = app(\App\Services\WorkspaceContextResolver::class);
        $activeWs = $resolver->activeWorkspaceId($request, $request->user());
        $uid = $resolver->effectiveSettingsUserId($activeWs !== '' ? $activeWs : null, $request->user());
        if ($request->user() && $uid !== null && (int) $uid !== (int) $request->user()->id && ! $request->user()->isAdmin()) {
            return response()->json([
                'ok' => false,
                'message' => 'Pengaturan AI terikat ke pemilik workspace dan hanya dapat diubah oleh pemilik.',
            ], 403);
        }

        Setting::setMany($pairs, $uid);
        $request->session()->forget('tebar_bulk_ai');
        Cache::flush();

        $resolved = $this->bulkAiService->resolveConfig([], $uid);

        return response()->json([
            'ok' => true,
            'ai_config' => [
                'provider' => $resolved['provider'],
                'openai_base_url' => $resolved['openai']['base_url'],
                'openai_text_model' => $resolved['openai']['text_model'],
                'openai_image_model' => $resolved['openai']['image_model'],
                'has_openai_key' => $resolved['openai']['api_key'] !== '',
                'cloudflare_account_id' => $resolved['cloudflare']['account_id'],
                'cloudflare_text_model' => $resolved['cloudflare']['text_model'],
                'cloudflare_image_model' => $resolved['cloudflare']['image_model'],
                'has_cloudflare_token' => $resolved['cloudflare']['api_token'] !== '',
            ],
        ]);
    }

    /**
     * Parse an uploaded .xlsx or .csv file into rows for column mapping.
     */
    public function parseExcel(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        $ext = strtolower((string) $file->getClientOriginalExtension());

        try {
            $parsed = $this->spreadsheetReader->parseFile($this->resolveUploadedPath($file), $ext);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $e->getMessage()],
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'file_name' => $file->getClientOriginalName(),
            'columns_count' => $parsed['columns_count'],
            'total_rows' => $parsed['total_rows'],
            'raw_rows' => array_slice($parsed['raw_rows'], 0, 500),
        ]);
    }

    /**
     * Store the 1 reference image and optional Option-B transparent overlay PNG for a bulk batch.
     */
    public function uploadAssets(Request $request): JsonResponse
    {
        $request->validate([
            'reference_image' => ['required', 'image', 'max:15360'],
            'overlay_image' => ['nullable', 'image', 'max:10240'],
        ]);

        $assetId = (string) Str::uuid();
        $baseDir = 'bulk_assets/'.$assetId;

        $ref = $request->file('reference_image');
        $refExt = strtolower((string) ($ref->getClientOriginalExtension() ?: 'png'));
        if (! in_array($refExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $refExt = 'png';
        }
        $refName = 'reference.'.$refExt;

        try {
            $refBytes = $this->readUploadedBytes($ref);
            $refStoreMeta = $this->telegramStorage->putBytes(
                $baseDir.'/'.$refName,
                $refBytes,
                $ref->getClientOriginalName() ?: $refName,
                "TEBAR Reference ({$assetId})"
            );

            MediaAsset::recordAsset(array_merge([
                'asset_id' => $assetId,
                'stored_file' => $refName,
                'disk_path' => $baseDir.'/'.$refName,
                'original_name' => $ref->getClientOriginalName(),
                'renamed_name' => $refName,
                'source_type' => 'reference',
            ], $refStoreMeta), $refBytes);

            $overlayName = null;
            if ($request->hasFile('overlay_image')) {
                $ov = $request->file('overlay_image');
                $overlayName = 'overlay.png';
                $ovBytes = $this->readUploadedBytes($ov);
                $ovStoreMeta = $this->telegramStorage->putBytes(
                    $baseDir.'/'.$overlayName,
                    $ovBytes,
                    $ov->getClientOriginalName() ?: $overlayName,
                    "TEBAR Overlay ({$assetId})"
                );
                MediaAsset::recordAsset(array_merge([
                    'asset_id' => $assetId,
                    'stored_file' => $overlayName,
                    'disk_path' => $baseDir.'/'.$overlayName,
                    'original_name' => $ov->getClientOriginalName(),
                    'renamed_name' => $overlayName,
                    'source_type' => 'reference',
                ], $ovStoreMeta), $ovBytes);
            }
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $e->getMessage()],
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'asset_id' => $assetId,
            'reference_file' => $refName,
            'reference_ext' => $refExt,
            'reference_url' => route('api.bulk.preview', ['assetId' => $assetId, 'file' => $refName]),
            'overlay_file' => $overlayName,
            'overlay_url' => $overlayName ? route('api.bulk.preview', ['assetId' => $assetId, 'file' => $overlayName]) : null,
        ]);
    }

    /**
     * Upload 1 or multiple custom images (or .zip archive of images) manually in Step 5.
     */
    public function uploadManualImages(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['nullable', 'uuid'],
            'source_type' => ['nullable', 'in:manual_single,manual_bulk'],
            'images' => ['required', 'array', 'min:1', 'max:200'],
            'images.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,zip', 'max:102400'],
        ]);

        $assetId = ! empty($validated['asset_id']) ? (string) $validated['asset_id'] : (string) Str::uuid();
        $rawFiles = $request->file('images', []);
        $hasZip = false;
        foreach ($rawFiles as $rf) {
            if ($rf instanceof UploadedFile && strtolower((string) $rf->getClientOriginalExtension()) === 'zip') {
                $hasZip = true;
                break;
            }
        }
        $sourceType = (string) ($validated['source_type'] ?? (($hasZip || count($rawFiles) > 1) ? 'manual_bulk' : 'manual_single'));
        $storeBulkLocal = $sourceType === 'manual_bulk' || $hasZip || count($rawFiles) > 1;
        $baseDir = 'bulk_assets/'.$assetId;
        $uploaded = [];
        $seq = 0;

        try {
            $storeOneImage = function (string $bytes, string $originalName, string $ext) use (&$uploaded, &$seq, $baseDir, $sourceType, $assetId, $storeBulkLocal): void {
                $seq++;
                if ($seq > 200) {
                    return;
                }
                if (strlen($bytes) > 15360 * 1024) {
                    throw new RuntimeException("Ukuran gambar \"{$originalName}\" melebihi batas 15 MB.");
                }
                $cleanExt = in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? strtolower($ext) : 'png';
                $storedFile = 'manual_'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT).'_'.Str::lower(Str::random(6)).'.'.$cleanExt;
                $diskPath = $baseDir.'/'.$storedFile;

                $storeMeta = $storeBulkLocal
                    ? $this->telegramStorage->putLocalBytes($diskPath, $bytes)
                    : $this->telegramStorage->putBytes(
                        $diskPath,
                        $bytes,
                        $originalName !== '' ? $originalName : $storedFile,
                        "TEBAR Upload ({$sourceType})"
                    );

                $assetRow = MediaAsset::recordAsset(array_merge([
                    'asset_id' => $assetId,
                    'stored_file' => $storedFile,
                    'disk_path' => $diskPath,
                    'original_name' => $originalName !== '' ? $originalName : $storedFile,
                    'renamed_name' => $originalName !== '' ? $originalName : $storedFile,
                    'source_type' => $sourceType,
                ], $storeMeta), $bytes);

                $uploaded[] = [
                    'media_asset_id' => $assetRow?->id,
                    'stored_file' => $storedFile,
                    'original_name' => $originalName !== '' ? $originalName : $storedFile,
                    'ext' => $cleanExt,
                    'preview_url' => route('api.bulk.preview', ['assetId' => $assetId, 'file' => $storedFile]),
                ];
            };

            foreach ($rawFiles as $imgFile) {
                if (! $imgFile instanceof UploadedFile) {
                    continue;
                }

                $ext = strtolower((string) ($imgFile->getClientOriginalExtension() ?: ''));
                if ($ext === 'zip' || str_contains(strtolower((string) $imgFile->getMimeType()), 'zip')) {
                    if (! class_exists(ZipArchive::class)) {
                        throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia di server.');
                    }

                    $zip = new ZipArchive;
                    $zipPath = $this->resolveUploadedPath($imgFile);
                    if ($zip->open($zipPath) !== true) {
                        throw new RuntimeException('File ZIP tidak valid atau gagal dibuka.');
                    }

                    $entries = [];
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $entryName = (string) $zip->getNameIndex($i);
                        $baseName = basename(str_replace('\\', '/', $entryName));
                        if (
                            $entryName === ''
                            || str_ends_with($entryName, '/')
                            || str_contains($entryName, '__MACOSX/')
                            || str_starts_with($baseName, '.')
                        ) {
                            continue;
                        }
                        $entryExt = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
                        if (! in_array($entryExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                            continue;
                        }
                        $entries[] = ['index' => $i, 'name' => $baseName, 'ext' => $entryExt];
                    }

                    usort($entries, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));

                    foreach ($entries as $entry) {
                        $entryBytes = $zip->getFromIndex($entry['index']);
                        if (! is_string($entryBytes) || $entryBytes === '') {
                            continue;
                        }
                        $storeOneImage($entryBytes, $entry['name'], $entry['ext']);
                    }

                    $zip->close();
                    continue;
                }

                $bytes = $this->readUploadedBytes($imgFile);
                $storeOneImage($bytes, (string) $imgFile->getClientOriginalName(), $ext ?: 'png');
            }

            if ($uploaded === []) {
                throw new RuntimeException('Tidak ada file gambar valid (JPG, PNG, WebP, GIF) ditemukan di unggahan atau arsip ZIP.');
            }
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $e->getMessage()],
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'asset_id' => $assetId,
            'storage_mode' => $storeBulkLocal ? 'local' : 'configured',
            'items' => $uploaded,
        ]);
    }

    /**
     * Stage 1 or multiple existing Gallery MediaAssets locally for Step 5 bulk/single assignment.
     */
    public function selectFromGallery(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['nullable', 'uuid'],
            'media_asset_ids' => ['required', 'array', 'min:1', 'max:200'],
            'media_asset_ids.*' => ['required', 'integer'],
        ]);

        $user = $request->user();
        $resolver = app(WorkspaceContextResolver::class);
        $assetId = ! empty($validated['asset_id']) ? (string) $validated['asset_id'] : (string) Str::uuid();
        $baseDir = 'bulk_assets/'.$assetId;
        $selectedItems = [];

        try {
            $ids = array_values(array_unique(array_map('intval', $validated['media_asset_ids'])));
            $seq = 0;

            foreach ($ids as $mediaId) {
                $asset = $this->findAccessibleGalleryAsset($user, $mediaId);
                if (! $asset) {
                    throw new RuntimeException("Gambar galeri #{$mediaId} tidak ditemukan atau tidak dapat diakses.");
                }

                $ownerUid = $asset->workspace_id
                    ? $resolver->effectiveSettingsUserId((string) $asset->workspace_id, $user)
                    : ($asset->user_id ? (int) $asset->user_id : null);

                $bytes = $this->telegramStorage->getBytes($asset->disk_path, $asset->telegram_file_id, $ownerUid);
                if ($bytes === null || $bytes === '') {
                    $name = (string) ($asset->renamed_name ?: ($asset->original_name ?: "#{$mediaId}"));
                    throw new RuntimeException("File gambar galeri \"{$name}\" tidak dapat dibaca.");
                }

                $seq++;
                $origName = (string) ($asset->original_name ?: ($asset->renamed_name ?: $asset->stored_file));
                $rawExt = strtolower(pathinfo($origName !== '' ? $origName : (string) $asset->stored_file, PATHINFO_EXTENSION));
                $cleanExt = in_array($rawExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? $rawExt : 'png';
                $storedFile = 'galpick_'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT).'_'.Str::lower(Str::random(6)).'.'.$cleanExt;
                $diskPath = $baseDir.'/'.$storedFile;

                $this->telegramStorage->putLocalBytes($diskPath, $bytes);

                $selectedItems[] = [
                    'media_asset_id' => (int) $asset->id,
                    'stored_file' => $storedFile,
                    'original_name' => $asset->renamed_name ?: $origName,
                    'ext' => $cleanExt,
                    'preview_url' => route('api.bulk.preview', ['assetId' => $assetId, 'file' => $storedFile]),
                ];
            }
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $e->getMessage()],
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'asset_id' => $assetId,
            'storage_mode' => 'local',
            'items' => $selectedItems,
        ]);
    }

    /**
     * Generate 1 item's caption, open-prompt renamed filename, and image (Option A or Option B).
     */
    public function generateItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['required', 'uuid'],
            'reference_file' => ['required_without:manual_file', 'nullable', 'string', 'max:80'],
            'manual_file' => ['nullable', 'string', 'max:80'],
            'media_asset_id' => ['nullable', 'integer'],
            'overlay_file' => ['nullable', 'string', 'max:64'],
            'index' => ['required', 'integer', 'min:1'],
            'platform' => ['nullable', 'string', 'max:40'],
            'variables' => ['required', 'array'],
            'title_template' => ['nullable', 'string', 'max:1000'],
            'caption_prompt' => ['required', 'string', 'max:4000'],
            'hashtag_template' => ['nullable', 'string', 'max:1000'],
            'filename_prompt' => ['nullable', 'string', 'max:1500'],
            'image_mode' => ['required', 'in:option_a,option_b'],
            'use_ai_text' => ['boolean'],
            'use_ai_image' => ['boolean'],
            'image_prompt' => ['nullable', 'string', 'max:2000'],
            'fixed_rules' => ['nullable', 'string', 'max:1500'],
            'banner_text' => ['nullable', 'string', 'max:300'],
            'banner_position' => ['nullable', 'in:top,bottom'],
            'ai_override' => ['nullable', 'array'],
        ]);

        $assetId = $validated['asset_id'];
        $manualFile = ! empty($validated['manual_file']) ? basename((string) $validated['manual_file']) : null;
        $refFile = $manualFile ?: basename((string) $validated['reference_file']);
        $refPath = 'bulk_assets/'.$assetId.'/'.$refFile;
        $refAsset = MediaAsset::findByBulkFile($assetId, $refFile);
        $refBytes = $this->telegramStorage->getBytes($refPath, $refAsset?->telegram_file_id);
        if ($refBytes === null) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $manualFile ? 'File gambar upload manual tidak ditemukan.' : 'Gambar acuan tidak ditemukan. Silakan upload ulang.'],
            ], 404);
        }

        $overlayBytes = null;
        if (! empty($validated['overlay_file'])) {
            $ovFile = basename((string) $validated['overlay_file']);
            $ovPath = 'bulk_assets/'.$assetId.'/'.$ovFile;
            $ovAsset = MediaAsset::findByBulkFile($assetId, $ovFile);
            $overlayBytes = $this->telegramStorage->getBytes($ovPath, $ovAsset?->telegram_file_id);
        }

        $sessionAi = (array) $request->session()->get('tebar_bulk_ai', []);
        $overrideAi = array_filter((array) ($validated['ai_override'] ?? []), fn ($v) => $v !== null && $v !== '');
        $aiConfig = $this->bulkAiService->resolveConfig(array_merge($sessionAi, $overrideAi));

        $variables = [];
        foreach ($validated['variables'] as $k => $v) {
            $variables[(string) $k] = is_array($v)
                ? trim(implode(' ', array_map(fn ($item) => is_scalar($item) ? (string) $item : '', $v)))
                : (is_scalar($v) ? (string) $v : '');
        }
        $variables['index'] = str_pad((string) $validated['index'], 2, '0', STR_PAD_LEFT);

        $useAiText = (bool) ($validated['use_ai_text'] ?? false);
        $useAiImage = $manualFile !== null ? false : (bool) ($validated['use_ai_image'] ?? true);
        $outExt = ($manualFile === null && ($validated['image_mode'] === 'option_b' || $useAiImage))
            ? 'png'
            : (pathinfo($refFile, PATHINFO_EXTENSION) ?: 'png');

        try {
            $textAssets = $this->bulkAiService->generateTextAssets(
                $aiConfig,
                $validated['caption_prompt'],
                (string) ($validated['filename_prompt'] ?? ''),
                $variables,
                $useAiText,
                $outExt,
                (string) ($validated['platform'] ?? 'instagram'),
                (string) ($validated['title_template'] ?? ''),
                (string) ($validated['hashtag_template'] ?? '')
            );

            $genStoreMeta = [];
            if ($manualFile !== null) {
                $generatedBytes = $refBytes;
                $storedFile = $manualFile;
            } else {
                $generatedBytes = $this->bulkAiService->generateImageAsset(
                    $aiConfig,
                    $refBytes,
                    $refFile,
                    [
                        'image_mode' => $validated['image_mode'],
                        'use_ai_image' => $useAiImage,
                        'image_prompt' => $validated['image_prompt'] ?? '',
                        'fixed_rules' => $validated['fixed_rules'] ?? '',
                        'banner_text' => $validated['banner_text'] ?? '',
                        'banner_position' => $validated['banner_position'] ?? 'bottom',
                        'overlay_bytes' => $overlayBytes,
                    ],
                    $variables
                );
                $storedFile = 'gen_'.str_pad((string) $validated['index'], 3, '0', STR_PAD_LEFT).'_'.Str::lower(Str::random(6)).'.'.$outExt;
                $genStoreMeta = $this->telegramStorage->putBytes(
                    'bulk_assets/'.$assetId.'/'.$storedFile,
                    $generatedBytes,
                    $textAssets['filename'] ?: $storedFile,
                    "TEBAR Bulk #".($validated['index'] ?? 1)
                );
            }
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $e->getMessage()],
            ], 422);
        }

        $assetRecord = ! empty($validated['media_asset_id'])
            ? $this->findAccessibleGalleryAsset($request->user(), (int) $validated['media_asset_id'])
            : MediaAsset::findByBulkFile($assetId, $storedFile);
        if (! $assetRecord) {
            $assetRecord = MediaAsset::recordAsset(array_merge([
                'asset_id' => $assetId,
                'stored_file' => $storedFile,
                'disk_path' => 'bulk_assets/'.$assetId.'/'.$storedFile,
                'original_name' => $storedFile,
                'renamed_name' => $textAssets['filename'],
                'source_type' => $manualFile !== null ? 'manual_single' : 'ai_generated',
            ], $genStoreMeta), $generatedBytes);
        } elseif ($textAssets['filename'] !== '') {
            $assetRecord->update(['renamed_name' => $textAssets['filename']]);
        }

        return response()->json([
            'ok' => true,
            'media_asset_id' => $assetRecord?->id,
            'generated_file' => $storedFile,
            'preview_url' => route('api.bulk.preview', ['assetId' => $assetId, 'file' => $storedFile]),
            'filename' => $textAssets['filename'],
            'title' => $textAssets['title'],
            'hashtags' => $textAssets['hashtags'],
            'caption' => $textAssets['caption'],
        ]);
    }

    /**
     * Serve temporary generated or reference bulk image previews safely.
     */
    public function previewImage(string $assetId, string $file): HttpResponse
    {
        if (! Str::isUuid($assetId) || ! preg_match('/^[a-z0-9._-]+$/i', $file)) {
            abort(404);
        }

        $path = 'bulk_assets/'.$assetId.'/'.$file;
        $assetRecord = MediaAsset::findByBulkFile($assetId, $file);
        $assetOwnerUid = $assetRecord?->workspace_id
            ? app(\App\Services\WorkspaceContextResolver::class)->effectiveSettingsUserId((string) $assetRecord->workspace_id)
            : ($assetRecord?->user_id ? (int) $assetRecord->user_id : null);
        $bytes = $this->telegramStorage->getBytes($path, $assetRecord?->telegram_file_id, $assetOwnerUid);
        if ($bytes === null) {
            abort(404);
        }

        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Upload renamed bulk image to Tebar /v1/media/upload and schedule/publish post via POST /v1/posts.
     * Supports publishing 1 generated image & caption to either 1 target or multiple platform targets at once.
     */
    public function publishItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['required', 'uuid'],
            'generated_file' => ['required', 'string', 'max:80'],
            'media_asset_id' => ['nullable', 'integer'],
            'filename' => ['required', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:150'],
            'caption' => ['required', 'string', 'max:5000'],
            'account_id' => ['required_without:targets', 'nullable', 'string', 'max:120'],
            'platform' => ['required_without:targets', 'nullable', 'string', 'max:40'],
            'targets' => ['required_without:account_id', 'nullable', 'array', 'min:1'],
            'targets.*.account_id' => ['required', 'string', 'max:120'],
            'targets.*.platform' => ['required', 'string', 'max:40'],
            'targets.*.platform_label' => ['nullable', 'string', 'max:60'],
            'targets.*.account_name' => ['nullable', 'string', 'max:120'],
            'targets.*.title' => ['nullable', 'string', 'max:150'],
            'targets.*.content' => ['nullable', 'string', 'max:5000'],
            'account_name' => ['nullable', 'string', 'max:120'],
            'keyword' => ['nullable', 'string', 'max:180'],
            'scheduled_at' => ['nullable', 'string', 'max:40'],
            'auto_delete_policy' => ['nullable', Rule::in(array_merge(['default'], array_keys(MediaRetentionService::options())))],
            'defer_auto_delete' => ['nullable', 'boolean'],
        ]);

        $assetId = $validated['asset_id'];
        $storedFile = basename($validated['generated_file']);
        $filePath = 'bulk_assets/'.$assetId.'/'.$storedFile;
        $assetRecord = ! empty($validated['media_asset_id'])
            ? $this->findAccessibleGalleryAsset($request->user(), (int) $validated['media_asset_id'])
            : MediaAsset::findByBulkFile($assetId, $storedFile);
        $assetOwnerUid = $assetRecord?->workspace_id
            ? app(\App\Services\WorkspaceContextResolver::class)->effectiveSettingsUserId((string) $assetRecord->workspace_id)
            : ($assetRecord?->user_id ? (int) $assetRecord->user_id : null);
        $bytes = $this->telegramStorage->getBytes($filePath, $assetRecord?->telegram_file_id, $assetOwnerUid);

        if ($bytes === null) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => 'File gambar hasil generate tidak ditemukan.'],
            ], 404);
        }

        $ext = pathinfo($storedFile, PATHINFO_EXTENSION) ?: 'png';
        $renamed = $this->bulkAiService->sanitizeFilename($validated['filename'], $ext);

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);

        $upload = $this->postService->uploadMedia($renamed, $bytes, $sessionKey, $sessionProfile);
        if (! $upload['ok']) {
            return response()->json([
                'ok' => false,
                'error' => $upload['error'] ?? ['message' => 'Gagal upload media ke Tebar.'],
            ], $upload['status'] >= 400 ? $upload['status'] : 422);
        }

        $mediaId = (string) ($upload['body']['data']['id'] ?? $upload['body']['id'] ?? '');
        if ($mediaId === '') {
            return response()->json([
                'ok' => false,
                'error' => ['message' => 'ID media tidak dikembalikan oleh API Tebar.'],
            ], 422);
        }

        $rawTargets = ! empty($validated['targets'])
            ? $validated['targets']
            : [[
                'account_id' => (string) $validated['account_id'],
                'platform' => (string) $validated['platform'],
                'account_name' => $validated['account_name'] ?? null,
            ]];

        $firstPlatform = strtolower((string) ($rawTargets[0]['platform'] ?? 'instagram'));
        $cleanMasterCaption = $this->bulkAiService->cleanLeakedJsonCaption((string) $validated['caption'], $firstPlatform);

        $targets = [];
        $hasMultiTargets = count($rawTargets) > 1;
        foreach ($rawTargets as $rawTarget) {
            $plat = (string) $rawTarget['platform'];
            $overrideContent = isset($rawTarget['content']) && $rawTarget['content'] !== null
                ? $this->bulkAiService->cleanLeakedJsonCaption((string) $rawTarget['content'], strtolower($plat))
                : null;
            $targets[] = $this->buildPlatformTarget(
                (string) $rawTarget['account_id'],
                $plat,
                $rawTarget['title'] ?? ($validated['title'] ?? null),
                $cleanMasterCaption,
                $overrideContent,
                $hasMultiTargets
            );
        }

        $postRes = $this->postService->createPost([
            'content' => $cleanMasterCaption,
            'media_ids' => [$mediaId],
            'targets' => $targets,
            'scheduled_at' => ($validated['scheduled_at'] ?? null) ?: null,
        ], $sessionKey, $sessionProfile);

        if (! $postRes['ok']) {
            return response()->json([
                'ok' => false,
                'error' => $postRes['error'] ?? ['message' => 'Gagal membuat jadwal post di Tebar.'],
            ], $postRes['status'] >= 400 ? $postRes['status'] : 422);
        }

        $postData = $postRes['body']['data'] ?? $postRes['body'];
        $postId = is_array($postData) ? (string) ($postData['id'] ?? '') : '';

        if (! $assetRecord) {
            $assetRecord = MediaAsset::recordAsset([
                'asset_id' => $assetId,
                'stored_file' => $storedFile,
                'disk_path' => $filePath,
                'original_name' => $storedFile,
                'renamed_name' => $renamed,
                'source_type' => str_starts_with($storedFile, 'manual_') ? 'manual_single' : 'ai_generated',
                'tebar_media_id' => $mediaId,
            ], $bytes);
        }
        if ($assetRecord) {
            $usageEntries = [];
            foreach ($rawTargets as $rawT) {
                $usageEntries[] = [
                    'context' => 'bulk_scheduled',
                    'platform' => strtolower((string) $rawT['platform']),
                    'platform_label' => (string) ($rawT['platform_label'] ?? ucfirst((string) $rawT['platform'])),
                    'account_id' => (string) $rawT['account_id'],
                    'account_name' => (string) ($rawT['account_name'] ?? $rawT['account_id']),
                    'keyword' => (string) ($validated['keyword'] ?? ''),
                    'scheduled_at' => ($validated['scheduled_at'] ?? null) ?: null,
                    'tebar_post_id' => $postId !== '' ? $postId : null,
                    'renamed_name' => $renamed,
                    'caption_excerpt' => Str::limit($validated['caption'], 90),
                ];
            }
            $assetRecord->appendUsages($usageEntries, $renamed, $mediaId);
        }

        $activeWorkspaceForPolicy = $assetRecord?->workspace_id ?: (is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null);
        $policyOwnerUid = $assetOwnerUid ?? app(WorkspaceContextResolver::class)->effectiveSettingsUserId($activeWorkspaceForPolicy, $request->user());
        $effectivePolicy = $this->retentionService->resolveEffectivePolicy(
            $validated['auto_delete_policy'] ?? null,
            $policyOwnerUid,
            $activeWorkspaceForPolicy
        );
        $retentionResult = $assetRecord
            ? $this->retentionService->applyAfterUpload($assetRecord, $effectivePolicy, (bool) ($validated['defer_auto_delete'] ?? false))
            : ['deleted' => false, 'retention_policy' => $effectivePolicy, 'delete_after_at' => null];

        return response()->json([
            'ok' => true,
            'media_id' => $mediaId,
            'media_asset_id' => $retentionResult['deleted'] ? null : $assetRecord?->id,
            'asset_deleted' => $retentionResult['deleted'],
            'retention_policy' => $retentionResult['retention_policy'],
            'delete_after_at' => $retentionResult['delete_after_at'],
            'uploaded_name' => $renamed,
            'targets_count' => count($targets),
            'post' => $postData,
        ], 201);
    }

    /**
     * Build one Tebar target payload with platform options and optional stricter length cap.
     *
     * @return array<string, mixed>
     */
    private function buildPlatformTarget(
        string $accountId,
        string $platform,
        ?string $title,
        string $masterCaption,
        ?string $overrideContent = null,
        bool $capStrictLength = false
    ): array {
        $platKey = strtolower(trim($platform));
        $target = ['account_id' => $accountId];
        $opts = [];

        if ($platKey === 'instagram') {
            $opts['format'] = 'feed';
        } elseif ($platKey === 'tiktok') {
            $opts['post_mode'] = 'direct';
            $opts['privacy_level'] = 'PUBLIC_TO_EVERYONE';
            $opts['allow_comment'] = true;
        } elseif ($platKey === 'threads') {
            $opts['reply_control'] = 'everyone';
        } elseif ($platKey === 'linkedin' || $platKey === 'linkedin_page') {
            $opts['visibility'] = 'PUBLIC';
        } elseif ($platKey === 'youtube') {
            $opts['title'] = trim((string) ($title ?? '')) ?: Str::limit($masterCaption, 95, '');
            $opts['privacy'] = 'public';
            $opts['made_for_kids'] = false;
        } elseif ($platKey === 'pinterest' && trim((string) ($title ?? '')) !== '') {
            $opts['title'] = Str::limit(trim((string) $title), 100, '');
        }

        if ($opts !== []) {
            $target['options'] = $opts;
        }

        if ($overrideContent !== null && trim($overrideContent) !== '') {
            $target['content'] = trim($overrideContent);
        } elseif ($capStrictLength) {
            $maxLen = match ($platKey) {
                'x' => 280,
                'threads' => 500,
                'pinterest' => 800,
                'telegram' => 1024,
                default => null,
            };
            if ($maxLen !== null && mb_strlen($masterCaption) > $maxLen) {
                $target['content'] = rtrim(mb_substr($masterCaption, 0, $maxLen - 1)).'…';
            }
        }

        return $target;
    }

    /**
     * Resolve an uploaded file's readable path cleanly even when PHP realpath() returns false on Windows temp dirs.
     */
    private function resolveUploadedPath(UploadedFile $file): string
    {
        if (! $file->isValid()) {
            throw new RuntimeException($file->getErrorMessage() ?: 'Upload file gagal diproses oleh PHP.');
        }

        $real = $file->getRealPath();
        if (is_string($real) && $real !== '' && is_file($real)) {
            return $real;
        }

        $pathname = $file->getPathname();
        if (is_string($pathname) && $pathname !== '' && is_file($pathname)) {
            return $pathname;
        }

        throw new RuntimeException('Path file upload sementara kosong/tidak ditemukan.');
    }

    /**
     * Read bytes from an uploaded file without failing when getRealPath() returns false.
     */
    private function readUploadedBytes(UploadedFile $file): string
    {
        $path = $this->resolveUploadedPath($file);
        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            throw new RuntimeException('Gagal membaca file upload dari penyimpanan sementara.');
        }

        return $bytes;
    }

    private function findAccessibleGalleryAsset(?User $user, int $mediaAssetId): ?MediaAsset
    {
        if ($mediaAssetId <= 0) {
            return null;
        }

        $asset = MediaAsset::query()->find($mediaAssetId);
        if (! $asset) {
            return null;
        }

        if (! $user || $user->isAdmin()) {
            return $asset;
        }

        if ($asset->user_id !== null && (int) $asset->user_id === (int) $user->id) {
            return $asset;
        }

        if ($asset->workspace_id !== null && $asset->workspace_id !== '' && $user->canAccessWorkspaceId((string) $asset->workspace_id)) {
            return $asset;
        }

        return null;
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function sessionCredentials(Request $request): array
    {
        $key = $request->session()->get('tebar_api_key');
        $profile = $request->session()->get('tebar_profile_id');

        return [
            is_string($key) && $key !== '' ? $key : null,
            is_string($profile) && $profile !== '' ? $profile : null,
        ];
    }
}
