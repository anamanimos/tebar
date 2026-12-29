<?php

namespace App\Http\Controllers;

use App\Http\Controllers\GalleryController;
use App\Models\Idea;
use App\Models\IdeaColumn;
use App\Models\MediaAsset;
use App\Services\TebarAccountService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class IdeaController extends Controller
{
    public function __construct(
        private readonly TebarAccountService $accountService,
        private readonly WorkspaceContextResolver $workspaceResolver,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $workspaceId = $this->activeWorkspaceId($request);

        $columns = IdeaColumn::ensureDefaults($user, $workspaceId);
        $columnIds = $columns->pluck('id')->all();

        $ideas = Idea::tableReady() && $columnIds !== []
            ? Idea::query()
                ->whereIn('column_id', $columnIds)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
            : collect();

        $allMediaIds = $ideas
            ->flatMap(fn (Idea $i) => is_array($i->media_asset_ids) ? $i->media_asset_ids : [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $mediaMap = $allMediaIds !== [] && Schema::hasTable('media_assets')
            ? MediaAsset::query()->whereIn('id', $allMediaIds)->get()->keyBy('id')
            : collect();

        $board = $columns->map(function (IdeaColumn $col) use ($ideas, $mediaMap) {
            $colIdeas = $ideas->where('column_id', $col->id)->values()->map(function (Idea $idea) use ($mediaMap) {
                return $this->serializeIdea($idea, $mediaMap);
            })->all();

            return [
                'id' => (int) $col->id,
                'name' => (string) $col->name,
                'sort_order' => (int) $col->sort_order,
                'is_ready_column' => (bool) $col->is_ready_column,
                'ideas' => $colIdeas,
            ];
        })->values()->all();

        return view('ideas.index', [
            'activeNav' => 'ideas',
            'payload' => $this->accountsPayload($request),
            'board' => $board,
        ]);
    }

    public function storeColumn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        $user = $request->user();
        $workspaceId = $this->activeWorkspaceId($request);

        IdeaColumn::ensureDefaults($user, $workspaceId);

        $maxOrder = (int) IdeaColumn::query()
            ->accessibleBy($user, $workspaceId)
            ->max('sort_order');

        $col = IdeaColumn::query()->create([
            'workspace_id' => $workspaceId,
            'user_id' => $user?->id,
            'name' => trim((string) $validated['name']),
            'sort_order' => $maxOrder + 1,
            'is_ready_column' => false,
        ]);

        return response()->json([
            'ok' => true,
            'column' => [
                'id' => (int) $col->id,
                'name' => (string) $col->name,
                'sort_order' => (int) $col->sort_order,
                'is_ready_column' => (bool) $col->is_ready_column,
                'ideas' => [],
            ],
            'message' => "Kolom \"{$col->name}\" ditambahkan.",
        ], 201);
    }

    public function updateColumn(Request $request, IdeaColumn $column): JsonResponse
    {
        if (! $this->canAccessColumn($request, $column)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        $column->update(['name' => trim((string) $validated['name'])]);

        return response()->json([
            'ok' => true,
            'column' => [
                'id' => (int) $column->id,
                'name' => (string) $column->name,
            ],
            'message' => "Nama kolom diperbarui menjadi \"{$column->name}\".",
        ]);
    }

    public function destroyColumn(Request $request, IdeaColumn $column): JsonResponse
    {
        if (! $this->canAccessColumn($request, $column)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $user = $request->user();
        $workspaceId = $column->workspace_id;
        $totalCols = IdeaColumn::query()->accessibleBy($user, $workspaceId)->count();
        if ($totalCols <= 1) {
            return response()->json([
                'ok' => false,
                'message' => 'Minimal harus ada 1 kolom ide.',
            ], 422);
        }

        $fallbackCol = IdeaColumn::query()
            ->accessibleBy($user, $workspaceId)
            ->where('id', '!=', $column->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();

        if ($fallbackCol) {
            $maxOrder = (int) Idea::query()->where('column_id', $fallbackCol->id)->max('sort_order');
            $moving = Idea::query()->where('column_id', $column->id)->orderBy('sort_order')->orderBy('id')->get();
            foreach ($moving as $idx => $idea) {
                $idea->update([
                    'column_id' => $fallbackCol->id,
                    'sort_order' => $maxOrder + $idx + 1,
                ]);
            }
        }

        $columnName = $column->name;
        $column->delete();

        return response()->json([
            'ok' => true,
            'message' => "Kolom \"{$columnName}\" dihapus.",
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'column_id' => ['nullable', 'integer', 'min:1'],
            'content' => ['required', 'string', 'max:5000'],
            'media_asset_ids' => ['nullable', 'array'],
            'media_asset_ids.*' => ['integer', 'min:1'],
        ]);

        $user = $request->user();
        $workspaceId = $this->activeWorkspaceId($request);
        $columns = IdeaColumn::ensureDefaults($user, $workspaceId);

        $col = ! empty($validated['column_id'])
            ? IdeaColumn::query()->accessibleBy($user, $workspaceId)->whereKey((int) $validated['column_id'])->first()
            : $columns->first();

        if (! $col) {
            return response()->json(['ok' => false, 'message' => 'Kolom ide tidak ditemukan.'], 404);
        }

        $mediaIds = $this->sanitizeMediaIds($validated['media_asset_ids'] ?? []);
        $maxOrder = (int) Idea::query()->where('column_id', $col->id)->max('sort_order');

        $idea = Idea::query()->create([
            'workspace_id' => $col->workspace_id,
            'user_id' => $user?->id,
            'column_id' => $col->id,
            'content' => trim((string) $validated['content']),
            'media_asset_ids' => $mediaIds !== [] ? $mediaIds : null,
            'sort_order' => $maxOrder + 1,
        ]);

        $mediaMap = $mediaIds !== [] && Schema::hasTable('media_assets')
            ? MediaAsset::query()->whereIn('id', $mediaIds)->get()->keyBy('id')
            : collect();

        return response()->json([
            'ok' => true,
            'idea' => $this->serializeIdea($idea, $mediaMap),
            'message' => 'Ide berhasil dicatat.',
        ], 201);
    }

    public function update(Request $request, Idea $idea): JsonResponse
    {
        if (! $this->canAccessIdea($request, $idea)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $validated = $request->validate([
            'content' => ['required', 'string', 'max:5000'],
            'column_id' => ['nullable', 'integer', 'min:1'],
            'media_asset_ids' => ['nullable', 'array'],
            'media_asset_ids.*' => ['integer', 'min:1'],
        ]);

        $targetColId = $idea->column_id;
        if (! empty($validated['column_id']) && (int) $validated['column_id'] !== (int) $idea->column_id) {
            $col = IdeaColumn::query()
                ->accessibleBy($request->user(), $idea->workspace_id)
                ->whereKey((int) $validated['column_id'])
                ->first();
            if (! $col) {
                return response()->json(['ok' => false, 'message' => 'Kolom tujuan tidak ditemukan.'], 404);
            }
            $targetColId = $col->id;
        }

        $mediaIds = array_key_exists('media_asset_ids', $validated)
            ? $this->sanitizeMediaIds($validated['media_asset_ids'] ?? [])
            : (is_array($idea->media_asset_ids) ? $idea->media_asset_ids : []);

        $idea->update([
            'column_id' => $targetColId,
            'content' => trim((string) $validated['content']),
            'media_asset_ids' => $mediaIds !== [] ? $mediaIds : null,
        ]);

        $mediaMap = $mediaIds !== [] && Schema::hasTable('media_assets')
            ? MediaAsset::query()->whereIn('id', $mediaIds)->get()->keyBy('id')
            : collect();

        return response()->json([
            'ok' => true,
            'idea' => $this->serializeIdea($idea->fresh(), $mediaMap),
            'message' => 'Ide berhasil disimpan.',
        ]);
    }

    public function move(Request $request, Idea $idea): JsonResponse
    {
        if (! $this->canAccessIdea($request, $idea)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $validated = $request->validate([
            'direction' => ['nullable', 'string', 'in:up,down'],
            'target_column_id' => ['nullable', 'integer', 'min:1'],
            'target_index' => ['nullable', 'integer', 'min:0'],
        ]);

        if (! empty($validated['direction'])) {
            $siblings = Idea::query()
                ->where('column_id', $idea->column_id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->values();

            $idx = $siblings->search(fn (Idea $item) => (int) $item->id === (int) $idea->id);
            if ($idx !== false) {
                $swapIdx = $validated['direction'] === 'up' ? $idx - 1 : $idx + 1;
                if ($swapIdx >= 0 && $swapIdx < $siblings->count()) {
                    $moved = $siblings->splice($idx, 1)->first();
                    $siblings->splice($swapIdx, 0, [$moved]);
                    foreach ($siblings as $pos => $row) {
                        $row->update(['sort_order' => $pos + 1]);
                    }
                }
            }

            return response()->json(['ok' => true, 'message' => 'Urutan ide diperbarui.']);
        }

        if (! empty($validated['target_column_id'])) {
            $destCol = IdeaColumn::query()
                ->accessibleBy($request->user(), $idea->workspace_id)
                ->whereKey((int) $validated['target_column_id'])
                ->first();

            if (! $destCol) {
                return response()->json(['ok' => false, 'message' => 'Kolom tujuan tidak ditemukan.'], 404);
            }

            $oldColId = (int) $idea->column_id;
            $destItems = Idea::query()
                ->where('column_id', $destCol->id)
                ->where('id', '!=', $idea->id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->values();

            $insertAt = array_key_exists('target_index', $validated)
                ? max(0, min($destItems->count(), (int) $validated['target_index']))
                : $destItems->count();

            $idea->column_id = $destCol->id;
            $destItems->splice($insertAt, 0, [$idea]);

            foreach ($destItems as $pos => $row) {
                $row->update([
                    'column_id' => $destCol->id,
                    'sort_order' => $pos + 1,
                ]);
            }

            if ($oldColId !== (int) $destCol->id) {
                $remainingOld = Idea::query()
                    ->where('column_id', $oldColId)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();
                foreach ($remainingOld as $pos => $row) {
                    $row->update(['sort_order' => $pos + 1]);
                }
            }

            return response()->json(['ok' => true, 'message' => "Ide dipindahkan ke \"{$destCol->name}\"."]);
        }

        return response()->json(['ok' => false, 'message' => 'Aksi pindah tidak valid.'], 422);
    }

    public function destroy(Request $request, Idea $idea): JsonResponse
    {
        if (! $this->canAccessIdea($request, $idea)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $idea->delete();

        return response()->json([
            'ok' => true,
            'message' => 'Ide berhasil dihapus.',
        ]);
    }

    /**
     * @param  array<int, mixed>  $raw
     * @return array<int, int>
     */
    private function sanitizeMediaIds(array $raw): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', $raw),
            fn (int $id) => $id > 0
        )));
    }

    /**
     * @param  Collection<int, MediaAsset>  $mediaMap
     * @return array<string, mixed>
     */
    private function serializeIdea(Idea $idea, Collection $mediaMap): array
    {
        $mediaItems = [];
        foreach ((array) ($idea->media_asset_ids ?? []) as $mid) {
            /** @var MediaAsset|null $asset */
            $asset = $mediaMap->get((int) $mid);
            if (! $asset) {
                continue;
            }
            $mediaItems[] = [
                'media_asset_id' => (int) $asset->id,
                'name' => (string) ($asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file)),
                'kind' => GalleryController::isVideoAsset($asset) ? 'video' : 'image',
                'preview_url' => route('gallery.preview', $asset),
            ];
        }

        return [
            'id' => (int) $idea->id,
            'column_id' => (int) $idea->column_id,
            'content' => (string) $idea->content,
            'sort_order' => (int) $idea->sort_order,
            'media_asset_ids' => array_map(fn ($m) => $m['media_asset_id'], $mediaItems),
            'media' => $mediaItems,
            'create_post_url' => route('posts.create', ['idea' => $idea->id]),
            'updated_wib' => $idea->updated_at?->setTimezone('Asia/Jakarta')->format('d M H:i').' WIB',
        ];
    }

    private function canAccessColumn(Request $request, IdeaColumn $column): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        $ws = trim((string) ($column->workspace_id ?? ''));
        if ($ws !== '' && $user->canAccessWorkspaceId($ws)) {
            return true;
        }

        return $column->user_id !== null && (int) $column->user_id === (int) $user->id;
    }

    private function canAccessIdea(Request $request, Idea $idea): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        $ws = trim((string) ($idea->workspace_id ?? ''));
        if ($ws !== '' && $user->canAccessWorkspaceId($ws)) {
            return true;
        }

        return $idea->user_id !== null && (int) $idea->user_id === (int) $user->id;
    }

    /**
     * @return array<string, mixed>
     */
    private function accountsPayload(Request $request): array
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');

        return $this->accountService->listAccounts(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
            false
        );
    }

    private function activeWorkspaceId(Request $request): ?string
    {
        $resolved = $this->workspaceResolver->activeWorkspaceId($request, $request->user());

        return $resolved !== '' ? $resolved : null;
    }
}
