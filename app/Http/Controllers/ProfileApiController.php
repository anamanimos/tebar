<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserApiKey;
use App\Models\Workspace;
use App\Services\ApiCatalogService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ProfileApiController extends Controller
{
    public function __construct(
        private readonly WorkspaceContextResolver $workspaceResolver,
        private readonly ApiCatalogService $catalogService,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $isAdmin = $user->isAdmin();
        $activeWorkspaceId = $this->workspaceResolver->activeWorkspaceId($request, $user);

        $keys = UserApiKey::tableReady()
            ? UserApiKey::query()
                ->where('user_id', $user->id)
                ->orderByDesc('id')
                ->get()
                ->map(fn (UserApiKey $k) => $this->serializeKey($k))
                ->values()
                ->all()
            : [];

        $workspaces = $this->accessibleWorkspaces($user);

        $tab = in_array($request->query('tab'), ['keys', 'guide', 'playground'], true)
            ? (string) $request->query('tab')
            : 'keys';

        $baseUrl = url('/api/v1');

        return view('profile.api', [
            'activeNav' => 'profile.api',
            'payload' => ['source' => 'local'],
            'initialTab' => $tab,
            'baseUrl' => $baseUrl,
            'llmsUrl' => url('/api/v1/llms.txt'),
            'openApiUrl' => url('/api/v1/openapi.json'),
            'activeWorkspaceId' => $activeWorkspaceId,
            'apiKeys' => $keys,
            'workspaces' => $workspaces,
            'availableScopes' => $this->catalogService->availableScopes($isAdmin),
            'catalogGroups' => $this->catalogService->groups($isAdmin),
            'workflows' => $this->catalogService->workflows(),
            'errorContract' => $this->catalogService->errorContract(),
            'aiPromptWithWs' => $this->catalogService->toLlmsMarkdown($baseUrl, $isAdmin, $workspaces, $activeWorkspaceId),
            'aiPromptNoWs' => $this->catalogService->toLlmsMarkdown($baseUrl, $isAdmin, null, null),
            'isAdminUser' => $isAdmin,
        ]);
    }

    public function downloadLlmsTxt(Request $request): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        $isAdmin = $user->isAdmin();
        $activeWorkspaceId = $this->workspaceResolver->activeWorkspaceId($request, $user);
        $workspaces = $request->boolean('include_workspaces', true)
            ? $this->accessibleWorkspaces($user)
            : null;

        $markdown = $this->catalogService->toLlmsMarkdown(url('/api/v1'), $isAdmin, $workspaces, $activeWorkspaceId);

        return response($markdown, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="tebar-api-v1-llms.txt"',
        ]);
    }

    public function downloadOpenApi(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(
            $this->catalogService->toOpenApiSpec(url('/api/v1'), $user->isAdmin()),
            200,
            ['Content-Disposition' => 'attachment; filename="tebar-api-v1-openapi.json"'],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
        );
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
            ->orderBy('created_at')
            ->get(['id', 'name', 'is_default'])
            ->map(fn (Workspace $w) => [
                'id' => (string) $w->id,
                'name' => (string) $w->name,
                'is_default' => (bool) $w->is_default,
            ])
            ->values()
            ->all();
    }

    public function storeKey(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'default_workspace_id' => ['nullable', 'string', 'max:64'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'scopes' => ['nullable', 'array'],
            'scopes.*' => ['string', 'max:40'],
        ]);

        $wsId = trim((string) ($validated['default_workspace_id'] ?? ''));
        if ($wsId !== '' && Schema::hasTable('workspaces') && ! $user->canAccessWorkspaceId($wsId)) {
            return response()->json([
                'ok' => false,
                'message' => 'Anda tidak memiliki akses ke workspace yang dipilih.',
            ], 403);
        }

        $expiresAt = ! empty($validated['expires_in_days'])
            ? now()->addDays((int) $validated['expires_in_days'])
            : null;

        $issued = UserApiKey::issue($user, [
            'name' => $validated['name'],
            'default_workspace_id' => $wsId !== '' ? $wsId : null,
            'scopes' => $validated['scopes'] ?? ['*'],
            'expires_at' => $expiresAt,
        ]);

        return response()->json([
            'ok' => true,
            'plain_key' => $issued['plain_key'],
            'api_key' => $this->serializeKey($issued['model']),
            'message' => 'API Key baru berhasil dibuat. Salin dan simpan token sekarang karena tidak akan ditampilkan lagi.',
        ], 201);
    }

    public function toggleKey(Request $request, UserApiKey $apiKey): JsonResponse
    {
        $user = $request->user();
        if (! $user || ((int) $apiKey->user_id !== (int) $user->id && ! $user->isAdmin())) {
            return response()->json(['ok' => false, 'message' => 'Akses ditolak.'], 403);
        }

        $apiKey->update(['is_active' => ! $apiKey->is_active]);

        return response()->json([
            'ok' => true,
            'api_key' => $this->serializeKey($apiKey->fresh()),
            'message' => $apiKey->is_active ? 'API Key diaktifkan.' : 'API Key dinonaktifkan.',
        ]);
    }

    public function destroyKey(Request $request, UserApiKey $apiKey): JsonResponse
    {
        $user = $request->user();
        if (! $user || ((int) $apiKey->user_id !== (int) $user->id && ! $user->isAdmin())) {
            return response()->json(['ok' => false, 'message' => 'Akses ditolak.'], 403);
        }

        $apiKey->delete();

        return response()->json([
            'ok' => true,
            'message' => 'API Key berhasil dihapus permanen.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeKey(UserApiKey $key): array
    {
        return [
            'id' => $key->id,
            'name' => $key->name,
            'token_prefix' => $key->token_prefix,
            'scopes' => $key->scopes ?? ['*'],
            'default_workspace_id' => $key->default_workspace_id,
            'is_active' => (bool) $key->is_active,
            'is_expired' => $key->isExpired(),
            'last_used_at' => $key->last_used_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB',
            'last_used_raw' => $key->last_used_at?->toIso8601String(),
            'last_used_ip' => $key->last_used_ip,
            'expires_at' => $key->expires_at?->setTimezone('Asia/Jakarta')->format('d M Y').' WIB',
            'created_at' => $key->created_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB',
        ];
    }
}
