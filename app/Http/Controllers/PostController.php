<?php

namespace App\Http\Controllers;

use App\Models\Idea;
use App\Models\InstagramConnection;
use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Services\AiograpiService;
use App\Services\TebarAccountService;
use App\Services\TebarApiClient;
use App\Services\TebarPostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PostController extends Controller
{
    public function __construct(
        private readonly TebarPostService $postService,
        private readonly TebarAccountService $accountService,
        private readonly AiograpiService $aiograpiService,
        private readonly TebarApiClient $tebarClient,
    ) {}

    /**
     * Posts (/posts) page powered by GET https://api.tebar.app/v1/posts.
     */
    public function index(Request $request): View
    {
        $forceRefresh = $request->boolean('refresh');
        $payload = $this->fetchPosts($request, $forceRefresh);
        $localDraftsCount = LocalDraft::tableReady()
            ? LocalDraft::query()->forWorkspace((string) ($payload['profile_id'] ?? ''))->count()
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
    public function create(Request $request): View
    {
        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $accountsPayload = $this->accountService->listAccounts($sessionKey, $sessionProfile, $request->boolean('refresh'));

        $singleDraftsCount = LocalDraft::tableReady()
            ? LocalDraft::query()->where('kind', 'single')->forWorkspace((string) ($accountsPayload['profile_id'] ?? ''))->count()
            : 0;

        $initialDraft = null;
        $draftId = (int) $request->query('draft', 0);
        if ($draftId > 0 && LocalDraft::tableReady()) {
            $found = LocalDraft::query()->where('kind', 'single')->find($draftId);
            if ($found) {
                $initialDraft = $found->toSummaryArray(true);
            }
        } elseif (($ideaId = (int) $request->query('idea', 0)) > 0 && Idea::tableReady()) {
            $idea = Idea::query()
                ->accessibleBy($request->user(), (string) ($accountsPayload['profile_id'] ?? ''))
                ->find($ideaId);

            if ($idea) {
                $idea->update(['converted_post_at' => now()]);
                $uploadedMedia = [];
                $mediaIds = array_values(array_filter(array_map('intval', (array) ($idea->media_asset_ids ?? []))));
                if ($mediaIds !== [] && Schema::hasTable('media_assets')) {
                    $assetsById = MediaAsset::query()->whereIn('id', $mediaIds)->get()->keyBy('id');
                    foreach ($mediaIds as $mid) {
                        $asset = $assetsById->get($mid);
                        if (! $asset) {
                            continue;
                        }
                        $isVideo = GalleryController::isVideoAsset($asset);
                        $uploadedMedia[] = [
                            'id' => $asset->tebar_media_id ?: 'local:'.$asset->id,
                            'media_asset_id' => (int) $asset->id,
                            'name' => (string) ($asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file)),
                            'kind' => $isVideo ? 'video' : 'image',
                            'previewUrl' => route('gallery.preview', $asset),
                        ];
                    }
                }

                $initialDraft = [
                    'id' => null,
                    'kind' => 'single',
                    'from_idea_id' => (int) $idea->id,
                    'payload' => [
                        'selected_ids' => [],
                        'master_content' => (string) $idea->content,
                        'active_tab' => 'all',
                        'uploaded_media' => $uploadedMedia,
                        'media_urls_text' => '',
                        'publish_mode' => 'now',
                    ],
                ];
            }
        } elseif (($mediaAssetId = (int) $request->query('media_asset_id', 0)) > 0 && Schema::hasTable('media_assets')) {
            $asset = MediaAsset::query()->find($mediaAssetId);
            if ($asset) {
                $isVideo = GalleryController::isVideoAsset($asset);
                $initialDraft = [
                    'id' => null,
                    'kind' => 'single',
                    'payload' => [
                        'selected_ids' => [],
                        'master_content' => '',
                        'active_tab' => 'all',
                        'uploaded_media' => [[
                            'id' => $asset->tebar_media_id ?: 'local:'.$asset->id,
                            'media_asset_id' => (int) $asset->id,
                            'name' => (string) ($asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file)),
                            'kind' => $isVideo ? 'video' : 'image',
                            'previewUrl' => route('gallery.preview', $asset),
                        ]],
                        'media_urls_text' => '',
                        'publish_mode' => 'now',
                    ],
                ];
            }
        }

        return view('posts-create', [
            'payload' => $accountsPayload,
            'activeNav' => 'posts',
            'singleDraftsCount' => $singleDraftsCount,
            'initialDraft' => $initialDraft,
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
     * Create a new post via POST https://api.tebar.app/v1/posts and/or Aiograpi upload endpoints.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'content' => ['nullable', 'string', 'max:5000'],
            'account_ids' => ['required_without:targets', 'array', 'min:1', 'max:10'],
            'account_ids.*' => ['required', 'string'],
            'targets' => ['required_without:account_ids', 'array', 'min:1', 'max:10'],
            'targets.*.account_id' => ['required', 'string'],
            'targets.*.publish_via' => ['nullable', 'string', 'in:tebar,aiograpi'],
            'targets.*.content' => ['nullable', 'string', 'max:5000'],
            'targets.*.options' => ['nullable', 'array'],
            'media_ids' => ['nullable', 'array', 'max:20'],
            'media_ids.*' => ['string'],
            'media_asset_ids' => ['nullable', 'array', 'max:20'],
            'media_asset_ids.*' => ['integer', 'min:1'],
            'media_urls' => ['nullable', 'array', 'max:20'],
            'media_urls.*' => ['url'],
            'scheduled_at' => ['nullable', 'string', 'max:40'],
        ]);

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $accsPayload = $this->accountService->listAccounts($sessionKey, $sessionProfile, false);
        $accountMap = [];
        foreach ($accsPayload['accounts'] as $a) {
            $accountMap[(string) ($a['id'] ?? '')] = $a;
        }

        // Normalize target list and split into Tebar API vs Aiograpi routes
        $normalizedTargets = [];
        if (! empty($validated['targets']) && is_array($validated['targets'])) {
            $normalizedTargets = $validated['targets'];
        } else {
            foreach ((array) ($validated['account_ids'] ?? []) as $aid) {
                $normalizedTargets[] = ['account_id' => (string) $aid];
            }
        }

        $tebarTargets = [];
        $aiograpiTargets = [];
        foreach ($normalizedTargets as $t) {
            $aid = trim((string) ($t['account_id'] ?? ''));
            if ($aid === '') {
                continue;
            }
            $opts = is_array($t['options'] ?? null) ? $t['options'] : [];
            $via = strtolower(trim((string) ($t['publish_via'] ?? ($opts['publish_via'] ?? ''))));
            $accInfo = $accountMap[$aid] ?? null;

            $isAiograpiOnly = str_starts_with($aid, 'ig_priv:')
                || (($accInfo['provider'] ?? '') === 'aiograpi_instagram');

            if ($isAiograpiOnly || $via === 'aiograpi') {
                $aiograpiTargets[] = $t;
            } else {
                // Remove composer-internal keys before forwarding to Tebar API
                unset($opts['publish_via'], $opts['video_as'], $opts['reel_cover_mode'], $opts['cover_name'], $opts['cover_preview_url'], $opts['cover_media_asset_id']);
                $cleanTarget = ['account_id' => $aid];
                if (array_key_exists('content', $t)) {
                    $cleanTarget['content'] = $t['content'];
                }
                if ($opts !== []) {
                    if (array_key_exists('thumb_offset_ms', $opts) && $opts['thumb_offset_ms'] !== '' && $opts['thumb_offset_ms'] !== null) {
                        $opts['thumb_offset_ms'] = max(0, (int) $opts['thumb_offset_ms']);
                    }
                    $cleanTarget['options'] = $opts;
                }
                $tebarTargets[] = $cleanTarget;
            }
        }

        if ($aiograpiTargets !== [] && ! empty($validated['scheduled_at'])) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => 'Jalur Aiograpi hanya mendukung posting Sekarang (langsung ke Instagram). Hapus jadwal atau gunakan jalur Tebar API.'],
            ], 422);
        }

        // Collect local MediaAsset records referenced by media_asset_ids, 'local:<id>' placeholders, or tebar_media_id
        $localAssets = $this->resolveReferencedMediaAssets(
            (array) ($validated['media_asset_ids'] ?? []),
            (array) ($validated['media_ids'] ?? [])
        );

        if ($aiograpiTargets !== []) {
            if ($localAssets->isEmpty() || ! empty($validated['media_urls'])) {
                return response()->json([
                    'ok' => false,
                    'error' => ['message' => 'Instagram melalui Aiograpi membutuhkan 1–10 file foto/video yang diunggah langsung atau dipilih dari Galeri (bukan URL eksternal).'],
                ], 422);
            }
            if ($localAssets->count() > 10) {
                return response()->json([
                    'ok' => false,
                    'error' => ['message' => 'Instagram Carousel via Aiograpi maksimal 10 media per post.'],
                ], 422);
            }
            $hasStoryTarget = collect($aiograpiTargets)->contains(fn ($t) => strtolower((string) ($t['options']['format'] ?? 'feed')) === 'story');
            if ($hasStoryTarget && $localAssets->count() !== 1) {
                return response()->json([
                    'ok' => false,
                    'error' => ['message' => 'Instagram Story via Aiograpi wajib tepat 1 foto atau video.'],
                ], 422);
            }
            foreach ($localAssets as $aioAsset) {
                if (! is_string($aioAsset->disk_path) || $aioAsset->disk_path === '' || ! Storage::disk('local')->exists($aioAsset->disk_path)) {
                    return response()->json([
                        'ok' => false,
                        'error' => ['message' => 'Salah satu file media lokal tidak ditemukan di penyimpanan server untuk dikirim ke Aiograpi.'],
                    ], 422);
                }
            }
        }

        $messages = [];
        $partialErrors = [];
        $tebarDispatched = false;
        $tebarPostId = '';

        // 1. Dispatch Tebar API targets (uploading any local-only assets to Tebar lazily if needed)
        if ($tebarTargets !== []) {
            $tebarMediaIds = [];
            foreach ((array) ($validated['media_ids'] ?? []) as $mid) {
                $midStr = trim((string) $mid);
                if ($midStr !== '' && ! str_starts_with($midStr, 'local:')) {
                    $tebarMediaIds[] = $midStr;
                }
            }
            foreach ($localAssets as $asset) {
                if (is_string($asset->tebar_media_id) && $asset->tebar_media_id !== '') {
                    if (! in_array($asset->tebar_media_id, $tebarMediaIds, true)) {
                        $tebarMediaIds[] = $asset->tebar_media_id;
                    }
                    continue;
                }
                if (is_string($asset->disk_path) && $asset->disk_path !== '' && Storage::disk('local')->exists($asset->disk_path)) {
                    $filename = (string) ($asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file));
                    $absPath = Storage::disk('local')->path($asset->disk_path);
                    $stream = is_file($absPath) ? @fopen($absPath, 'rb') : false;
                    try {
                        $payload = is_resource($stream) ? $stream : (string) Storage::disk('local')->get($asset->disk_path);
                        $upRes = $this->postService->uploadMedia($filename, $payload, $sessionKey, $sessionProfile);
                    } finally {
                        if (is_resource($stream)) {
                            @fclose($stream);
                        }
                    }
                    if (! ($upRes['ok'] ?? false)) {
                        return response()->json([
                            'ok' => false,
                            'error' => $upRes['error'] ?? ['message' => 'Gagal mengunggah media lokal ke Tebar API.'],
                        ], ($upRes['status'] ?? 422) >= 400 ? (int) $upRes['status'] : 422);
                    }
                    $uploadedId = (string) (($upRes['body']['data']['id'] ?? $upRes['body']['id'] ?? ''));
                    if ($uploadedId !== '') {
                        $asset->update(['tebar_media_id' => $uploadedId]);
                        $tebarMediaIds[] = $uploadedId;
                    }
                }
            }

            foreach ($tebarTargets as $idx => $t) {
                $coverRef = trim((string) ($t['options']['cover_media_id'] ?? ''));
                if (str_starts_with($coverRef, 'local:')) {
                    $coverAssetId = (int) substr($coverRef, 6);
                    /** @var MediaAsset|null $coverAsset */
                    $coverAsset = $coverAssetId > 0 ? MediaAsset::query()->find($coverAssetId) : null;
                    if (! $coverAsset || ! is_string($coverAsset->disk_path) || $coverAsset->disk_path === '' || ! Storage::disk('local')->exists($coverAsset->disk_path)) {
                        return response()->json([
                            'ok' => false,
                            'error' => ['message' => 'File gambar Cover Reels lokal tidak ditemukan untuk diunggah ke Tebar API.'],
                        ], 422);
                    }
                    if (is_string($coverAsset->tebar_media_id) && $coverAsset->tebar_media_id !== '') {
                        $tebarTargets[$idx]['options']['cover_media_id'] = $coverAsset->tebar_media_id;
                    } else {
                        $coverFilename = (string) ($coverAsset->renamed_name ?: ($coverAsset->original_name ?: $coverAsset->stored_file));
                        $coverAbs = Storage::disk('local')->path($coverAsset->disk_path);
                        $coverStream = is_file($coverAbs) ? @fopen($coverAbs, 'rb') : false;
                        try {
                            $coverPayload = is_resource($coverStream) ? $coverStream : (string) Storage::disk('local')->get($coverAsset->disk_path);
                            $coverUp = $this->postService->uploadMedia($coverFilename, $coverPayload, $sessionKey, $sessionProfile);
                        } finally {
                            if (is_resource($coverStream)) {
                                @fclose($coverStream);
                            }
                        }
                        if (! ($coverUp['ok'] ?? false)) {
                            return response()->json([
                                'ok' => false,
                                'error' => $coverUp['error'] ?? ['message' => 'Gagal mengunggah gambar Cover Reels ke Tebar API.'],
                            ], ($coverUp['status'] ?? 422) >= 400 ? (int) $coverUp['status'] : 422);
                        }
                        $uploadedCoverId = (string) ($coverUp['body']['data']['id'] ?? $coverUp['body']['id'] ?? '');
                        if ($uploadedCoverId === '') {
                            return response()->json([
                                'ok' => false,
                                'error' => ['message' => 'Server Tebar API tidak mengembalikan ID media untuk Cover Reels.'],
                            ], 422);
                        }
                        $coverAsset->update(['tebar_media_id' => $uploadedCoverId]);
                        $tebarTargets[$idx]['options']['cover_media_id'] = $uploadedCoverId;
                    }
                }
            }

            $tebarPayload = $validated;
            $tebarPayload['targets'] = $tebarTargets;
            unset($tebarPayload['account_ids'], $tebarPayload['media_asset_ids']);
            $tebarPayload['media_ids'] = $tebarMediaIds;

            $result = $this->postService->createPost($tebarPayload, $sessionKey, $sessionProfile);
            if (! $result['ok']) {
                if ($aiograpiTargets === []) {
                    return response()->json([
                        'ok' => false,
                        'error' => $result['error'],
                    ], $result['status'] >= 400 ? $result['status'] : 422);
                }
                $partialErrors[] = 'Tebar API: '.($result['error']['message'] ?? 'Gagal memposting ke Tebar API.');
            } else {
                $tebarDispatched = true;
                $postData = $result['body']['data'] ?? $result['body'];
                $tebarPostId = is_array($postData) ? (string) ($postData['id'] ?? '') : '';
                $messages[] = 'Berhasil dikirim ke Tebar API.';

                if ($tebarMediaIds !== [] && Schema::hasTable('media_assets')) {
                    $targetEntries = [];
                    foreach ($tebarTargets as $t) {
                        $aid = (string) $t['account_id'];
                        $accInfo = $accountMap[$aid] ?? null;
                        $targetEntries[] = [
                            'context' => 'composer_post',
                            'platform' => $accInfo['platform'] ?? 'unknown',
                            'platform_label' => $accInfo['platform_label'] ?? 'Platform',
                            'account_id' => $aid,
                            'account_name' => $accInfo['display_name'] ?? $aid,
                            'scheduled_at' => $validated['scheduled_at'] ?? null,
                            'tebar_post_id' => $tebarPostId !== '' ? $tebarPostId : null,
                            'caption_excerpt' => Str::limit((string) ($validated['content'] ?? ''), 90),
                        ];
                    }
                    if ($targetEntries !== []) {
                        MediaAsset::query()
                            ->whereIn('tebar_media_id', $tebarMediaIds)
                            ->get()
                            ->each(fn (MediaAsset $asset) => $asset->appendUsages($targetEntries));
                    }
                }
            }
        }

        // 2. Dispatch Aiograpi targets directly via AiograpiService (1 media or 2-10 Carousel / Album)
        $aiograpiResults = [];
        if ($aiograpiTargets !== []) {
            $mediaItems = $localAssets->map(fn (MediaAsset $asset) => [
                'path' => Storage::disk('local')->path($asset->disk_path),
                'filename' => (string) ($asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file)),
                'mime_type' => (string) ($asset->mime_type ?? ''),
            ])->values()->all();

            foreach ($aiograpiTargets as $t) {
                $aid = trim((string) $t['account_id']);
                $accInfo = $accountMap[$aid] ?? null;
                $conn = $this->resolveAiograpiConnectionForTarget($aid, $accInfo, $sessionProfile);
                if (! $conn) {
                    $partialErrors[] = "Akun {$aid} tidak memiliki koneksi Aiograpi yang aktif/dapat diakses.";
                    continue;
                }

                $targetContent = trim((string) (($t['content'] ?? null) !== null && trim((string) $t['content']) !== ''
                    ? $t['content']
                    : ($validated['content'] ?? '')));
                $opts = is_array($t['options'] ?? null) ? $t['options'] : [];

                $pub = $this->aiograpiService->publishMediaAssets(
                    $conn,
                    $mediaItems,
                    $targetContent,
                    $opts
                );

                $aiograpiResults[] = [
                    'account_id' => $aid,
                    'username' => '@'.($conn->username ?: $conn->session_name),
                    'ok' => $pub['ok'],
                    'endpoint' => $pub['endpoint'],
                    'media_id' => $pub['media_id'],
                    'permalink' => $pub['permalink'],
                    'message' => $pub['message'],
                    'comment_error' => $pub['comment_error'],
                ];

                if ($pub['ok']) {
                    $messages[] = $pub['message'];
                    if (! empty($pub['comment_error'])) {
                        $partialErrors[] = '@'.($conn->username ?: $conn->session_name).' (komentar pertama): '.$pub['comment_error'];
                    }
                    $usageEntry = [[
                        'context' => count($mediaItems) >= 2 ? 'composer_aiograpi_carousel' : 'composer_aiograpi_post',
                        'platform' => 'instagram',
                        'platform_label' => 'Instagram (Aiograpi)',
                        'account_id' => $aid,
                        'account_name' => $conn->display_name ?: '@'.($conn->username ?: $conn->session_name),
                        'scheduled_at' => null,
                        'tebar_post_id' => $pub['media_id'],
                        'permalink' => $pub['permalink'],
                        'caption_excerpt' => Str::limit($targetContent, 90),
                    ]];
                    $localAssets->each(fn (MediaAsset $asset) => $asset->appendUsages($usageEntry));
                } else {
                    $partialErrors[] = '@'.($conn->username ?: $conn->session_name).': '.$pub['message'];
                }
            }
        }

        $aiograpiOkCount = count(array_filter($aiograpiResults, fn (array $r) => ! empty($r['ok'])));
        if (! $tebarDispatched && $aiograpiOkCount === 0) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => implode(' | ', $partialErrors) ?: 'Gagal memposting konten.'],
                'aiograpi_results' => $aiograpiResults,
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'tebar_dispatched' => $tebarDispatched,
            'aiograpi_results' => $aiograpiResults,
            'partial_errors' => $partialErrors,
            'message' => implode(' ', $messages),
            'redirect' => route('posts.index', ['refresh' => 1]),
            'payload' => $tebarDispatched ? $this->fetchPosts($request, true) : null,
        ], 201);
    }

    /**
     * Upload media file locally (MediaAsset) and optionally forward to POST https://api.tebar.app/v1/media/upload.
     */
    public function uploadMedia(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:102400'],
            'skip_tebar' => ['nullable'],
        ]);

        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $file = $request->file('file');
        $uploadPath = ($file->getRealPath() ?: $file->getPathname());
        if (! $file->isValid() || ! is_string($uploadPath) || $uploadPath === '') {
            return response()->json([
                'ok' => false,
                'error' => ['message' => 'File upload tidak valid atau path sementara tidak terbaca.'],
            ], 422);
        }

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $creds = $this->tebarClient->resolveEffectiveCredentials($sessionKey, $sessionProfile);
        $skipTebar = $request->boolean('skip_tebar') || $creds['api_key'] === '';

        $mimeType = trim((string) ($file->getMimeType() ?: $file->getClientMimeType()));
        $ext = strtolower((string) ($file->getClientOriginalExtension()
            ?: ($file->guessExtension() ?: (str_starts_with($mimeType, 'video/') ? 'mp4' : 'png'))));
        $storedName = 'composer_'.Str::lower(Str::random(10)).'.'.$ext;
        $diskPath = Storage::disk('local')->putFileAs('gallery_uploads', $file, $storedName) ?: ('gallery_uploads/'.$storedName);

        $fileSize = (int) ($file->getSize() ?: (@filesize($uploadPath) ?: 0));
        $width = null;
        $height = null;
        if (str_starts_with($mimeType, 'image/') && function_exists('getimagesize')) {
            $localAbs = Storage::disk('local')->path($diskPath);
            $info = @getimagesize(is_file($localAbs) ? $localAbs : $uploadPath);
            if (is_array($info)) {
                $width = $info[0] ?? null;
                $height = $info[1] ?? null;
                if (! empty($info['mime']) && $mimeType === '') {
                    $mimeType = (string) $info['mime'];
                }
            }
        }

        $mediaId = '';
        $media = [
            'type' => str_starts_with($mimeType, 'video/') ? 'video' : 'image',
            'local_only' => true,
        ];

        if (! $skipTebar) {
            $localAbs = Storage::disk('local')->path($diskPath);
            $stream = @fopen(is_file($localAbs) ? $localAbs : $uploadPath, 'rb');
            if ($stream === false) {
                return response()->json([
                    'ok' => false,
                    'error' => ['message' => 'File sementara gagal dibuka untuk diunggah.'],
                ], 422);
            }

            try {
                $result = $this->postService->uploadMedia(
                    $file->getClientOriginalName(),
                    $stream,
                    $sessionKey,
                    $sessionProfile
                );
            } finally {
                if (is_resource($stream)) {
                    @fclose($stream);
                }
            }

            if (! $result['ok']) {
                Storage::disk('local')->delete($diskPath);

                return response()->json([
                    'ok' => false,
                    'error' => $result['error'],
                ], $result['status'] >= 400 ? $result['status'] : 422);
            }

            $media = $result['body']['data'] ?? $result['body'];
            $mediaId = is_array($media) ? (string) ($media['id'] ?? '') : '';
        }

        $assetRecord = MediaAsset::recordAsset([
            'stored_file' => $storedName,
            'disk_path' => $diskPath,
            'original_name' => $file->getClientOriginalName(),
            'renamed_name' => $file->getClientOriginalName(),
            'mime_type' => $mimeType !== '' ? $mimeType : null,
            'file_size' => $fileSize > 0 ? $fileSize : null,
            'width' => $width,
            'height' => $height,
            'source_type' => 'composer_upload',
            'tebar_media_id' => $mediaId !== '' ? $mediaId : null,
        ]);

        if ($mediaId === '' && $assetRecord) {
            $media['id'] = 'local:'.$assetRecord->id;
        }

        return response()->json([
            'ok' => true,
            'media' => $media,
            'media_asset_id' => $assetRecord?->id,
            'tebar_uploaded' => $mediaId !== '',
            'preview_url' => $assetRecord ? route('gallery.preview', $assetRecord) : null,
        ], 201);
    }

    /**
     * Prepare an existing Gallery MediaAsset for single-post composer (forwarding to Tebar API when requested/configured).
     */
    public function uploadFromGallery(Request $request): JsonResponse
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $validated = $request->validate([
            'media_asset_id' => ['required', 'integer', 'min:1'],
            'skip_tebar' => ['nullable'],
        ]);

        /** @var MediaAsset|null $asset */
        $asset = MediaAsset::query()->find((int) $validated['media_asset_id']);
        if (! $asset || ! is_string($asset->disk_path) || $asset->disk_path === '' || ! Storage::disk('local')->exists($asset->disk_path)) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => 'Gambar galeri tidak ditemukan di penyimpanan lokal.'],
            ], 404);
        }

        $filename = (string) ($asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file));
        $isVideo = GalleryController::isVideoAsset($asset);
        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $creds = $this->tebarClient->resolveEffectiveCredentials($sessionKey, $sessionProfile);
        $skipTebar = $request->boolean('skip_tebar') || $creds['api_key'] === '';

        $mediaId = (string) ($asset->tebar_media_id ?? '');
        $media = [
            'id' => $mediaId !== '' ? $mediaId : 'local:'.$asset->id,
            'type' => $isVideo ? 'video' : 'image',
            'local_only' => $mediaId === '',
        ];

        if (! $skipTebar) {
            $absPath = Storage::disk('local')->path($asset->disk_path);
            $stream = is_file($absPath) ? @fopen($absPath, 'rb') : false;

            try {
                $payload = is_resource($stream)
                    ? $stream
                    : (string) Storage::disk('local')->get($asset->disk_path);
                $result = $this->postService->uploadMedia($filename, $payload, $sessionKey, $sessionProfile);
            } finally {
                if (is_resource($stream)) {
                    @fclose($stream);
                }
            }
            if (! $result['ok']) {
                return response()->json([
                    'ok' => false,
                    'error' => $result['error'] ?? ['message' => 'Gagal upload media galeri ke Tebar.'],
                ], $result['status'] >= 400 ? $result['status'] : 422);
            }

            $media = $result['body']['data'] ?? $result['body'];
            $mediaId = is_array($media) ? (string) ($media['id'] ?? '') : '';
            if ($mediaId !== '') {
                $asset->update(['tebar_media_id' => $mediaId]);
            }
        }

        return response()->json([
            'ok' => true,
            'media' => $media,
            'media_asset_id' => $asset->id,
            'media_kind' => $isVideo ? 'video' : 'image',
            'tebar_uploaded' => $mediaId !== '',
            'name' => $filename,
            'preview_url' => route('gallery.preview', $asset),
        ], 201);
    }

    /**
     * Edit an unpublished post via PATCH https://api.tebar.app/v1/posts/{id}.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'content' => ['required', 'string', 'max:5000'],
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
        $rawLimit = trim((string) $request->query('limit', '50'));
        $fetchAll = strtolower($rawLimit) === 'all';
        $limit = $fetchAll ? 100 : max(10, min(100, (int) $rawLimit));
        $cursor = trim((string) $request->query('cursor', ''));
        $page = max(1, (int) $request->query('page', 1));

        $splitParam = fn (string $key): array => array_values(array_filter(
            array_map('trim', explode(',', (string) $request->query($key, ''))),
            fn (string $v) => $v !== ''
        ));

        $filters = [
            'platforms' => $splitParam('platforms'),
            'statuses' => $splitParam('statuses'),
            'schedules' => $splitParam('schedules'),
            'q' => trim((string) $request->query('q', '')),
            'counts_only' => $request->boolean('counts_only'),
        ];

        return $this->postService->listPosts(
            $sessionKey,
            $sessionProfile,
            $forceRefresh,
            $limit,
            $cursor !== '' ? $cursor : null,
            $page,
            $fetchAll,
            $filters
        );
    }

    /**
     * @param  array<int, int|string>  $mediaAssetIds
     * @param  array<int, string>  $mediaIds
     * @return \Illuminate\Support\Collection<int, MediaAsset>
     */
    private function resolveReferencedMediaAssets(array $mediaAssetIds, array $mediaIds)
    {
        if (! Schema::hasTable('media_assets')) {
            return collect();
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $mediaAssetIds), fn ($id) => $id > 0)));
        $tebarIds = [];

        foreach ($mediaIds as $mid) {
            $str = trim((string) $mid);
            if ($str === '') {
                continue;
            }
            if (preg_match('/^local:(\d+)$/', $str, $m)) {
                $ids[] = (int) $m[1];
            } else {
                $tebarIds[] = $str;
            }
        }

        $ids = array_values(array_unique($ids));
        if ($ids === [] && $tebarIds === []) {
            return collect();
        }

        $assets = MediaAsset::query()
            ->when($ids !== [] && $tebarIds !== [], fn ($q) => $q->whereIn('id', $ids)->orWhereIn('tebar_media_id', $tebarIds))
            ->when($ids !== [] && $tebarIds === [], fn ($q) => $q->whereIn('id', $ids))
            ->when($ids === [] && $tebarIds !== [], fn ($q) => $q->whereIn('tebar_media_id', $tebarIds))
            ->get();

        // Preserve submission slide order so Carousel / Album order matches the composer
        $idOrder = array_flip($ids);
        $tebarOrder = array_flip($tebarIds);

        return $assets->sortBy(function (MediaAsset $a) use ($idOrder, $tebarOrder): int {
            if (isset($idOrder[$a->id])) {
                return (int) $idOrder[$a->id];
            }
            if ($a->tebar_media_id && isset($tebarOrder[$a->tebar_media_id])) {
                return 100000 + (int) $tebarOrder[$a->tebar_media_id];
            }

            return 200000 + (int) $a->id;
        })->values();
    }

    /**
     * @param  array<string, mixed>|null  $accInfo
     */
    private function resolveAiograpiConnectionForTarget(string $accountId, ?array $accInfo, ?string $workspaceId): ?InstagramConnection
    {
        if (! InstagramConnection::tableReady()) {
            return null;
        }

        $user = Auth::user();
        $connId = null;

        if (preg_match('/^ig_priv:(\d+)$/', $accountId, $m)) {
            $connId = (int) $m[1];
        } elseif (! empty($accInfo['aiograpi_connection_id'])) {
            $connId = (int) $accInfo['aiograpi_connection_id'];
        }

        if ($connId !== null && $connId > 0) {
            return InstagramConnection::query()
                ->accessibleBy($user, $workspaceId)
                ->whereKey($connId)
                ->first();
        }

        return InstagramConnection::query()
            ->accessibleBy($user, $workspaceId)
            ->where('tebar_account_id', $accountId)
            ->first();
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
