<?php

namespace App\Http\Controllers;

use App\Models\DmExtensionToken;
use App\Models\IgDmTargetGroup;
use App\Models\User;
use App\Models\Workspace;
use App\Services\IgDmAutomationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Schema;

class IgDmExtensionController extends Controller
{
    public function __construct(
        private readonly IgDmAutomationService $dmService,
    ) {}

    public function preflight(): HttpResponse
    {
        return $this->withCors(response('', 204));
    }

    /**
     * Return user profile, accessible workspaces, and saved DM target groups for Chrome Extension.
     */
    public function context(Request $request): JsonResponse
    {
        $auth = $this->authenticate($request);
        if (! $auth instanceof DmExtensionToken) {
            return $auth;
        }

        /** @var User $user */
        $user = $auth->user;
        $workspaces = $this->accessibleWorkspaces($user);
        $requestedWs = trim((string) $request->query('workspace_id', ''));

        if ($requestedWs !== '' && ! $user->canAccessWorkspaceId($requestedWs)) {
            return $this->jsonCors(['ok' => false, 'message' => 'Tidak memiliki akses ke workspace tersebut.'], 403);
        }

        $activeWs = $requestedWs !== '' ? $requestedWs : null;
        if ($activeWs === null && ! $user->isAdmin() && $workspaces !== []) {
            $defaultWs = collect($workspaces)->firstWhere('is_default', true);
            $activeWs = (string) ($defaultWs['id'] ?? $workspaces[0]['id']);
        }

        $groups = IgDmTargetGroup::tableReady()
            ? IgDmTargetGroup::query()
                ->accessibleBy($user, $activeWs)
                ->withCount([
                    'items as total_count',
                    'items as selected_count' => fn ($q) => $q->where('is_selected', true),
                ])
                ->orderByDesc('id')
                ->get()
                ->map(fn (IgDmTargetGroup $g) => [
                    'id' => $g->id,
                    'workspace_id' => $g->workspace_id,
                    'name' => $g->name,
                    'keyword' => $g->keyword,
                    'total_count' => (int) ($g->total_count ?? 0),
                    'selected_count' => (int) ($g->selected_count ?? 0),
                    'detail_url' => route('dm.targets.show', $g),
                ])
                ->values()
                ->all()
            : [];

        return $this->jsonCors([
            'ok' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ],
            'token_name' => $auth->name,
            'workspaces' => $workspaces,
            'groups' => $groups,
        ]);
    }

    /**
     * Create a new DM Target Group directly from Chrome Extension.
     */
    public function createGroup(Request $request): JsonResponse
    {
        $auth = $this->authenticate($request);
        if (! $auth instanceof DmExtensionToken) {
            return $auth;
        }

        /** @var User $user */
        $user = $auth->user;
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'workspace_id' => ['nullable', 'string', 'max:120'],
            'keyword' => ['nullable', 'string', 'max:180'],
        ]);

        $workspaceId = $this->resolveTargetWorkspaceId($user, $validated['workspace_id'] ?? null);
        if ($workspaceId === false) {
            return $this->jsonCors(['ok' => false, 'message' => 'Tidak memiliki akses ke workspace yang dipilih.'], 403);
        }

        $group = IgDmTargetGroup::query()->create([
            'workspace_id' => $workspaceId,
            'user_id' => $user->id,
            'name' => trim((string) $validated['name']),
            'keyword' => isset($validated['keyword']) && trim((string) $validated['keyword']) !== ''
                ? trim((string) $validated['keyword'])
                : null,
            'search_source' => 'manual',
            'search_connection_id' => null,
        ]);

        return $this->jsonCors([
            'ok' => true,
            'message' => 'Grup target "'.$group->name.'" berhasil dibuat.',
            'group' => [
                'id' => $group->id,
                'workspace_id' => $group->workspace_id,
                'name' => $group->name,
                'keyword' => $group->keyword,
                'total_count' => 0,
                'selected_count' => 0,
                'detail_url' => route('dm.targets.show', $group),
            ],
        ], 201);
    }

    /**
     * Add single or bulk Instagram targets (from active IG DOM or bulk paste text) into a target group.
     */
    public function addTargets(Request $request): JsonResponse
    {
        $auth = $this->authenticate($request);
        if (! $auth instanceof DmExtensionToken) {
            return $auth;
        }

        /** @var User $user */
        $user = $auth->user;
        $validated = $request->validate([
            'group_id' => ['required_without:new_group_name', 'nullable', 'integer', 'min:1'],
            'new_group_name' => ['required_without:group_id', 'nullable', 'string', 'max:180'],
            'workspace_id' => ['nullable', 'string', 'max:120'],
            'keyword' => ['nullable', 'string', 'max:180'],
            'source_label' => ['nullable', 'string', 'max:80'],
            'raw_text' => ['nullable', 'string', 'max:50000'],
            'targets' => ['nullable', 'array', 'max:500'],
            'targets.*.username' => ['required_with:targets', 'string', 'max:160'],
            'targets.*.ig_user_id' => ['nullable', 'string', 'max:64'],
            'targets.*.full_name' => ['nullable', 'string', 'max:180'],
            'targets.*.avatar_url' => ['nullable', 'string', 'max:1000'],
            'targets.*.biography' => ['nullable', 'string', 'max:1000'],
            'targets.*.follower_count' => ['nullable', 'integer', 'min:0'],
            'targets.*.is_private' => ['nullable', 'boolean'],
            'targets.*.is_verified' => ['nullable', 'boolean'],
            'targets.*.source_label' => ['nullable', 'string', 'max:80'],
            'targets.*.is_selected' => ['nullable', 'boolean'],
        ]);

        $workspaceId = $this->resolveTargetWorkspaceId($user, $validated['workspace_id'] ?? null);
        if ($workspaceId === false) {
            return $this->jsonCors(['ok' => false, 'message' => 'Tidak memiliki akses ke workspace yang dipilih.'], 403);
        }

        $group = null;
        if (! empty($validated['group_id'])) {
            $group = IgDmTargetGroup::query()
                ->accessibleBy($user, $workspaceId)
                ->whereKey((int) $validated['group_id'])
                ->first();
            if (! $group) {
                return $this->jsonCors(['ok' => false, 'message' => 'Grup target tidak ditemukan atau di luar akses workspace Anda.'], 404);
            }
        } else {
            $group = IgDmTargetGroup::query()->create([
                'workspace_id' => $workspaceId,
                'user_id' => $user->id,
                'name' => trim((string) $validated['new_group_name']),
                'keyword' => isset($validated['keyword']) && trim((string) $validated['keyword']) !== ''
                    ? trim((string) $validated['keyword'])
                    : null,
                'search_source' => 'manual',
                'search_connection_id' => null,
            ]);
        }

        $sourceLabel = trim((string) ($validated['source_label'] ?? 'chrome_ext')) ?: 'chrome_ext';
        $items = [];
        if (! empty($validated['targets']) && is_array($validated['targets'])) {
            $items = $validated['targets'];
        }
        if (! empty($validated['raw_text'])) {
            $parsedBulk = $this->dmService->parseBulkInstagramInput((string) $validated['raw_text'], $sourceLabel);
            $items = array_merge($items, $parsedBulk);
        }

        if ($items === []) {
            return $this->jsonCors([
                'ok' => false,
                'message' => 'Tidak ada akun Instagram valid yang ditemukan untuk ditambahkan.',
            ], 422);
        }

        $stats = $this->dmService->upsertTargetsIntoGroup(
            $group,
            $items,
            $group->workspace_id ?: $workspaceId,
            $sourceLabel
        );

        if ($stats['added'] === 0 && $stats['updated'] === 0) {
            return $this->jsonCors([
                'ok' => false,
                'message' => 'Semua input tidak valid atau bukan username Instagram yang sah.',
            ], 422);
        }

        $parts = [];
        if ($stats['added'] > 0) {
            $parts[] = "{$stats['added']} akun baru ditambahkan";
        }
        if ($stats['updated'] > 0) {
            $parts[] = "{$stats['updated']} akun sudah ada diaktifkan kembali";
        }

        return $this->jsonCors([
            'ok' => true,
            'group_id' => $group->id,
            'group_name' => $group->name,
            'detail_url' => route('dm.targets.show', $group),
            'added_count' => $stats['added'],
            'updated_count' => $stats['updated'],
            'skipped_count' => $stats['skipped'],
            'total_in_group' => $stats['total_in_group'],
            'message' => implode(', ', $parts)." ke grup \"{$group->name}\".",
        ], 201);
    }

    private function authenticate(Request $request): DmExtensionToken|JsonResponse
    {
        $plain = $request->bearerToken() ?: $request->header('X-Extension-Token');
        $record = DmExtensionToken::authenticatePlainToken($plain);
        if (! $record) {
            return $this->jsonCors([
                'ok' => false,
                'message' => 'Token Ekstensi Chrome tidak valid atau sudah dicabut. Buat token baru di halaman Grup Target DM.',
            ], 401);
        }

        return $record;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function accessibleWorkspaces(User $user): array
    {
        if (! Schema::hasTable('workspaces')) {
            return [];
        }

        return $user->accessibleWorkspacesQuery()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['workspaces.id', 'workspaces.name', 'workspaces.is_default'])
            ->map(fn (Workspace $w) => [
                'id' => (string) $w->id,
                'name' => (string) $w->name,
                'is_default' => (bool) $w->is_default,
            ])
            ->values()
            ->all();
    }

    private function resolveTargetWorkspaceId(User $user, ?string $requested): string|null|false
    {
        $ws = trim((string) ($requested ?? ''));
        if ($ws !== '') {
            return $user->canAccessWorkspaceId($ws) ? $ws : false;
        }

        if (! Schema::hasTable('workspaces')) {
            return null;
        }

        $first = $user->accessibleWorkspacesQuery()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->value('workspaces.id');

        return $first ? (string) $first : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function jsonCors(array $payload, int $status = 200): JsonResponse
    {
        return $this->withCors(response()->json($payload, $status));
    }

    /**
     * @template T of \Symfony\Component\HttpFoundation\Response
     *
     * @param  T  $response
     * @return T
     */
    private function withCors($response)
    {
        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Extension-Token, X-API-Key, Accept');

        return $response;
    }
}
