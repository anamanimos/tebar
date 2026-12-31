<?php

namespace App\Http\Controllers;

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Services\TebarAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class GalleryController extends Controller
{
    private const DEFAULT_PER_PAGE = 24;

    private const STORAGE_QUOTA_BYTES = 5368709120; // 5 GB

    private const VIDEO_EXTENSIONS = ['mp4', 'mov', 'webm', 'm4v', 'avi', 'mkv', 'mpeg', 'mpg', '3gp'];

    public function __construct(
        private readonly TebarAccountService $accountService,
    ) {}

    /**
     * Render /gallery showing initial paginated uploaded/generated media and where each item was used.
     */
    public function index(Request $request): View
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');
        $payload = $this->accountService->listAccounts(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
            false
        );

        $search = trim((string) $request->query('q', ''));
        $source = trim((string) $request->query('source', 'all'));
        $usageFilter = trim((string) $request->query('usage', 'all'));
        $mediaType = trim((string) $request->query('type', 'all'));
        if (! in_array($mediaType, ['all', 'image', 'video'], true)) {
            $mediaType = 'all';
        }
        $perPage = max(1, min(100, (int) $request->query('per_page', self::DEFAULT_PER_PAGE)));

        $result = $this->queryFilteredAssets($search, $source, $usageFilter, [], false, $mediaType);
        $filteredTotal = $result['assets']->count();
        $firstPageAssets = $result['assets']->slice(0, $perPage)->values();

        return view('gallery', [
            'payload' => $payload,
            'activeNav' => 'gallery',
            'assets' => $firstPageAssets,
            'filters' => [
                'q' => $search,
                'source' => $source,
                'usage' => $usageFilter,
                'type' => $mediaType,
            ],
            'stats' => $result['stats'],
            'storage' => $result['storage'],
            'pagination' => [
                'page' => 1,
                'per_page' => $perPage,
                'filtered_total' => $filteredTotal,
                'has_more' => $filteredTotal > $firstPageAssets->count(),
                'next_page' => $filteredTotal > $firstPageAssets->count() ? 2 : null,
            ],
        ]);
    }

    /**
     * JSON API for Gallery infinite scroll & Gallery Picker modal (with search, type, source, and used/unused filter).
     */
    public function apiIndex(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $source = trim((string) $request->query('source', 'all'));
        $usageFilter = trim((string) $request->query('usage', 'all'));
        $mediaType = trim((string) $request->query('type', 'all'));
        if (! in_array($mediaType, ['all', 'image', 'video'], true)) {
            $mediaType = 'all';
        }
        $requireExistingFile = $request->has('require_file') ? $request->boolean('require_file') : true;

        $rawInUse = (string) $request->query('in_use_ids', '');
        $inUseIds = array_values(array_unique(array_filter(
            array_map('intval', preg_split('/[\s,]+/', $rawInUse) ?: []),
            fn (int $id) => $id > 0
        )));

        $result = $this->queryFilteredAssets($search, $source, $usageFilter, $inUseIds, $requireExistingFile, $mediaType);
        $filtered = $result['assets'];
        $filteredTotal = $filtered->count();

        $isPaginated = $request->has('page') || $request->has('per_page');
        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(100, (int) $request->query('per_page', self::DEFAULT_PER_PAGE)));

        if ($isPaginated) {
            $slice = $filtered->slice(($page - 1) * $perPage, $perPage)->values();
            $hasMore = ($page * $perPage) < $filteredTotal;
        } else {
            $slice = $filtered;
            $hasMore = false;
        }

        $items = $slice->map(fn (MediaAsset $asset) => $this->serializeAsset($asset, $inUseIds))->values();

        return response()->json([
            'ok' => true,
            'stats' => $result['stats'],
            'storage' => $result['storage'],
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $isPaginated ? $perPage : $filteredTotal,
                'filtered_total' => $filteredTotal,
                'has_more' => $hasMore,
                'next_page' => $hasMore ? $page + 1 : null,
            ],
        ]);
    }

    /**
     * Direct media upload (photo/video up to 100 MB) from the /gallery page.
     */
    public function upload(Request $request): JsonResponse
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $request->validate([
            'file' => ['required', 'file', 'max:102400'],
        ]);

        $file = $request->file('file');
        $uploadPath = ($file->getRealPath() ?: $file->getPathname());
        if (! $file->isValid() || ! is_string($uploadPath) || $uploadPath === '') {
            return response()->json([
                'ok' => false,
                'error' => ['message' => 'File upload tidak valid atau tidak dapat dibaca.'],
            ], 422);
        }

        $mimeType = trim((string) ($file->getMimeType() ?: $file->getClientMimeType()));
        $ext = strtolower((string) ($file->getClientOriginalExtension()
            ?: ($file->guessExtension() ?: (str_starts_with($mimeType, 'video/') ? 'mp4' : 'png'))));
        $storedName = 'media_'.Str::lower(Str::random(10)).'.'.$ext;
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

        $asset = MediaAsset::recordAsset([
            'stored_file' => $storedName,
            'disk_path' => $diskPath,
            'original_name' => $file->getClientOriginalName(),
            'renamed_name' => $file->getClientOriginalName(),
            'mime_type' => $mimeType !== '' ? $mimeType : null,
            'file_size' => $fileSize > 0 ? $fileSize : null,
            'width' => $width,
            'height' => $height,
            'source_type' => 'manual_single',
        ]);

        if (! $asset) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => 'Gagal menyimpan metadata media ke database.'],
            ], 500);
        }

        $fresh = $this->queryFilteredAssets('', 'all', 'all', [], false, 'all');

        return response()->json([
            'ok' => true,
            'item' => $this->serializeAsset($asset, []),
            'stats' => $fresh['stats'],
            'storage' => $fresh['storage'],
            'message' => 'Media berhasil diunggah ke galeri.',
        ], 201);
    }

    /**
     * Normalize a MediaAsset record into a consistent JSON payload for infinite scroll and gallery picker.
     *
     * @param  array<int, int>  $inUseIds
     * @return array<string, mixed>
     */
    private function serializeAsset(MediaAsset $asset, array $inUseIds): array
    {
        $sourceLabels = [
            'ai_generated' => 'AI Generated',
            'manual_bulk' => 'Upload Bulk',
            'manual_single' => 'Upload Satuan',
            'reference' => 'Gambar Acuan',
            'composer_upload' => 'Upload Post',
            'gemini_canvas' => 'Gemini Canvas',
            'claude_mcp' => 'Claude MCP',
        ];

        $usages = is_array($asset->usages) ? array_values($asset->usages) : [];
        $dbUsedCount = count($usages);
        $inCurrentBatch = in_array($asset->id, $inUseIds, true);
        $isUsed = $dbUsedCount > 0 || $inCurrentBatch;
        $latestUsage = $dbUsedCount > 0 ? $usages[$dbUsedCount - 1] : null;
        $usageSummary = null;
        if ($latestUsage) {
            $plat = $latestUsage['platform_label'] ?? ucfirst((string) ($latestUsage['platform'] ?? 'Platform'));
            $acc = $latestUsage['account_name'] ?? ($latestUsage['account_id'] ?? '');
            $usageSummary = trim($plat.($acc !== '' ? ' · '.$acc : ''));
        } elseif ($inCurrentBatch) {
            $usageSummary = 'Sedang dipakai di antrean Bulk Post';
        }

        $displayName = $asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file);
        $isVideo = self::isVideoAsset($asset);
        $fileBytes = (int) ($asset->file_size ?: 0);

        return [
            'id' => $asset->id,
            'asset_id' => $asset->asset_id,
            'stored_file' => $asset->stored_file,
            'original_name' => $asset->original_name,
            'renamed_name' => $asset->renamed_name,
            'display_name' => $displayName,
            'source_type' => $asset->source_type,
            'source_label' => $sourceLabels[$asset->source_type] ?? ucfirst((string) $asset->source_type),
            'mime_type' => $asset->mime_type,
            'media_kind' => $isVideo ? 'video' : 'image',
            'is_video' => $isVideo,
            'file_size' => $fileBytes,
            'size_kb' => max(1, (int) round($fileBytes / 1024)),
            'size_formatted' => self::formatBytes($fileBytes),
            'width' => $asset->width,
            'height' => $asset->height,
            'usage_count' => $dbUsedCount,
            'usages' => $usages,
            'in_current_batch' => $inCurrentBatch,
            'is_used' => $isUsed,
            'usage_summary' => $usageSummary,
            'preview_url' => route('gallery.preview', $asset),
            'delete_url' => route('gallery.destroy', $asset),
            'created_at' => optional($asset->created_at)->format('d M H:i'),
        ];
    }

    public static function isVideoAsset(MediaAsset $asset): bool
    {
        $mime = strtolower(trim((string) $asset->mime_type));
        if (str_starts_with($mime, 'video/')) {
            return true;
        }

        foreach ([$asset->disk_path, $asset->stored_file, $asset->renamed_name, $asset->original_name] as $candidate) {
            $ext = strtolower(pathinfo((string) $candidate, PATHINFO_EXTENSION));
            if ($ext !== '' && in_array($ext, self::VIDEO_EXTENSIONS, true)) {
                return true;
            }
        }

        return false;
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 KB';
        }
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2, ',', '.').' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, ',', '.').' MB';
        }

        return max(1, (int) round($bytes / 1024)).' KB';
    }

    /**
     * Filter gallery assets and compute usage + storage statistics consistently for HTML and JSON views.
     *
     * @param  array<int, int>  $inUseIds
     * @return array{
     *   stats: array{total: int, used: int, unused: int, publications: int, images: int, videos: int},
     *   storage: array{used_bytes: int, quota_bytes: int, used_formatted: string, quota_formatted: string, percent: float},
     *   assets: \Illuminate\Support\Collection<int, MediaAsset>
     * }
     */
    private function queryFilteredAssets(
        string $search,
        string $source,
        string $usageFilter,
        array $inUseIds,
        bool $requireExistingFile,
        string $mediaType = 'all'
    ): array {
        $allAssets = Schema::hasTable('media_assets')
            ? MediaAsset::query()->latest('id')->get()
            : collect();

        if ($requireExistingFile) {
            $allAssets = $allAssets->filter(
                fn (MediaAsset $a) => is_string($a->disk_path) && $a->disk_path !== '' && Storage::disk('local')->exists($a->disk_path)
            )->values();
        }

        $totalCount = $allAssets->count();
        $usedCount = $allAssets->filter(
            fn (MediaAsset $a) => (is_array($a->usages) && count($a->usages) > 0) || in_array($a->id, $inUseIds, true)
        )->count();
        $unusedCount = $totalCount - $usedCount;
        $totalPublications = $allAssets->sum(fn (MediaAsset $a) => is_array($a->usages) ? count($a->usages) : 0);
        $videoCount = $allAssets->filter(fn (MediaAsset $a) => self::isVideoAsset($a))->count();
        $imageCount = $totalCount - $videoCount;
        $usedBytes = (int) $allAssets->sum(fn (MediaAsset $a) => max(0, (int) ($a->file_size ?: 0)));
        $quotaBytes = self::STORAGE_QUOTA_BYTES;
        $percent = $quotaBytes > 0 ? min(100, round(($usedBytes / $quotaBytes) * 100, 2)) : 0.0;

        $filtered = $allAssets->filter(function (MediaAsset $asset) use ($search, $source, $usageFilter, $inUseIds, $mediaType) {
            if ($mediaType === 'video' && ! self::isVideoAsset($asset)) {
                return false;
            }
            if ($mediaType === 'image' && self::isVideoAsset($asset)) {
                return false;
            }

            if ($source !== '' && $source !== 'all' && $asset->source_type !== $source) {
                return false;
            }

            $usages = is_array($asset->usages) ? $asset->usages : [];
            $isUsed = count($usages) > 0 || in_array($asset->id, $inUseIds, true);
            if ($usageFilter === 'used' && ! $isUsed) {
                return false;
            }
            if ($usageFilter === 'unused' && $isUsed) {
                return false;
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystack = mb_strtolower(implode(' ', [
                    (string) $asset->original_name,
                    (string) $asset->renamed_name,
                    (string) $asset->source_type,
                    json_encode($usages, JSON_UNESCAPED_UNICODE) ?: '',
                ]));
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        })->values();

        return [
            'stats' => [
                'total' => $totalCount,
                'used' => $usedCount,
                'unused' => $unusedCount,
                'publications' => $totalPublications,
                'images' => $imageCount,
                'videos' => $videoCount,
            ],
            'storage' => [
                'used_bytes' => $usedBytes,
                'quota_bytes' => $quotaBytes,
                'used_formatted' => self::formatBytes($usedBytes),
                'quota_formatted' => '5 GB',
                'percent' => $percent,
            ],
            'assets' => $filtered,
        ];
    }

    /**
     * Serve stored gallery media file directly from local storage disk.
     */
    public function preview(MediaAsset $mediaAsset): BinaryFileResponse|HttpResponse
    {
        if (! Storage::disk('local')->exists($mediaAsset->disk_path)) {
            abort(404);
        }

        $ext = strtolower(pathinfo((string) $mediaAsset->disk_path, PATHINFO_EXTENSION));
        $extMimeMap = [
            'mp4' => 'video/mp4',
            'mov' => 'video/quicktime',
            'webm' => 'video/webm',
            'm4v' => 'video/x-m4v',
            'avi' => 'video/x-msvideo',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
        ];

        $mime = trim((string) ($mediaAsset->mime_type ?: ($extMimeMap[$ext] ?? (Storage::disk('local')->mimeType($mediaAsset->disk_path) ?: 'application/octet-stream'))));

        return response()->file(Storage::disk('local')->path($mediaAsset->disk_path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Delete a gallery asset record and its local stored file.
     */
    public function destroy(Request $request, MediaAsset $mediaAsset): RedirectResponse|JsonResponse
    {
        $deletedId = $mediaAsset->id;
        $this->deleteAssetFileAndRecord($mediaAsset);
        LocalDraft::reconcileBulkDraftsForDeletedAssets([$deletedId]);

        if ($request->expectsJson()) {
            $fresh = $this->queryFilteredAssets('', 'all', 'all', [], false);

            return response()->json([
                'ok' => true,
                'deleted_ids' => [$deletedId],
                'deleted_count' => 1,
                'stats' => $fresh['stats'],
                'storage' => $fresh['storage'],
                'message' => 'Media berhasil dihapus dari galeri.',
            ]);
        }

        return redirect()->route('gallery.index')->with('status', 'Media berhasil dihapus dari galeri.');
    }

    /**
     * Delete multiple selected gallery asset records and their local stored files in one request.
     */
    public function bulkDestroy(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $assets = MediaAsset::query()->whereIn('id', $ids)->get();
        $deletedIds = [];

        foreach ($assets as $asset) {
            $deletedIds[] = $asset->id;
            $this->deleteAssetFileAndRecord($asset);
        }
        if ($deletedIds !== []) {
            LocalDraft::reconcileBulkDraftsForDeletedAssets($deletedIds);
        }

        $deletedCount = count($deletedIds);
        $message = $deletedCount > 0
            ? "{$deletedCount} media berhasil dihapus dari galeri."
            : 'Tidak ada media yang dihapus.';

        if ($request->expectsJson()) {
            $fresh = $this->queryFilteredAssets('', 'all', 'all', [], false);

            return response()->json([
                'ok' => true,
                'deleted_ids' => $deletedIds,
                'deleted_count' => $deletedCount,
                'stats' => $fresh['stats'],
                'storage' => $fresh['storage'],
                'message' => $message,
            ]);
        }

        return redirect()->route('gallery.index')->with('status', $message);
    }

    private function deleteAssetFileAndRecord(MediaAsset $mediaAsset): void
    {
        if (is_string($mediaAsset->disk_path) && $mediaAsset->disk_path !== '' && Storage::disk('local')->exists($mediaAsset->disk_path)) {
            Storage::disk('local')->delete($mediaAsset->disk_path);
        }
        $mediaAsset->delete();
    }
}
