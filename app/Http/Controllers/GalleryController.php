<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use App\Services\TebarAccountService;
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

        $allAssets = Schema::hasTable('media_assets')
            ? MediaAsset::query()->latest('id')->get()
            : collect();

        $totalCount = $allAssets->count();
        $usedCount = $allAssets->filter(fn (MediaAsset $a) => is_array($a->usages) && count($a->usages) > 0)->count();
        $unusedCount = $totalCount - $usedCount;
        $totalPublications = $allAssets->sum(fn (MediaAsset $a) => is_array($a->usages) ? count($a->usages) : 0);

        $filtered = $allAssets->filter(function (MediaAsset $asset) use ($search, $source, $usageFilter) {
            if ($source !== '' && $source !== 'all' && $asset->source_type !== $source) {
                return false;
            }

            $usages = is_array($asset->usages) ? $asset->usages : [];
            if ($usageFilter === 'used' && count($usages) === 0) {
                return false;
            }
            if ($usageFilter === 'unused' && count($usages) > 0) {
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

        return view('gallery', [
            'payload' => $payload,
            'activeNav' => 'gallery',
            'assets' => $filtered,
            'filters' => [
                'q' => $search,
                'source' => $source,
                'usage' => $usageFilter,
            ],
            'stats' => [
                'total' => $totalCount,
                'used' => $usedCount,
                'unused' => $unusedCount,
                'publications' => $totalPublications,
            ],
        ]);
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
