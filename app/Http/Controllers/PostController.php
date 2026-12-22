<?php

namespace App\Http\Controllers;

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Services\MediaRetentionService;
use App\Services\TebarAccountService;
use App\Services\TebarPostService;
use App\Services\TelegramStorageService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PostController extends Controller
{
    public function __construct(
        private readonly TebarPostService $postService,
        private readonly TebarAccountService $accountService,
        private readonly TelegramStorageService $telegramStorage,
        private readonly MediaRetentionService $retentionService,
    ) {}

    /**
     * Posts (/posts) page powered by GET https://api.tebar.app/v1/posts.
     */
    public function index(Request $request): View
    {
        $forceRefresh = $request->boolean('refresh');
        $payload = $this->fetchPosts($request, $forceRefresh);
        $localDraftsCount = LocalDraft::tableReady()
            ? LocalDraft::query()->accessibleBy($request->user(), (string) ($payload['profile_id'] ?? ''))->count()
            : 0;

        return view('posts', [
            'payload' => $payload,
            'activeNav' => 'posts',
            'initialStatus' => (string) $request->query('status', 'all'),
            'localDraftsCount' => $localDraftsCount,
        ]);
    }

    /**
     * JSON proxy endpoint (/api/posts) for live table refresh.
     */
    public function apiIndex(Request $request): JsonResponse
    {
        $forceRefresh = $request->boolean('refresh');

        return response()->json($this->fetchPosts($request, $forceRefresh));
    }

    /**
     * Dedicated Create Post (/posts/create) composer page with per-platform rules & options.
     */
    public function create(Request $request): View|RedirectResponse
    {
        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $accountsPayload = $this->accountService->listAccounts($sessionKey, $sessionProfile, $request->boolean('refresh'));

        $activeWorkspaceId = trim((string) ($accountsPayload['profile_id'] ?? ''));
        if ($activeWorkspaceId === '') {
            $activeWorkspaceId = app(WorkspaceContextResolver::class)->activeWorkspaceId($request, $request->user());
        }

        $singleDraftsCount = LocalDraft::tableReady()
            ? LocalDraft::query()->where('kind', 'single')->accessibleBy($request->user(), $activeWorkspaceId)->count()
            : 0;

        $initialDraft = null;
        $draftId = (int) $request->query('draft', 0);
        if ($draftId > 0 && LocalDraft::tableReady()) {
            $found = LocalDraft::query()->where('kind', 'single')->find($draftId);
            if ($found) {
                if ($activeWorkspaceId !== '' && ! $found->belongsToWorkspace($activeWorkspaceId)) {
                    return redirect()->route('posts.create')
                        ->with('toast', "Draft #{$draftId} milik workspace lain dan tidak dapat dibuka di workspace ini.");
                }
                if ($found->canBeAccessedBy($request->user(), $activeWorkspaceId !== '' ? $activeWorkspaceId : null)) {
                    $initialDraft = $found->toSummaryArray(true);
                }
            }
        }

        $settingsUserId = app(WorkspaceContextResolver::class)->effectiveSettingsUserId($activeWorkspaceId !== '' ? $activeWorkspaceId : null, $request->user());
        $autoDeletePolicy = $this->retentionService->resolveDefaultPolicy($settingsUserId, $activeWorkspaceId !== '' ? $activeWorkspaceId : null);

        return view('posts-create', [
            'payload' => $accountsPayload,
            'activeNav' => 'posts',
            'singleDraftsCount' => $singleDraftsCount,
            'initialDraft' => $initialDraft,
            'autoDeletePolicy' => $autoDeletePolicy,
            'autoDeleteOptions' => MediaRetentionService::compactOptions(),
        ]);
    }

    /**
     * Fetch Pinterest boards for a connected Pinterest account.
     */
    public function pinterestBoards(Request $request, string $accountId): JsonResponse
    {
        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);

        return response()->json($this->postService->listPinterestBoards($accountId, $sessionKey, $sessionProfile));
    }

    /**
     * Create a new post via POST https://api.tebar.app/v1/posts.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'content' => ['nullable', 'string', 'max:5000'],
            'account_ids' => ['required_without:targets', 'array', 'min:1', 'max:10'],
            'account_ids.*' => ['required', 'string'],
            'targets' => ['required_without:account_ids', 'array', 'min:1', 'max:10'],
            'targets.*.account_id' => ['required', 'string'],
            'targets.*.content' => ['nullable', 'string', 'max:5000'],
            'targets.*.options' => ['nullable', 'array'],
            'media_ids' => ['nullable', 'array', 'max:20'],
            'media_ids.*' => ['string'],
            'media_urls' => ['nullable', 'array', 'max:20'],
            'media_urls.*' => ['url'],
            'scheduled_at' => ['nullable', 'string', 'max:40'],
            'auto_delete_policy' => ['nullable', Rule::in(array_merge(['default'], array_keys(MediaRetentionService::options())))],
        ]);

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);

        $gowaTargets = [];
        $tebarAccountIds = [];
        $tebarTargets = [];

        $parseWaTarget = static function (string $aid, string $content): ?array {
            if (str_starts_with($aid, 'wa_nl:')) {
                $parts = explode(':', $aid, 3);
                if (count($parts) === 3 && (int) $parts[1] > 0 && trim($parts[2]) !== '') {
                    return [
                        'connection_id' => (int) $parts[1],
                        'target_jid' => trim($parts[2]),
                        'content' => $content,
                    ];
                }
            }
            if (str_starts_with($aid, 'wa:') || str_starts_with($aid, 'gowa_')) {
                $connId = str_starts_with($aid, 'wa:') ? (int) substr($aid, 3) : (int) substr($aid, 5);

                return [
                    'connection_id' => $connId,
                    'target_jid' => 'status@broadcast',
                    'content' => $content,
                ];
            }

            return null;
        };

        if (! empty($validated['targets'])) {
            foreach ($validated['targets'] as $t) {
                $aid = (string) ($t['account_id'] ?? '');
                $parsed = $parseWaTarget($aid, (string) ($t['content'] ?? $validated['content'] ?? ''));
                if ($parsed !== null) {
                    $gowaTargets[] = $parsed;
                } else {
                    $tebarTargets[] = $t;
                }
            }
        } else {
            foreach ((array) ($validated['account_ids'] ?? []) as $aid) {
                $aidStr = (string) $aid;
                $parsed = $parseWaTarget($aidStr, (string) ($validated['content'] ?? ''));
                if ($parsed !== null) {
                    $gowaTargets[] = $parsed;
                } else {
                    $tebarAccountIds[] = $aidStr;
                }
            }
        }

        if ($gowaTargets !== []) {
            $gowaService = app(\App\Services\GowaService::class);
            $firstMediaUrl = ! empty($validated['media_urls']) ? (string) $validated['media_urls'][0] : null;
            foreach ($gowaTargets as $gt) {
                if (trim($gt['content']) === '' && ($firstMediaUrl === null || trim($firstMediaUrl) === '')) {
                    return response()->json(['ok' => false, 'error' => 'Status WhatsApp butuh minimal 1 huruf atau media (foto/video).'], 422);
                }
                $conn = \App\Models\WhatsappConnection::query()->find($gt['connection_id']);
                if (! $conn) {
                    return response()->json(['ok' => false, 'error' => 'Koneksi WhatsApp tidak ditemukan.'], 404);
                }
                try {
                    $gowaService->sendStatus($conn, $gt['content'], $firstMediaUrl, $gt['target_jid'] ?? 'status@broadcast');
                } catch (\Throwable $e) {
                    return response()->json(['ok' => false, 'error' => $e->getMessage()], 502);
                }
            }
        }

        $hasTebarTargets = $tebarTargets !== [] || $tebarAccountIds !== [];
        $result = ['ok' => true, 'body' => []];
        if ($hasTebarTargets) {
            $tebarPayload = $validated;
            if (! empty($validated['targets'])) {
                $tebarPayload['targets'] = $tebarTargets;
            } else {
                $tebarPayload['account_ids'] = $tebarAccountIds;
            }
            $result = $this->postService->createPost($tebarPayload, $sessionKey, $sessionProfile);
        }

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'error' => $result['error'],
            ], $result['status'] >= 400 ? $result['status'] : 422);
        }

        if (! empty($validated['media_ids']) && Schema::hasTable('media_assets')) {
            $postData = $result['body']['data'] ?? $result['body'];
            $postId = is_array($postData) ? (string) ($postData['id'] ?? '') : '';
            $accountMap = [];
            $accsPayload = $this->accountService->listAccounts($sessionKey, $sessionProfile, false);
            foreach ($accsPayload['accounts'] as $a) {
                $accountMap[$a['id']] = $a;
            }
            $targetEntries = [];
            $rawIds = ! empty($validated['targets'])
                ? array_map(fn ($t) => $t['account_id'], $validated['targets'])
                : (array) ($validated['account_ids'] ?? []);
            foreach ($rawIds as $aid) {
                $accInfo = $accountMap[$aid] ?? null;
                $targetEntries[] = [
                    'context' => 'composer_post',
                    'platform' => $accInfo['platform'] ?? 'unknown',
                    'platform_label' => $accInfo['platform_label'] ?? 'Platform',
                    'account_id' => (string) $aid,
                    'account_name' => $accInfo['display_name'] ?? (string) $aid,
                    'scheduled_at' => $validated['scheduled_at'] ?? null,
                    'tebar_post_id' => $postId !== '' ? $postId : null,
                    'caption_excerpt' => Str::limit((string) ($validated['content'] ?? ''), 90),
                ];
            }
            if ($targetEntries !== []) {
                $activeWs = is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null;
                $ownerUid = app(WorkspaceContextResolver::class)->effectiveSettingsUserId($activeWs, $request->user());
                $effectivePolicy = $this->retentionService->resolveEffectivePolicy(
                    $validated['auto_delete_policy'] ?? null,
                    $ownerUid,
                    $activeWs
                );

                MediaAsset::query()
                    ->whereIn('tebar_media_id', $validated['media_ids'])
                    ->get()
                    ->each(function (MediaAsset $asset) use ($targetEntries, $effectivePolicy) {
                        $asset->appendUsages($targetEntries);
                        $this->retentionService->applyAfterUpload($asset, $effectivePolicy, false);
                    });
            }
        }

        return response()->json([
            'ok' => true,
            'redirect' => route('posts.index', ['refresh' => 1]),
            'payload' => $this->fetchPosts($request, true),
        ], 201);
    }

    /**
     * Upload media file to POST https://api.tebar.app/v1/media/upload.
     */
    public function uploadMedia(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:51200'],
        ]);

        $file = $request->file('file');
        $uploadPath = ($file->getRealPath() ?: $file->getPathname());
        if (! $file->isValid() || ! is_string($uploadPath) || $uploadPath === '') {
            return response()->json([
                'ok' => false,
                'error' => ['message' => 'File upload tidak valid atau path sementara tidak terbaca.'],
            ], 422);
        }

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $bytes = (string) file_get_contents($uploadPath);
        $result = $this->postService->uploadMedia(
            $file->getClientOriginalName(),
            $bytes,
            $sessionKey,
            $sessionProfile
        );

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'error' => $result['error'],
            ], $result['status'] >= 400 ? $result['status'] : 422);
        }

        $media = $result['body']['data'] ?? $result['body'];
        $mediaId = is_array($media) ? (string) ($media['id'] ?? '') : '';
        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: 'png'));
        $storedName = 'composer_'.Str::lower(Str::random(10)).'.'.$ext;
        $diskPath = 'gallery_uploads/'.$storedName;
        try {
            $storeMeta = $this->telegramStorage->putBytes(
                $diskPath,
                $bytes,
                $file->getClientOriginalName() ?: $storedName,
                'TEBAR Composer Upload'
            );
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $e->getMessage()],
            ], 422);
        }

        $assetRecord = MediaAsset::recordAsset(array_merge([
            'stored_file' => $storedName,
            'disk_path' => $diskPath,
            'original_name' => $file->getClientOriginalName(),
            'renamed_name' => $file->getClientOriginalName(),
            'source_type' => 'composer_upload',
            'tebar_media_id' => $mediaId !== '' ? $mediaId : null,
        ], $storeMeta), $bytes);

        return response()->json([
            'ok' => true,
            'media' => $media,
            'media_asset_id' => $assetRecord?->id,
            'preview_url' => $assetRecord ? route('gallery.preview', $assetRecord) : null,
        ], 201);
    }

    /**
     * Edit an unpublished post via PATCH https://api.tebar.app/v1/posts/{id}.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'content' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'scheduled_at' => ['nullable', 'string', 'max:40'],
        ]);

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $result = $this->postService->updatePost($id, $validated, $sessionKey, $sessionProfile);

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'error' => $result['error'],
            ], $result['status'] >= 400 ? $result['status'] : 422);
        }

        return response()->json([
            'ok' => true,
            'payload' => $this->fetchPosts($request, true),
        ]);
    }

    /**
     * Bulk update scheduled_at timestamps for multiple unpublished Tebar posts.
     */
    public function bulkSchedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.post_id' => ['required', 'string', 'max:120'],
            'items.*.scheduled_at' => ['required', 'string', 'max:40'],
        ]);

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $updated = 0;
        $failed = 0;
        $errors = [];

        foreach ($validated['items'] as $entry) {
            $postId = trim((string) $entry['post_id']);
            $scheduledAt = trim((string) $entry['scheduled_at']);
            $res = $this->postService->updatePost(
                $postId,
                ['scheduled_at' => $scheduledAt],
                $sessionKey,
                $sessionProfile
            );

            if ($res['ok'] ?? false) {
                $updated++;
            } else {
                $failed++;
                $errors[] = [
                    'post_id' => $postId,
                    'message' => $res['error']['message'] ?? 'Gagal memperbarui jadwal post.',
                ];
            }
        }

        if ($updated === 0 && $failed > 0) {
            return response()->json([
                'ok' => false,
                'updated_count' => 0,
                'failed_count' => $failed,
                'errors' => $errors,
                'error' => ['message' => $errors[0]['message'] ?? 'Gagal memperbarui jadwal post.'],
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'updated_count' => $updated,
            'failed_count' => $failed,
            'errors' => $errors,
        ]);
    }

    /**
     * Duplicate an existing post via POST https://api.tebar.app/v1/posts.
     */
    public function duplicate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'content' => ['nullable', 'string', 'max:5000'],
            'account_ids' => ['required', 'array', 'min:1'],
            'account_ids.*' => ['required', 'string'],
            'media_urls' => ['nullable', 'array'],
            'media_urls.*' => ['string'],
            'scheduled_at' => ['nullable', 'string', 'max:40'],
        ]);

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $result = $this->postService->duplicatePost($validated, $sessionKey, $sessionProfile);

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'error' => $result['error'],
            ], $result['status'] >= 400 ? $result['status'] : 422);
        }

        return response()->json([
            'ok' => true,
            'payload' => $this->fetchPosts($request, true),
        ]);
    }

    /**
     * Export current posts table as CSV.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $payload = $this->fetchPosts($request, false);
        $posts = $payload['posts'];

        return Response::streamDownload(function () use ($posts) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Akun', 'Username', 'Platform', 'Post', 'Tipe', 'Status', 'Jadwal Terbit', 'Link']);

            foreach ($posts as $post) {
                fputcsv($out, [
                    $post['display_name'],
                    $post['username'],
                    $post['platform_label'],
                    $post['content'],
                    $post['type_label'],
                    $post['status_label'],
                    $post['scheduled_at_formatted'],
                    $post['permalink'] ?? '',
                ]);
            }

            fclose($out);
        }, 'daftar-posts-tebar.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchPosts(Request $request, bool $forceRefresh): array
    {
        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);

        return $this->postService->listPosts($sessionKey, $sessionProfile, $forceRefresh);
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
