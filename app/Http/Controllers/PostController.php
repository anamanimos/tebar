<?php

namespace App\Http\Controllers;

use App\Models\Idea;
use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Models\RecurringPostSchedule;
use App\Services\RecurringPostService;
use App\Services\TebarAccountService;
use App\Services\TebarApiClient;
use App\Services\TebarPostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        private readonly RecurringPostService $recurringPostService,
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

        $recurringSchedulesCount = RecurringPostSchedule::tableReady()
            ? RecurringPostSchedule::query()
                ->accessibleBy($request->user(), (string) ($accountsPayload['profile_id'] ?? ''))
                ->whereIn('status', [RecurringPostSchedule::STATUS_ACTIVE, RecurringPostSchedule::STATUS_PAUSED])
                ->count()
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
            'recurringSchedulesCount' => $recurringSchedulesCount,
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
            'publish_mode' => ['nullable', 'string', 'in:now,schedule,recurring'],
            'recurring' => ['nullable', 'array'],
            'recurring.start_at' => ['nullable', 'string', 'max:40'],
            'recurring.interval_value' => ['nullable', 'integer', 'min:1', 'max:365'],
            'recurring.interval_unit' => ['nullable', 'string', 'in:hours,days,weeks'],
            'recurring.limit_type' => ['nullable', 'string', 'in:end_at,max_runs,both'],
            'recurring.end_at' => ['nullable', 'string', 'max:40'],
            'recurring.max_runs' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $publishMode = (string) ($validated['publish_mode'] ?? 'now');

        if ($publishMode === 'recurring') {
            $recRes = $this->recurringPostService->createSchedule(
                $validated,
                $request->user(),
                $sessionKey,
                (string) ($sessionProfile ?? '')
            );

            if (! $recRes['ok']) {
                return response()->json([
                    'ok' => false,
                    'error' => ['message' => $recRes['error'] ?? 'Gagal membuat jadwal berulang.'],
                ], 422);
            }

            /** @var RecurringPostSchedule $schedule */
            $schedule = $recRes['schedule'];
            $runRes = $recRes['run_result'] ?? null;
            $limitNote = $schedule->max_runs ? "maks. {$schedule->max_runs}x" : '';
            if ($schedule->end_at) {
                $endWib = $schedule->end_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';
                $limitNote = $limitNote !== '' ? "{$limitNote} / s.d. {$endWib}" : "s.d. {$endWib}";
            }

            return response()->json([
                'ok' => true,
                'is_recurring' => true,
                'schedule' => $this->recurringPostService->serializeSchedule($schedule),
                'run_result' => $runRes,
                'partial_errors' => is_array($runRes['partial_errors'] ?? null) ? $runRes['partial_errors'] : [],
                'message' => 'Jadwal berulang aktif ('.$schedule->intervalHumanLabel().($limitNote !== '' ? ', '.$limitNote : '').').',
                'redirect' => route('posts.index', ['refresh' => 1]),
            ], 201);
        }

        $accsPayload = $this->accountService->listAccounts($sessionKey, $sessionProfile, false);
        $accountMap = [];
        foreach ($accsPayload['accounts'] as $a) {
            $accountMap[(string) ($a['id'] ?? '')] = $a;
        }

        $normalizedTargets = ! empty($validated['targets']) && is_array($validated['targets'])
            ? $validated['targets']
            : array_map(fn ($aid) => ['account_id' => (string) $aid], (array) ($validated['account_ids'] ?? []));

        if (! empty($validated['scheduled_at'])) {
            $tebarTargets = [];
            $directTargets = [];
            $directAiograpiTargets = [];

            foreach ($normalizedTargets as $t) {
                $aid = trim((string) ($t['account_id'] ?? ''));
                if ($aid === '') {
                    continue;
                }
                $accInfo = $accountMap[$aid] ?? null;
                $provider = (string) ($accInfo['provider'] ?? '');
                $via = strtolower(trim((string) ($t['publish_via'] ?? ($t['options']['publish_via'] ?? ''))));

                $isGowa = str_starts_with($aid, 'wa:')
                    || str_starts_with($aid, 'wa_nl:')
                    || in_array($provider, ['gowa_whatsapp', 'gowa_whatsapp_newsletter'], true);
                $isAiograpi = str_starts_with($aid, 'ig_priv:')
                    || $provider === 'aiograpi_instagram'
                    || $via === 'aiograpi';

                if ($isGowa || $isAiograpi) {
                    $directTargets[] = $t;
                    if ($isAiograpi) {
                        $directAiograpiTargets[] = $t;
                    }
                } else {
                    $tebarTargets[] = $t;
                }
            }

            if ($directTargets !== []) {
                if ($directErr = $this->recurringPostService->validateAiograpiTargets($validated, $directAiograpiTargets)) {
                    return response()->json([
                        'ok' => false,
                        'error' => ['message' => $directErr],
                    ], 422);
                }

                $tebarDispatched = false;
                $partialErrors = [];
                $messages = [];

                if ($tebarTargets !== []) {
                    $tebarOnly = $validated;
                    $tebarOnly['targets'] = $tebarTargets;
                    $tebarRes = $this->recurringPostService->dispatchPayload(
                        $tebarOnly,
                        $accountMap,
                        $sessionKey,
                        $sessionProfile,
                        $request->user()
                    );
                    if (! $tebarRes['ok']) {
                        $partialErrors[] = $tebarRes['error_message'];
                    } else {
                        $tebarDispatched = true;
                        $messages = array_merge($messages, $tebarRes['messages']);
                    }
                }

                $directOnly = $validated;
                $directOnly['targets'] = $directTargets;
                $schedRes = $this->recurringPostService->createOneTimeSchedule(
                    $directOnly,
                    (string) $validated['scheduled_at'],
                    $request->user(),
                    $sessionKey,
                    (string) ($sessionProfile ?? '')
                );

                if (! $schedRes['ok']) {
                    return response()->json([
                        'ok' => false,
                        'error' => ['message' => $schedRes['error'] ?? 'Gagal menjadwalkan post.'],
                    ], 422);
                }

                /** @var RecurringPostSchedule $schedule */
                $schedule = $schedRes['schedule'];
                $runRes = $schedRes['run_result'] ?? null;
                if (is_array($runRes['partial_errors'] ?? null)) {
                    $partialErrors = array_merge($partialErrors, $runRes['partial_errors']);
                }
                $messages[] = 'Post dijadwalkan untuk '.$schedule->start_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB.';

                return response()->json([
                    'ok' => true,
                    'tebar_dispatched' => $tebarDispatched,
                    'is_one_time_scheduled' => true,
                    'schedule' => $this->recurringPostService->serializeSchedule($schedule),
                    'run_result' => $runRes,
                    'partial_errors' => $partialErrors,
                    'message' => implode(' ', $messages),
                    'redirect' => route('posts.index', ['refresh' => 1]),
                ], 201);
            }
        }

        $res = $this->recurringPostService->dispatchPayload(
            $validated,
            $accountMap,
            $sessionKey,
            $sessionProfile,
            $request->user()
        );

        if (! $res['ok']) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $res['error_message']],
                'aiograpi_results' => $res['aiograpi_results'],
                'gowa_results' => $res['gowa_results'],
            ], $res['http_status']);
        }

        return response()->json([
            'ok' => true,
            'tebar_dispatched' => $res['tebar_dispatched'],
            'aiograpi_results' => $res['aiograpi_results'],
            'gowa_results' => $res['gowa_results'],
            'partial_errors' => $res['partial_errors'],
            'message' => implode(' ', $res['messages']),
            'redirect' => route('posts.index', ['refresh' => 1]),
            'payload' => $res['tebar_dispatched'] ? $this->fetchPosts($request, true) : null,
        ], 201);
    }

    /**
     * List workspace recurring post schedules for management modal on /posts/create.
     */
    public function recurringIndex(Request $request): JsonResponse
    {
        if (! RecurringPostSchedule::tableReady()) {
            return response()->json(['ok' => true, 'schedules' => []]);
        }

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $schedules = RecurringPostSchedule::query()
            ->accessibleBy($request->user(), (string) ($sessionProfile ?? ''))
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->map(fn (RecurringPostSchedule $s) => $this->recurringPostService->serializeSchedule($s))
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'schedules' => $schedules,
        ]);
    }

    /**
     * Pause or resume an active/paused recurring post schedule.
     */
    public function recurringToggle(Request $request, RecurringPostSchedule $schedule): JsonResponse
    {
        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $allowed = RecurringPostSchedule::query()
            ->accessibleBy($request->user(), (string) ($sessionProfile ?? ''))
            ->whereKey($schedule->id)
            ->exists();

        if (! $allowed) {
            return response()->json(['ok' => false, 'message' => 'Tidak memiliki akses ke jadwal ini.'], 403);
        }

        if ($schedule->status === RecurringPostSchedule::STATUS_COMPLETED) {
            return response()->json(['ok' => false, 'message' => 'Jadwal yang sudah selesai tidak dapat diaktifkan lagi.'], 422);
        }

        $nextStatus = $schedule->status === RecurringPostSchedule::STATUS_ACTIVE
            ? RecurringPostSchedule::STATUS_PAUSED
            : RecurringPostSchedule::STATUS_ACTIVE;

        $update = ['status' => $nextStatus];
        if ($nextStatus === RecurringPostSchedule::STATUS_ACTIVE && (! $schedule->next_run_at || $schedule->next_run_at->lessThanOrEqualTo(now()))) {
            $update['next_run_at'] = now()->addMinutes(max(15, (int) $schedule->interval_minutes));
        }
        $schedule->update($update);

        return response()->json([
            'ok' => true,
            'schedule' => $this->recurringPostService->serializeSchedule($schedule->fresh()),
            'message' => $nextStatus === RecurringPostSchedule::STATUS_ACTIVE ? 'Jadwal berulang dilanjutkan.' : 'Jadwal berulang dijeda.',
        ]);
    }

    /**
     * Delete a recurring post schedule.
     */
    public function recurringDestroy(Request $request, RecurringPostSchedule $schedule): JsonResponse
    {
        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $allowed = RecurringPostSchedule::query()
            ->accessibleBy($request->user(), (string) ($sessionProfile ?? ''))
            ->whereKey($schedule->id)
            ->exists();

        if (! $allowed) {
            return response()->json(['ok' => false, 'message' => 'Tidak memiliki akses ke jadwal ini.'], 403);
        }

        $schedule->delete();

        return response()->json([
            'ok' => true,
            'message' => 'Jadwal berulang berhasil dihapus.',
        ]);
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
            'account_id' => ['nullable', 'string', 'max:120'],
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
     * Cancel an unpublished (scheduled/draft) post via DELETE https://api.tebar.app/v1/posts/{id}.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $accountIds = trim((string) $request->input('account_ids', $request->query('account_ids', '')));

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $result = $this->postService->cancelPost(
            $id,
            $accountIds !== '' ? $accountIds : null,
            $sessionKey,
            $sessionProfile
        );

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'error' => $result['error'],
            ], $result['status'] >= 400 ? $result['status'] : 422);
        }

        return response()->json([
            'ok' => true,
            'post' => $result['body']['data'] ?? $result['body'],
            'message' => 'Post berhasil dibatalkan.',
            'payload' => $this->fetchPosts($request, true),
        ]);
    }

    /**
     * Bulk cancel multiple unpublished (scheduled/draft) posts via DELETE https://api.tebar.app/v1/posts/{id}.
     */
    public function bulkCancel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.post_id' => ['required', 'string', 'max:120'],
            'items.*.account_id' => ['nullable', 'string', 'max:120'],
        ]);

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $result = $this->postService->bulkCancelPosts($validated['items'], $sessionKey, $sessionProfile);

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'succeeded_count' => $result['succeeded_count'],
                'failed_count' => $result['failed_count'],
                'errors' => $result['errors'],
                'error' => $result['error'],
            ], $result['status'] >= 400 ? $result['status'] : 422);
        }

        $msg = $result['failed_count'] > 0
            ? "{$result['succeeded_count']} target post dibatalkan, {$result['failed_count']} gagal."
            : "{$result['succeeded_count']} target post berhasil dibatalkan.";

        return response()->json([
            'ok' => true,
            'succeeded_count' => $result['succeeded_count'],
            'failed_count' => $result['failed_count'],
            'errors' => $result['errors'],
            'message' => $msg,
            'payload' => $this->fetchPosts($request, true),
        ]);
    }

    /**
     * Bulk reschedule scheduled posts (either selected rows or all currently scheduled posts).
     */
    public function bulkSchedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['required', 'in:selected,all_scheduled'],
            'items' => ['required_if:scope,selected', 'nullable', 'array', 'max:500'],
            'items.*.post_id' => ['required_with:items', 'string', 'max:120'],
            'items.*.account_id' => ['nullable', 'string', 'max:120'],
            'items.*.scheduled_ts' => ['nullable', 'integer'],
            'filters' => ['nullable', 'array'],
            'start_at' => ['required', 'string', 'max:40'],
            'interval_min' => ['required', 'integer', 'min:1', 'max:10080'],
            'interval_max' => ['required', 'integer', 'min:1', 'max:10080'],
            'interval_unit' => ['required', 'in:minutes,hours'],
            'distribution_mode' => ['required', 'in:sequential,per_account'],
            'order_mode' => ['nullable', 'in:existing,random'],
        ]);

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $result = $this->postService->bulkSchedulePosts($validated, $sessionKey, $sessionProfile);

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'total_targets' => $result['total_targets'],
                'succeeded_count' => $result['succeeded_count'],
                'failed_count' => $result['failed_count'],
                'errors' => $result['errors'],
                'error' => $result['error'],
            ], $result['status'] >= 400 ? $result['status'] : 422);
        }

        $msg = $result['failed_count'] > 0
            ? "{$result['succeeded_count']} post berhasil dijadwalkan ulang, {$result['failed_count']} gagal."
            : "{$result['succeeded_count']} post berhasil dijadwalkan ulang.";

        return response()->json([
            'ok' => true,
            'total_targets' => $result['total_targets'],
            'succeeded_count' => $result['succeeded_count'],
            'failed_count' => $result['failed_count'],
            'errors' => $result['errors'],
            'message' => $msg,
            'payload' => $this->fetchPosts($request, true),
        ]);
    }

    /**
     * Duplicate an existing post via Tebar API or local Aiograpi/GOWA dispatcher & scheduler.
     */
    public function duplicate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source_post_id' => ['nullable', 'string', 'max:120'],
            'account_id' => ['nullable', 'string', 'max:120'],
            'publish_via' => ['nullable', 'string', 'max:30'],
            'target_options' => ['nullable', 'array'],
            'content' => ['nullable', 'string', 'max:5000'],
            'account_ids' => ['required', 'array', 'min:1'],
            'account_ids.*' => ['required', 'string'],
            'media_asset_ids' => ['nullable', 'array'],
            'media_asset_ids.*' => ['integer', 'min:1'],
            'media_urls' => ['nullable', 'array'],
            'media_urls.*' => ['string'],
            'scheduled_at' => ['nullable', 'string', 'max:40'],
        ]);

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);

        $sourcePostId = trim((string) ($validated['source_post_id'] ?? ''));
        $mediaAssetIds = array_values(array_filter(array_map('intval', (array) ($validated['media_asset_ids'] ?? []))));
        $mediaIds = [];
        $mediaUrls = array_values(array_filter(array_map('strval', (array) ($validated['media_urls'] ?? []))));
        $inheritedVia = strtolower(trim((string) ($validated['publish_via'] ?? '')));
        $inheritedOptions = is_array($validated['target_options'] ?? null) ? $validated['target_options'] : [];

        if (str_starts_with($sourcePostId, 'local_sched:') && RecurringPostSchedule::tableReady()) {
            $schedId = (int) substr($sourcePostId, strlen('local_sched:'));
            $sourceSched = RecurringPostSchedule::query()
                ->accessibleBy($request->user(), (string) ($sessionProfile ?? ''))
                ->find($schedId);

            if ($sourceSched) {
                if ($mediaAssetIds === []) {
                    $mediaAssetIds = array_values(array_filter(array_map('intval', (array) ($sourceSched->media_asset_ids ?? []))));
                }
                $mediaIds = array_values(array_filter(array_map('strval', (array) ($sourceSched->media_ids ?? []))));
                if ($mediaUrls === [] && is_array($sourceSched->media_urls)) {
                    $mediaUrls = array_values(array_filter(array_map('strval', $sourceSched->media_urls)));
                }
                $sourceAccId = trim((string) ($validated['account_id'] ?? ($validated['account_ids'][0] ?? '')));
                foreach ((array) ($sourceSched->targets ?? []) as $st) {
                    if (! is_array($st)) {
                        continue;
                    }
                    if ($sourceAccId === '' || trim((string) ($st['account_id'] ?? '')) === $sourceAccId) {
                        if ($inheritedVia === '' && ! empty($st['publish_via'])) {
                            $inheritedVia = strtolower(trim((string) $st['publish_via']));
                        }
                        if ($inheritedOptions === [] && is_array($st['options'] ?? null)) {
                            $inheritedOptions = $st['options'];
                        }
                        break;
                    }
                }
            }
        }

        $accsPayload = $this->accountService->listAccounts($sessionKey, $sessionProfile, false);
        $accountMap = [];
        foreach ((array) ($accsPayload['accounts'] ?? []) as $a) {
            $accountMap[(string) ($a['id'] ?? '')] = $a;
        }

        $tebarTargets = [];
        $directTargets = [];
        $directAiograpiTargets = [];

        foreach ((array) $validated['account_ids'] as $rawAid) {
            $aid = trim((string) $rawAid);
            if ($aid === '') {
                continue;
            }
            $accInfo = $accountMap[$aid] ?? null;
            $provider = (string) ($accInfo['provider'] ?? '');
            $via = $inheritedVia;

            $isGowa = str_starts_with($aid, 'wa:')
                || str_starts_with($aid, 'wa_nl:')
                || in_array($provider, ['gowa_whatsapp', 'gowa_whatsapp_newsletter'], true)
                || $via === 'gowa';
            $isAiograpi = ! $isGowa && (
                str_starts_with($aid, 'ig_priv:')
                || $provider === 'aiograpi_instagram'
                || $via === 'aiograpi'
            );

            $targetObj = ['account_id' => $aid];
            if ($inheritedOptions !== []) {
                $targetObj['options'] = $inheritedOptions;
            }

            if ($isGowa || $isAiograpi) {
                $targetObj['publish_via'] = $isGowa ? 'gowa' : 'aiograpi';
                $directTargets[] = $targetObj;
                if ($isAiograpi) {
                    $directAiograpiTargets[] = $targetObj;
                }
            } else {
                $tebarTargets[] = $targetObj;
            }
        }

        if ($directTargets !== []) {
            // Local Aiograpi assets override URL lists so validation recognizes local media cleanly
            $directMediaUrls = $mediaAssetIds !== [] ? [] : $mediaUrls;
            $dispatchPayload = [
                'content' => (string) ($validated['content'] ?? ''),
                'targets' => $directTargets,
                'media_ids' => $mediaIds,
                'media_asset_ids' => $mediaAssetIds,
                'media_urls' => $directMediaUrls,
            ];

            if ($directAiograpiTargets !== []) {
                if ($directErr = $this->recurringPostService->validateAiograpiTargets($dispatchPayload, $directAiograpiTargets)) {
                    return response()->json([
                        'ok' => false,
                        'error' => ['message' => $directErr],
                    ], 422);
                }
            }

            $messages = [];
            if ($tebarTargets !== []) {
                $tebarPayload = [
                    'content' => (string) ($validated['content'] ?? ''),
                    'targets' => $tebarTargets,
                    'media_ids' => $mediaIds,
                    'media_asset_ids' => $mediaAssetIds,
                    'media_urls' => $mediaUrls,
                    'scheduled_at' => $validated['scheduled_at'] ?? null,
                ];
                $tebarRes = $this->recurringPostService->dispatchPayload(
                    $tebarPayload,
                    $accountMap,
                    $sessionKey,
                    $sessionProfile,
                    $request->user()
                );
                if (! $tebarRes['ok']) {
                    return response()->json([
                        'ok' => false,
                        'error' => ['message' => $tebarRes['error_message']],
                    ], $tebarRes['http_status']);
                }
                $messages = array_merge($messages, $tebarRes['messages']);
            }

            if (! empty($validated['scheduled_at'])) {
                $schedRes = $this->recurringPostService->createOneTimeSchedule(
                    $dispatchPayload,
                    (string) $validated['scheduled_at'],
                    $request->user(),
                    $sessionKey,
                    (string) ($sessionProfile ?? '')
                );

                if (! $schedRes['ok']) {
                    return response()->json([
                        'ok' => false,
                        'error' => ['message' => $schedRes['error'] ?? 'Gagal menjadwalkan duplikat post.'],
                    ], 422);
                }

                $messages[] = 'Post berhasil diduplikasi & dijadwalkan.';
            } else {
                $res = $this->recurringPostService->dispatchPayload(
                    $dispatchPayload,
                    $accountMap,
                    $sessionKey,
                    $sessionProfile,
                    $request->user()
                );
                if (! $res['ok']) {
                    return response()->json([
                        'ok' => false,
                        'error' => ['message' => $res['error_message']],
                    ], $res['http_status']);
                }
                $messages = array_merge($messages, $res['messages']);
            }

            return response()->json([
                'ok' => true,
                'message' => implode(' ', array_unique($messages)) ?: 'Post berhasil diduplikasi.',
                'payload' => $this->fetchPosts($request, true),
            ]);
        }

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
            'accounts' => $splitParam('accounts'),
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
