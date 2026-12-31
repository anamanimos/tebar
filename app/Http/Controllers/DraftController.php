<?php

namespace App\Http\Controllers;

use App\Models\LocalDraft;
use App\Services\TebarApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
            ->forWorkspace($profileId)
            ->orderByDesc('updated_at');

        if (in_array($kind, ['single', 'bulk'], true)) {
            $query->where('kind', $kind);
        }

        $drafts = $query->get()
            ->map(function (LocalDraft $d) {
                $d->reconcileDeletedGalleryMedia(null, true);

                return $d->toSummaryArray(false);
            })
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

        if (! empty($validated['draft_id'])) {
            $draft = LocalDraft::query()->findOrFail((int) $validated['draft_id']);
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
                'kind' => $kind,
                'profile_id' => $profileId !== '' ? $profileId : null,
                'title' => $title,
                'items_count' => $itemsCount,
                'payload' => $payload,
            ]);
            $status = 201;
        }

        return response()->json([
            'ok' => true,
            'draft' => $draft->toSummaryArray(true),
        ], $status);
    }

    /**
     * Load one saved local draft including full payload.
     */
    public function show(LocalDraft $draft): JsonResponse
    {
        $draft->reconcileDeletedGalleryMedia(null, true);

        return response()->json([
            'ok' => true,
            'draft' => $draft->toSummaryArray(true),
        ]);
    }

    /**
     * Delete a local draft from the application's database.
     */
    public function destroy(LocalDraft $draft): JsonResponse
    {
        $draft->delete();

        return response()->json(['ok' => true]);
    }

    private function resolveActiveProfileId(Request $request): string
    {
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
