<?php

namespace App\Http\Controllers;

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Services\TebarAccountService;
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
        ]);

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $result = $this->postService->createPost($validated, $sessionKey, $sessionProfile);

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
                MediaAsset::query()
                    ->whereIn('tebar_media_id', $validated['media_ids'])
                    ->get()
                    ->each(fn (MediaAsset $asset) => $asset->appendUsages($targetEntries));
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
            'file' => ['required', 'file', 'max:102400'],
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

        $stream = @fopen($uploadPath, 'rb');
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
            return response()->json([
                'ok' => false,
                'error' => $result['error'],
            ], $result['status'] >= 400 ? $result['status'] : 422);
        }

        $media = $result['body']['data'] ?? $result['body'];
        $mediaId = is_array($media) ? (string) ($media['id'] ?? '') : '';
        $mimeType = trim((string) ($file->getMimeType() ?: $file->getClientMimeType()));
        $ext = strtolower((string) ($file->getClientOriginalExtension()
            ?: ($file->guessExtension() ?: (str_starts_with($mimeType, 'video/') ? 'mp4' : 'png'))));
        $storedName = 'composer_'.Str::lower(Str::random(10)).'.'.$ext;
        $diskPath = Storage::disk('local')->putFileAs('gallery_uploads', $file, $storedName) ?: ('gallery_uploads/'.$storedName);

        $fileSize = (int) ($file->getSize() ?: (@filesize($uploadPath) ?: 0));
        $width = null;
        $height = null;
        if (str_starts_with($mimeType, 'image/') && function_exists('getimagesize')) {
            $info = @getimagesize($uploadPath);
            if (is_array($info)) {
                $width = $info[0] ?? null;
                $height = $info[1] ?? null;
                if (! empty($info['mime']) && $mimeType === '') {
                    $mimeType = (string) $info['mime'];
                }
            }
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

        return response()->json([
            'ok' => true,
            'media' => $media,
            'media_asset_id' => $assetRecord?->id,
            'preview_url' => $assetRecord ? route('gallery.preview', $assetRecord) : null,
        ], 201);
    }

    /**
     * Upload an existing Gallery MediaAsset to POST https://api.tebar.app/v1/media/upload for single-post composer.
     */
    public function uploadFromGallery(Request $request): JsonResponse
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $validated = $request->validate([
            'media_asset_id' => ['required', 'integer', 'min:1'],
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
        $absPath = Storage::disk('local')->path($asset->disk_path);
        $stream = is_file($absPath) ? @fopen($absPath, 'rb') : false;

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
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

        return response()->json([
            'ok' => true,
            'media' => $media,
            'media_asset_id' => $asset->id,
            'media_kind' => GalleryController::isVideoAsset($asset) ? 'video' : 'image',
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
