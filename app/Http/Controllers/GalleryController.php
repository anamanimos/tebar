<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use App\Services\TebarAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class GalleryController extends Controller
{
    public function __construct(
        private readonly TebarAccountService $accountService,
    ) {}

    /**
     * Render /gallery showing all uploaded/generated images and where each image was used.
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

        $result = $this->queryFilteredAssets($search, $source, $usageFilter, [], false);

        return view('gallery', [
            'payload' => $payload,
            'activeNav' => 'gallery',
            'assets' => $result['assets'],
            'filters' => [
                'q' => $search,
                'source' => $source,
                'usage' => $usageFilter,
            ],
            'stats' => $result['stats'],
        ]);
    }

    /**
     * JSON API for the Gallery Picker modal (with search, source, and used/unused filter).
     */
    public function apiIndex(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $source = trim((string) $request->query('source', 'all'));
        $usageFilter = trim((string) $request->query('usage', 'all'));

        $rawInUse = (string) $request->query('in_use_ids', '');
        $inUseIds = array_values(array_unique(array_filter(
            array_map('intval', preg_split('/[\s,]+/', $rawInUse) ?: []),
            fn (int $id) => $id > 0
        )));

        $result = $this->queryFilteredAssets($search, $source, $usageFilter, $inUseIds, true);

        $sourceLabels = [
            'ai_generated' => 'AI Generated',
            'manual_bulk' => 'Upload Bulk',
            'manual_single' => 'Upload Satuan',
            'reference' => 'Gambar Acuan',
            'composer_upload' => 'Upload Post',
        ];

        $items = $result['assets']->map(function (MediaAsset $asset) use ($inUseIds, $sourceLabels): array {
            $usages = is_array($asset->usages) ? $asset->usages : [];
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

            return [
                'id' => $asset->id,
                'asset_id' => $asset->asset_id,
                'stored_file' => $asset->stored_file,
                'original_name' => $asset->original_name,
                'renamed_name' => $asset->renamed_name,
                'display_name' => $asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file),
                'source_type' => $asset->source_type,
                'source_label' => $sourceLabels[$asset->source_type] ?? ucfirst((string) $asset->source_type),
                'file_size' => (int) ($asset->file_size ?: 0),
                'width' => $asset->width,
                'height' => $asset->height,
                'usage_count' => $dbUsedCount,
                'in_current_batch' => $inCurrentBatch,
                'is_used' => $isUsed,
                'usage_summary' => $usageSummary,
                'preview_url' => route('gallery.preview', $asset),
                'created_at' => optional($asset->created_at)->format('d M H:i'),
            ];
        })->values();

        return response()->json([
            'ok' => true,
            'stats' => $result['stats'],
            'items' => $items,
        ]);
    }

    /**
     * Filter gallery assets and compute usage statistics consistently for HTML and JSON views.
     *
     * @param  array<int, int>  $inUseIds
     * @return array{stats: array{total: int, used: int, unused: int, publications: int}, assets: \Illuminate\Support\Collection<int, MediaAsset>}
     */
    private function queryFilteredAssets(
        string $search,
        string $source,
        string $usageFilter,
        array $inUseIds,
        bool $requireExistingFile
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

        $filtered = $allAssets->filter(function (MediaAsset $asset) use ($search, $source, $usageFilter, $inUseIds) {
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
            ],
            'assets' => $filtered,
        ];
    }

    /**
     * Serve stored gallery image file directly from local storage disk.
     */
    public function preview(MediaAsset $mediaAsset): HttpResponse
    {
        if (! Storage::disk('local')->exists($mediaAsset->disk_path)) {
            abort(404);
        }

        return response((string) Storage::disk('local')->get($mediaAsset->disk_path), 200, [
            'Content-Type' => $mediaAsset->mime_type ?: 'image/png',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Delete a gallery asset record and its local stored file.
     */
    public function destroy(MediaAsset $mediaAsset): RedirectResponse
    {
        if (Storage::disk('local')->exists($mediaAsset->disk_path)) {
            Storage::disk('local')->delete($mediaAsset->disk_path);
        }
        $mediaAsset->delete();

        return redirect()->route('gallery.index')->with('status', 'Gambar berhasil dihapus dari galeri.');
    }
}
