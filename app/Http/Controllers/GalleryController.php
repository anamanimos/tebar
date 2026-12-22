<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use App\Models\User;
use App\Models\Workspace;
use App\Services\MediaRetentionService;
use App\Services\TebarAccountService;
use App\Services\TelegramStorageService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class GalleryController extends Controller
{
    public function __construct(
        private readonly TebarAccountService $accountService,
        private readonly TelegramStorageService $telegramStorage,
        private readonly MediaRetentionService $retentionService,
    ) {}

    /**
     * Render /gallery scoped to the active selected workspace (or all accessible workspaces on ?scope=all).
     */
    public function index(Request $request): View
    {
        $this->retentionService->pruneExpiredThrottled();
        $user = $request->user();
        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');
        $payload = $this->accountService->listAccounts(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
            false
        );

        $resolver = app(WorkspaceContextResolver::class);
        $activeWorkspaceId = $resolver->activeWorkspaceId($request, $user);
        $scope = trim((string) $request->query('scope', $activeWorkspaceId !== '' ? 'workspace' : 'all'));
        if (! in_array($scope, ['workspace', 'all'], true) || $activeWorkspaceId === '') {
            $scope = $activeWorkspaceId !== '' ? 'workspace' : 'all';
        }

        $accessibleWorkspaces = [];
        $activeWorkspaceName = 'Workspace Utama';
        if ($user && Schema::hasTable('workspaces')) {
            $wsModels = $user->accessibleWorkspacesQuery()->orderBy('name')->get();
            foreach ($wsModels as $ws) {
                $accessibleWorkspaces[] = [
                    'id' => (string) $ws->id,
                    'name' => (string) $ws->name,
                    'is_owner' => (int) ($ws->owner_id ?? 0) === (int) $user->id,
                ];
                if ((string) $ws->id === $activeWorkspaceId) {
                    $activeWorkspaceName = (string) $ws->name;
                }
            }
        }
        if ($activeWorkspaceId !== '' && $activeWorkspaceName === 'Workspace Utama') {
            $activeWorkspaceName = $activeWorkspaceId;
        }

        $search = trim((string) $request->query('q', ''));
        $source = trim((string) $request->query('source', 'all'));
        $usageFilter = trim((string) $request->query('usage', 'all'));

        $allAssets = Schema::hasTable('media_assets')
            ? $this->resolveAccessibleAssetsQuery($request, $scope, $activeWorkspaceId)->get()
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

        $ownerUid = $activeWorkspaceId !== ''
            ? $resolver->effectiveSettingsUserId($activeWorkspaceId, $user)
            : ($user ? (int) $user->id : null);
        $autoDeletePolicy = $this->retentionService->resolveDefaultPolicy($ownerUid, $activeWorkspaceId !== '' ? $activeWorkspaceId : null);

        return view('gallery', [
            'payload' => $payload,
            'activeNav' => 'gallery',
            'assets' => $filtered,
            'activeWorkspaceId' => $activeWorkspaceId,
            'activeWorkspaceName' => $activeWorkspaceName,
            'accessibleWorkspaces' => $accessibleWorkspaces,
            'galleryScope' => $scope,
            'autoDeletePolicy' => $autoDeletePolicy,
            'autoDeletePolicyLabel' => MediaRetentionService::labelForPolicy($autoDeletePolicy),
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
     * Upload 1 or multiple images directly to the selected workspace's gallery using the owner's Telegram storage.
     */
    public function upload(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'workspace_id' => ['nullable', 'string', 'max:120'],
            'images' => ['required', 'array', 'min:1', 'max:50'],
            'images.*' => ['required', 'image', 'max:15360'],
        ]);

        $user = $request->user();
        $resolver = app(WorkspaceContextResolver::class);
        $requestedWs = trim((string) ($validated['workspace_id'] ?? ''));
        $targetWsId = $requestedWs !== '' ? $requestedWs : $resolver->activeWorkspaceId($request, $user);

        if ($targetWsId !== '' && $user && Schema::hasTable('workspaces') && ! $user->canAccessWorkspaceId($targetWsId)) {
            return response()->json([
                'ok' => false,
                'message' => 'Anda tidak memiliki akses ke workspace tujuan ini.',
            ], 403);
        }

        if ($targetWsId !== '' && $request->hasSession()) {
            $request->session()->put('tebar_profile_id', $targetWsId);
        }

        $ownerUid = $targetWsId !== ''
            ? $resolver->effectiveSettingsUserId($targetWsId, $user)
            : ($user ? (int) $user->id : null);

        $wsName = $targetWsId !== ''
            ? (string) (Workspace::query()->find($targetWsId)?->name ?? $targetWsId)
            : 'Galeri Pribadi';

        $files = $request->file('images', []);
        $sourceType = count($files) > 1 ? 'manual_bulk' : 'manual_single';
        $uploaded = [];

        try {
            foreach ($files as $idx => $imgFile) {
                if (! $imgFile instanceof UploadedFile) {
                    continue;
                }
                if (! $imgFile->isValid()) {
                    throw new RuntimeException($imgFile->getErrorMessage() ?: 'File upload gagal diproses.');
                }

                $path = $imgFile->getRealPath() ?: $imgFile->getPathname();
                $bytes = is_string($path) && $path !== '' ? @file_get_contents($path) : false;
                if ($bytes === false || $bytes === '') {
                    throw new RuntimeException('Gagal membaca konten file gambar yang diunggah.');
                }

                $ext = strtolower((string) ($imgFile->getClientOriginalExtension() ?: 'png'));
                if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                    $ext = 'png';
                }

                $storedFile = 'gal_'.str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT).'_'.Str::lower(Str::random(8)).'.'.$ext;
                $diskPath = 'gallery_uploads/'.$storedFile;
                $origName = $imgFile->getClientOriginalName() ?: $storedFile;

                $storeMeta = $sourceType === 'manual_bulk'
                    ? $this->telegramStorage->putLocalBytes($diskPath, $bytes)
                    : $this->telegramStorage->putBytes(
                        $diskPath,
                        $bytes,
                        $origName,
                        "TEBAR Galeri ({$wsName})",
                        $ownerUid
                    );

                $assetRow = MediaAsset::recordAsset(array_merge([
                    'user_id' => $user ? (int) $user->id : null,
                    'workspace_id' => $targetWsId !== '' ? $targetWsId : null,
                    'stored_file' => $storedFile,
                    'disk_path' => $diskPath,
                    'original_name' => $origName,
                    'renamed_name' => $origName,
                    'source_type' => $sourceType,
                ], $storeMeta), $bytes);

                if ($assetRow) {
                    $uploaded[] = [
                        'id' => $assetRow->id,
                        'name' => $origName,
                        'workspace_id' => $assetRow->workspace_id,
                        'preview_url' => route('gallery.preview', $assetRow),
                        'storage_driver' => $assetRow->storage_driver,
                    ];
                }
            }
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $count = count($uploaded);

        return response()->json([
            'ok' => true,
            'uploaded_count' => $count,
            'workspace_id' => $targetWsId !== '' ? $targetWsId : null,
            'workspace_name' => $wsName,
            'items' => $uploaded,
            'message' => "{$count} gambar berhasil diunggah ke galeri {$wsName}.",
        ], 201);
    }

    /**
     * Serve stored gallery image file from local disk or Telegram Bot API.
     */
    public function preview(Request $request, MediaAsset $mediaAsset): HttpResponse
    {
        if (! $this->canAccessAsset($request->user(), $mediaAsset)) {
            abort(403);
        }

        $ownerUid = $mediaAsset->workspace_id
            ? app(WorkspaceContextResolver::class)->effectiveSettingsUserId((string) $mediaAsset->workspace_id)
            : ($mediaAsset->user_id ? (int) $mediaAsset->user_id : null);

        $bytes = $this->telegramStorage->getBytes($mediaAsset->disk_path, $mediaAsset->telegram_file_id, $ownerUid);
        if ($bytes === null) {
            abort(404);
        }

        return response($bytes, 200, [
            'Content-Type' => $mediaAsset->mime_type ?: 'image/png',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Delete a gallery asset record, its local stored file, and best-effort its Telegram message.
     */
    public function destroy(Request $request, MediaAsset $mediaAsset): RedirectResponse|JsonResponse
    {
        if (! $this->canAccessAsset($request->user(), $mediaAsset)) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Anda tidak memiliki izin menghapus gambar ini.'], 403);
            }
            abort(403);
        }

        $this->telegramStorage->deleteAsset($mediaAsset);
        $mediaAsset->delete();

        $message = 'Gambar berhasil dihapus dari galeri.';
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
            ]);
        }

        return redirect()->route('gallery.index')->with('status', $message);
    }

    /**
     * Return JSON list of gallery images accessible in the current active workspace (for Step 5 picker).
     */
    public function items(Request $request): JsonResponse
    {
        $this->retentionService->pruneExpiredThrottled();
        $user = $request->user();
        $resolver = app(WorkspaceContextResolver::class);
        $activeWorkspaceId = $resolver->activeWorkspaceId($request, $user);
        $scope = trim((string) $request->query('scope', $activeWorkspaceId !== '' ? 'workspace' : 'all'));
        if (! in_array($scope, ['workspace', 'all'], true) || $activeWorkspaceId === '') {
            $scope = $activeWorkspaceId !== '' ? 'workspace' : 'all';
        }

        $workspaceName = 'Semua Workspace';
        if ($scope === 'workspace' && $activeWorkspaceId !== '' && Schema::hasTable('workspaces')) {
            $wsModel = Workspace::query()->find($activeWorkspaceId);
            $workspaceName = $wsModel ? (string) $wsModel->name : $activeWorkspaceId;
        }

        $search = trim((string) $request->query('q', ''));
        $usageFilter = trim((string) $request->query('usage', 'all'));
        $limit = max(1, min(500, (int) $request->query('limit', 300)));

        $assets = Schema::hasTable('media_assets')
            ? $this->resolveAccessibleAssetsQuery($request, $scope, $activeWorkspaceId)->limit($limit)->get()
            : collect();

        $items = [];
        foreach ($assets as $asset) {
            $usages = is_array($asset->usages) ? $asset->usages : [];
            $usagesCount = count($usages);
            if ($usageFilter === 'unused' && $usagesCount > 0) {
                continue;
            }
            if ($usageFilter === 'used' && $usagesCount === 0) {
                continue;
            }

            $displayName = (string) ($asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file));
            if ($search !== '') {
                $hay = mb_strtolower($displayName.' '.($asset->original_name ?? '').' '.($asset->source_type ?? ''));
                if (! str_contains($hay, mb_strtolower($search))) {
                    continue;
                }
            }

            $items[] = [
                'id' => (int) $asset->id,
                'name' => $displayName,
                'original_name' => (string) ($asset->original_name ?: $asset->stored_file),
                'source_type' => (string) ($asset->source_type ?? 'upload'),
                'usages_count' => $usagesCount,
                'retention_policy' => (string) ($asset->retention_policy ?? 'never'),
                'delete_after_label' => $asset->delete_after_at ? $asset->delete_after_at->diffForHumans() : null,
                'preview_url' => route('gallery.preview', $asset),
                'created_label' => $asset->created_at ? $asset->created_at->diffForHumans() : '',
            ];
        }

        return response()->json([
            'ok' => true,
            'workspace_id' => $activeWorkspaceId,
            'workspace_name' => $workspaceName,
            'scope' => $scope,
            'total' => count($items),
            'items' => $items,
        ]);
    }

    private function resolveAccessibleAssetsQuery(Request $request, string $scope, string $activeWorkspaceId): \Illuminate\Database\Eloquent\Builder
    {
        $user = $request->user();
        $query = MediaAsset::query()->latest('id');

        if ($scope === 'workspace' && $activeWorkspaceId !== '' && Schema::hasColumn('media_assets', 'workspace_id')) {
            if ($user && ! $user->isAdmin() && ! $user->canAccessWorkspaceId($activeWorkspaceId)) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where('workspace_id', $activeWorkspaceId);
        }

        if ($user && ! $user->isAdmin() && Schema::hasColumn('media_assets', 'user_id')) {
            $accessibleWsIds = Schema::hasTable('workspaces')
                ? $user->accessibleWorkspacesQuery()->pluck('workspaces.id')->map(fn ($id) => (string) $id)->all()
                : [];

            $query->where(function ($q) use ($user, $accessibleWsIds) {
                $q->where('user_id', $user->id);
                if ($accessibleWsIds !== []) {
                    $q->orWhereIn('workspace_id', $accessibleWsIds);
                }
            });
        }

        return $query;
    }

    private function canAccessAsset(?User $user, MediaAsset $asset): bool
    {
        if (! $user || $user->isAdmin()) {
            return true;
        }

        if ($asset->user_id !== null && (int) $asset->user_id === (int) $user->id) {
            return true;
        }

        if ($asset->workspace_id !== null && $asset->workspace_id !== '' && $user->canAccessWorkspaceId((string) $asset->workspace_id)) {
            return true;
        }

        return false;
    }
}
