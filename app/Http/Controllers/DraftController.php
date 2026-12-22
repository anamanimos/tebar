<?php

namespace App\Http\Controllers;

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Services\TebarApiClient;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DraftController extends Controller
{
    public function __construct(
        private readonly TebarApiClient $apiClient,
    ) {}

    /**
     * List local drafts stored in the application's SQLite database (optionally filtered by kind).
     */
    public function index(Request $request): JsonResponse
    {
        if (! LocalDraft::tableReady()) {
            return response()->json(['ok' => true, 'drafts' => []]);
        }

        $kind = trim((string) $request->query('kind', ''));
        $profileId = $this->resolveActiveProfileId($request);

        $query = LocalDraft::query()
            ->accessibleBy($request->user(), $profileId)
            ->orderByDesc('updated_at');

        if (in_array($kind, ['single', 'bulk'], true)) {
            $query->where('kind', $kind);
        }

        $drafts = $query->get()
            ->map(fn (LocalDraft $d) => $d->toSummaryArray(false))
            ->all();

        return response()->json([
            'ok' => true,
            'drafts' => $drafts,
        ]);
    }

    /**
     * Save or update a local draft in the application's database (never sent to Tebar API).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'draft_id' => ['nullable', 'integer', 'exists:local_drafts,id'],
            'kind' => ['required', 'in:single,bulk'],
            'title' => ['nullable', 'string', 'max:200'],
            'items_count' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'payload' => ['required', 'array'],
        ]);

        $profileId = $this->resolveActiveProfileId($request);
        $kind = $validated['kind'];
        $payload = $validated['payload'];
        $itemsCount = (int) ($validated['items_count'] ?? ($kind === 'bulk' ? count((array) ($payload['batch_items'] ?? [])) : 1));
        $itemsCount = max(1, $itemsCount);

        $title = trim((string) ($validated['title'] ?? ''));
        if ($title === '') {
            $title = $this->inferTitle($kind, $payload, $itemsCount);
        } else {
            $title = Str::limit($title, 190);
        }

        $uid = $request->user() ? (int) $request->user()->id : null;

        if (! empty($validated['draft_id'])) {
            $draft = LocalDraft::query()->findOrFail((int) $validated['draft_id']);
            if (! $draft->canBeAccessedBy($request->user(), $profileId !== '' ? $profileId : null)) {
                return response()->json(['ok' => false, 'message' => 'Draft ini milik workspace lain atau Anda tidak memiliki izin mengubahnya.'], 403);
            }
            $draft->update([
                'kind' => $kind,
                'profile_id' => $profileId !== '' ? $profileId : $draft->profile_id,
                'title' => $title,
                'items_count' => $itemsCount,
                'payload' => $payload,
            ]);
            $status = 200;
        } else {
            $draft = LocalDraft::query()->create([
                'user_id' => $uid,
                'kind' => $kind,
                'profile_id' => $profileId !== '' ? $profileId : null,
                'title' => $title,
                'items_count' => $itemsCount,
                'payload' => $payload,
            ]);
            $status = 201;
        }

        $effectiveWs = (string) ($draft->profile_id ?? '');
        if ($effectiveWs !== '') {
            $this->syncDraftMediaWorkspace($effectiveWs, $payload);
        }

        return response()->json([
            'ok' => true,
            'draft' => $draft->toSummaryArray(true),
        ], $status);
    }

    /**
     * Ensure any un-scoped MediaAsset referenced by a workspace draft is bound to that workspace.
     *
     * @param  array<string, mixed>  $payload
     */
    private function syncDraftMediaWorkspace(string $workspaceId, array $payload): void
    {
        if (! Schema::hasTable('media_assets') || ! Schema::hasColumn('media_assets', 'workspace_id')) {
            return;
        }

        $assetIds = [];
        $mediaRowIds = [];

        foreach (['asset_id', 'manual_asset_id'] as $key) {
            if (! empty($payload[$key]) && is_string($payload[$key])) {
                $assetIds[] = trim($payload[$key]);
            }
        }
        if (! empty($payload['uploaded_asset_info']['asset_id'])) {
            $assetIds[] = trim((string) $payload['uploaded_asset_info']['asset_id']);
        }
        foreach ((array) ($payload['batch_items'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            if (! empty($item['asset_id'])) {
                $assetIds[] = trim((string) $item['asset_id']);
            }
            if (! empty($item['media_asset_id'])) {
                $mediaRowIds[] = (int) $item['media_asset_id'];
            }
        }

        $assetIds = array_values(array_unique(array_filter($assetIds)));
        $mediaRowIds = array_values(array_unique(array_filter($mediaRowIds)));

        if ($assetIds === [] && $mediaRowIds === []) {
            return;
        }

        MediaAsset::query()
            ->where(function ($q) {
                $q->whereNull('workspace_id')->orWhere('workspace_id', '');
            })
            ->where(function ($q) use ($assetIds, $mediaRowIds) {
                if ($assetIds !== []) {
                    $q->whereIn('asset_id', $assetIds);
                }
                if ($mediaRowIds !== []) {
                    $assetIds !== [] ? $q->orWhereIn('id', $mediaRowIds) : $q->whereIn('id', $mediaRowIds);
                }
            })
            ->update(['workspace_id' => $workspaceId]);
    }

    /**
     * Load one saved local draft including full payload.
     */
    public function show(Request $request, LocalDraft $draft): JsonResponse
    {
        $profileId = $this->resolveActiveProfileId($request);
        if (! $draft->canBeAccessedBy($request->user(), $profileId !== '' ? $profileId : null)) {
            return response()->json(['ok' => false, 'message' => 'Draft ini milik workspace lain atau akses ditolak.'], 403);
        }

        return response()->json([
            'ok' => true,
            'draft' => $draft->toSummaryArray(true),
        ]);
    }

    /**
     * Delete a local draft from the application's database.
     */
    public function destroy(Request $request, LocalDraft $draft): JsonResponse
    {
        $profileId = $this->resolveActiveProfileId($request);
        if (! $draft->canBeAccessedBy($request->user(), $profileId !== '' ? $profileId : null)) {
            return response()->json(['ok' => false, 'message' => 'Draft ini milik workspace lain atau akses ditolak.'], 403);
        }

        $draft->delete();

        return response()->json(['ok' => true]);
    }

    private function resolveActiveProfileId(Request $request): string
    {
        $resolved = app(WorkspaceContextResolver::class)->activeWorkspaceId($request, $request->user());
        if ($resolved !== '') {
            return $resolved;
        }

        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');

        $creds = $this->apiClient->resolveEffectiveCredentials(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
            false
        );

        return (string) ($creds['profile_id'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function inferTitle(string $kind, array $payload, int $itemsCount): string
    {
        if ($kind === 'bulk') {
            $firstKw = '';
            $items = is_array($payload['batch_items'] ?? null) ? $payload['batch_items'] : [];
            if (isset($items[0]['variables']) && is_array($items[0]['variables'])) {
                $firstKw = trim((string) ($items[0]['variables']['keyword'] ?? $items[0]['variables']['kata_kunci'] ?? ''));
            }
            if ($firstKw === '' && is_array($payload['data_grid_rows'][0] ?? null)) {
                $firstKw = trim((string) ($payload['data_grid_rows'][0][0] ?? ''));
            }

            return Str::limit(
                $firstKw !== '' ? "Bulk {$itemsCount} konten — {$firstKw}" : "Draft Bulk {$itemsCount} konten",
                190
            );
        }

        $content = trim((string) ($payload['master_content'] ?? ''));
        if ($content === '' && is_array($payload['target_configs'] ?? null)) {
            foreach ($payload['target_configs'] as $cfg) {
                if (is_array($cfg) && ! empty($cfg['customContent'])) {
                    $content = trim((string) $cfg['customContent']);
                    break;
                }
            }
        }

        return $content !== '' ? Str::limit($content, 80) : 'Draft Post Satuan';
    }
}
