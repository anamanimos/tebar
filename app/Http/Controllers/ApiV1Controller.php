<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AgentKnowledgeItem;
use App\Models\AiProvider;
use App\Models\Contact;
use App\Models\Idea;
use App\Models\IdeaColumn;
use App\Models\IgAutomationLog;
use App\Models\IgDmCampaign;
use App\Models\IgDmTargetGroup;
use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Models\RecurringPostSchedule;
use App\Models\User;
use App\Models\UserApiKey;
use App\Models\WaTemplate;
use App\Models\WhatsappConnection;
use App\Models\Workspace;
use App\Services\ApiCatalogService;
use App\Services\BulkAiService;
use App\Services\MediaRetentionService;
use App\Services\TebarAccountService;
use App\Services\TebarApiClient;
use App\Services\TebarWorkspaceService;
use App\Services\TelegramStorageService;
use App\Services\WorkspaceContextResolver;
use App\Services\WorkspaceGrowthAdvisorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ApiV1Controller extends Controller
{
    public function __construct(
        private readonly WorkspaceContextResolver $workspaceResolver,
        private readonly TebarAccountService $accountService,
        private readonly TebarWorkspaceService $workspaceService,
        private readonly WorkspaceGrowthAdvisorService $growthAdvisor,
        private readonly TebarApiClient $apiClient,
        private readonly BulkAiService $bulkAiService,
        private readonly TelegramStorageService $telegramStorage,
        private readonly MediaRetentionService $retentionService,
        private readonly ApiCatalogService $catalogService,
    ) {}

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var UserApiKey|null $apiKey */
        $apiKey = $request->attributes->get('api_key_record');
        $activeWorkspaceId = $this->workspaceResolver->activeWorkspaceId($request, $user);

        $workspaces = Schema::hasTable('workspaces')
            ? $user->accessibleWorkspacesQuery()
                ->orderByDesc('is_default')
                ->orderBy('created_at')
                ->get(['id', 'name', 'owner_id', 'is_default'])
                ->map(fn (Workspace $ws) => [
                    'id' => (string) $ws->id,
                    'name' => (string) $ws->name,
                    'is_default' => (bool) $ws->is_default,
                    'can_manage' => $ws->canBeManagedBy($user),
                ])->values()->all()
            : [];

        return response()->json([
            'ok' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_admin' => $user->isAdmin(),
            ],
            'api_key' => $apiKey ? [
                'id' => $apiKey->id,
                'name' => $apiKey->name,
                'prefix' => $apiKey->token_prefix,
                'scopes' => $apiKey->scopes ?? ['*'],
                'default_workspace_id' => $apiKey->default_workspace_id,
                'expires_at' => $apiKey->expires_at?->toIso8601String(),
                'last_used_at' => $apiKey->last_used_at?->toIso8601String(),
            ] : null,
            'active_workspace_id' => $activeWorkspaceId !== '' ? $activeWorkspaceId : null,
            'workspaces' => $workspaces,
        ]);
    }

    public function schema(Request $request): JsonResponse
    {
        $user = $request->user();
        $isAdmin = $user && $user->isAdmin();

        return response()->json([
            'ok' => true,
            'version' => 'v1',
            'base_url' => url('/api/v1'),
            'llms_txt_url' => url('/api/v1/llms.txt'),
            'openapi_url' => url('/api/v1/openapi.json'),
            'authentication' => [
                'headers' => [
                    'Authorization' => 'Bearer tbr_live_<your_key>',
                    'X-API-Key' => 'tbr_live_<your_key>',
                ],
                'workspace_override' => 'Header X-Workspace-Id: <workspace_id> atau query/body workspace_id',
            ],
            'error_contract' => $this->catalogService->errorContract(),
            'workflows' => $this->catalogService->workflows(),
            'scopes' => $this->catalogService->availableScopes($isAdmin),
            'modules' => $this->catalogService->groups($isAdmin),
        ]);
    }

    /**
     * Public AI-ready Markdown specification (`llms.txt` standard) with zero tenant secrets.
     */
    public function llmsTxt(Request $request): HttpResponse
    {
        $includeAdmin = $this->hasValidAdminApiKey($request);
        $markdown = $this->catalogService->toLlmsMarkdown(url('/api/v1'), $includeAdmin);

        return response($markdown, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * Public OpenAPI 3.0.3 JSON specification for ChatGPT Actions, Postman, Cursor, and AI agents.
     */
    public function openApiJson(Request $request): JsonResponse
    {
        $includeAdmin = $this->hasValidAdminApiKey($request);

        return response()->json(
            $this->catalogService->toOpenApiSpec(url('/api/v1'), $includeAdmin),
            200,
            ['Cache-Control' => 'public, max-age=300'],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    private function hasValidAdminApiKey(Request $request): bool
    {
        $raw = trim((string) ($request->bearerToken() ?: $request->header('X-API-Key', '')));
        if ($raw === '') {
            return false;
        }
        $key = UserApiKey::authenticatePlainKey($raw);

        return $key !== null && $key->user && $key->user->isAdmin() && $key->allowsScope('admin');
    }

    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $workspaceId = $this->workspaceResolver->activeWorkspaceId($request, $user);
        $accountsPayload = $this->accountService->listAccounts(null, $workspaceId !== '' ? $workspaceId : null, $request->boolean('refresh'));

        $accounts = collect($accountsPayload['accounts'] ?? []);
        $activeAccounts = $accounts->where('status', 'active')->count();
        $inactiveAccounts = $accounts->count() - $activeAccounts;

        $recurringCount = RecurringPostSchedule::tableReady()
            ? RecurringPostSchedule::query()
                ->accessibleBy($user, $workspaceId !== '' ? $workspaceId : null)
                ->where('status', RecurringPostSchedule::STATUS_ACTIVE)
                ->count()
            : 0;

        $recentLogsCount = IgAutomationLog::tableReady()
            ? IgAutomationLog::query()
                ->accessibleBy($user, $workspaceId !== '' ? $workspaceId : null)
                ->whereDate('created_at', today())
                ->count()
            : 0;

        return response()->json([
            'ok' => true,
            'active_workspace_id' => $workspaceId !== '' ? $workspaceId : null,
            'summary' => [
                'accounts_total' => $accounts->count(),
                'accounts_active' => $activeAccounts,
                'accounts_inactive' => $inactiveAccounts,
                'recurring_active' => $recurringCount,
                'today_ig_logs' => $recentLogsCount,
            ],
            'accounts' => $accounts->values()->all(),
        ]);
    }

    // -------------------------------------------------------------------------
    // Workspaces
    // -------------------------------------------------------------------------

    public function workspacesIndex(Request $request): JsonResponse
    {
        $payload = $this->workspaceService->listWorkspaces(null, $request->boolean('refresh'), $request->user());

        return response()->json(array_merge(['ok' => true], $payload));
    }

    public function workspacesStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'external_id' => ['nullable', 'string', 'max:128'],
        ]);

        $res = $this->workspaceService->createWorkspace($validated, null, $request->user());
        if (! $res['ok']) {
            return response()->json([
                'ok' => false,
                'message' => $res['error']['message'] ?? 'Gagal membuat workspace.',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'workspace' => $res['workspace'] ?? null,
        ], 201);
    }

    public function workspacesUpdate(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'external_id' => ['nullable', 'string', 'max:128'],
            'business_name' => ['nullable', 'string', 'max:180'],
            'industry' => ['nullable', 'string', 'max:120'],
            'business_description' => ['nullable', 'string', 'max:2000'],
            'ideal_audience' => ['nullable', 'string', 'max:1500'],
            'avoid_audience' => ['nullable', 'string', 'max:1000'],
            'target_locations' => ['nullable', 'string', 'max:255'],
            'brand_tone' => ['nullable', 'string', 'max:120'],
        ]);

        $ws = Workspace::query()->find($id);
        $user = $request->user();
        if (! $ws) {
            return response()->json(['ok' => false, 'message' => 'Workspace tidak ditemukan.'], 404);
        }
        if ($user && ! $ws->canBeManagedBy($user)) {
            return response()->json(['ok' => false, 'message' => 'Anda tidak memiliki hak untuk mengubah workspace ini.'], 403);
        }

        $res = $this->workspaceService->updateWorkspace($id, [
            'name' => $validated['name'],
            'external_id' => $validated['external_id'] ?? null,
        ], null, $user);

        if (! $res['ok']) {
            return response()->json(['ok' => false, 'message' => $res['error']['message'] ?? 'Gagal memperbarui workspace.'], 422);
        }

        $hasBusinessInput = collect(['business_name', 'industry', 'business_description', 'ideal_audience', 'avoid_audience', 'target_locations', 'brand_tone'])
            ->contains(fn ($k) => trim((string) ($validated[$k] ?? '')) !== '');

        if ($hasBusinessInput) {
            $this->growthAdvisor->saveProfile($user, $id, [
                'business_name' => trim((string) ($validated['business_name'] ?? '')) ?: $validated['name'],
                'industry' => $validated['industry'] ?? null,
                'business_description' => $validated['business_description'] ?? null,
                'ideal_audience' => $validated['ideal_audience'] ?? null,
                'avoid_audience' => $validated['avoid_audience'] ?? null,
                'target_locations' => $validated['target_locations'] ?? null,
                'brand_tone' => $validated['brand_tone'] ?? null,
            ]);
        }

        return response()->json([
            'ok' => true,
            'workspace' => $ws->fresh(),
        ]);
    }

    public function workspacesDestroy(Request $request, string $id): JsonResponse
    {
        $ws = Workspace::query()->find($id);
        $user = $request->user();
        if (! $ws) {
            return response()->json(['ok' => false, 'message' => 'Workspace tidak ditemukan.'], 404);
        }
        if ($user && ! $ws->canBeManagedBy($user)) {
            return response()->json(['ok' => false, 'message' => 'Anda tidak memiliki hak untuk menghapus workspace ini.'], 403);
        }

        $res = $this->workspaceService->deleteWorkspace($id, null, $user);
        if (! $res['ok']) {
            return response()->json(['ok' => false, 'message' => $res['error']['message'] ?? 'Gagal menghapus workspace.'], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function workspacesMoveAccount(Request $request, string $accountId): JsonResponse
    {
        $validated = $request->validate([
            'profile_id' => ['required', 'string', 'max:120'],
        ]);

        $user = $request->user();
        if ($user && ! $user->canAccessWorkspaceId($validated['profile_id'])) {
            return response()->json(['ok' => false, 'message' => 'Anda tidak memiliki akses ke workspace tujuan.'], 403);
        }

        $res = $this->workspaceService->moveAccount($accountId, $validated['profile_id'], null, $user);
        if (! $res['ok']) {
            return response()->json(['ok' => false, 'message' => $res['error']['message'] ?? 'Gagal memindahkan akun.'], 422);
        }

        return response()->json(['ok' => true, 'account_id' => $accountId, 'profile_id' => $validated['profile_id']]);
    }

    // -------------------------------------------------------------------------
    // Gallery & Drafts (with workspace scoping guards)
    // -------------------------------------------------------------------------

    public function galleryPreview(Request $request, MediaAsset $mediaAsset): BinaryFileResponse|HttpResponse
    {
        $this->authorizeMediaAsset($request, $mediaAsset);

        return app(GalleryController::class)->preview($mediaAsset);
    }

    public function galleryDestroy(Request $request, MediaAsset $mediaAsset): JsonResponse
    {
        $this->authorizeMediaAsset($request, $mediaAsset);

        /** @var JsonResponse $res */
        $res = app(GalleryController::class)->destroy($request, $mediaAsset);

        return $res;
    }

    public function galleryBulkDestroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        $user = $request->user();
        if ($user && ! $user->isAdmin()) {
            $assets = MediaAsset::query()->whereIn('id', $validated['ids'])->get();
            foreach ($assets as $asset) {
                $this->authorizeMediaAsset($request, $asset);
            }
        }

        /** @var JsonResponse $res */
        $res = app(GalleryController::class)->bulkDestroy($request);

        return $res;
    }

    public function draftShow(Request $request, LocalDraft $draft): JsonResponse
    {
        $this->authorizeDraft($request, $draft);

        return app(DraftController::class)->show($draft);
    }

    public function draftDestroy(Request $request, LocalDraft $draft): JsonResponse
    {
        $this->authorizeDraft($request, $draft);

        return app(DraftController::class)->destroy($draft);
    }

    // -------------------------------------------------------------------------
    // Ideas, Contacts, Templates, Agents
    // -------------------------------------------------------------------------

    public function ideasIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        $workspaceId = $this->workspaceResolver->activeWorkspaceId($request, $user);

        $columns = IdeaColumn::ensureDefaults($user, $workspaceId !== '' ? $workspaceId : null);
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
                $mediaItems = [];
                foreach ((array) ($idea->media_asset_ids ?? []) as $mid) {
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
                    'updated_at' => $idea->updated_at?->toIso8601String(),
                ];
            })->all();

            return [
                'id' => (int) $col->id,
                'name' => (string) $col->name,
                'sort_order' => (int) $col->sort_order,
                'is_ready_column' => (bool) $col->is_ready_column,
                'ideas' => $colIdeas,
            ];
        })->values()->all();

        return response()->json([
            'ok' => true,
            'workspace_id' => $workspaceId !== '' ? $workspaceId : null,
            'board' => $board,
        ]);
    }

    public function contactsIndex(Request $request): JsonResponse
    {
        $workspaceId = $this->workspaceResolver->activeWorkspaceId($request, $request->user());
        $search = trim((string) $request->query('q', ''));
        $limit = max(1, min(1000, $request->integer('limit', 200)));

        $query = Contact::tableReady()
            ? Contact::query()->accessibleBy($request->user(), $workspaceId !== '' ? $workspaceId : null)
            : null;

        if (! $query) {
            return response()->json(['ok' => true, 'contacts' => []]);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        $contacts = $query->orderByDesc('id')->limit($limit)->get();

        return response()->json([
            'ok' => true,
            'contacts' => $contacts,
            'count' => $contacts->count(),
        ]);
    }

    public function templatesIndex(Request $request): JsonResponse
    {
        $workspaceId = $this->workspaceResolver->activeWorkspaceId($request, $request->user());

        $templates = WaTemplate::tableReady()
            ? WaTemplate::query()
                ->accessibleBy($request->user(), $workspaceId !== '' ? $workspaceId : null)
                ->orderByDesc('id')
                ->get()
            : collect();

        return response()->json([
            'ok' => true,
            'templates' => $templates,
            'count' => $templates->count(),
        ]);
    }

    public function agentsIndex(Request $request): JsonResponse
    {
        $workspaceId = $this->workspaceResolver->activeWorkspaceId($request, $request->user());

        $agents = Agent::tableReady()
            ? Agent::query()
                ->accessibleBy($request->user(), $workspaceId !== '' ? $workspaceId : null)
                ->withCount(['runs as today_runs_count' => fn ($q) => $q->whereDate('created_at', today())])
                ->orderByDesc('id')
                ->get()
            : collect();

        return response()->json([
            'ok' => true,
            'agents' => $agents,
        ]);
    }

    public function agentsShow(Request $request, Agent $agent): JsonResponse
    {
        $user = $request->user();
        if ($user && ! $user->isAdmin()) {
            $ws = trim((string) ($agent->workspace_id ?? ''));
            $allowed = ($ws !== '' && $user->canAccessWorkspaceId($ws))
                || ((int) $agent->user_id === (int) $user->id);
            if (! $allowed) {
                return response()->json(['ok' => false, 'message' => 'Tidak memiliki akses ke agent ini.'], 403);
            }
        }

        $runs = Schema::hasTable('agent_runs')
            ? $agent->runs()->orderByDesc('id')->limit(50)->get()
            : collect();

        return response()->json([
            'ok' => true,
            'agent' => $agent,
            'recent_runs' => $runs,
        ]);
    }

    public function knowledgeIndex(Request $request): JsonResponse
    {
        $workspaceId = $this->workspaceResolver->activeWorkspaceId($request, $request->user());

        $items = AgentKnowledgeItem::tableReady()
            ? AgentKnowledgeItem::query()
                ->accessibleBy($request->user(), $workspaceId !== '' ? $workspaceId : null)
                ->orderByDesc('id')
                ->get()
            : collect();

        return response()->json([
            'ok' => true,
            'items' => $items,
        ]);
    }

    // -------------------------------------------------------------------------
    // IG DM Target Groups & Campaigns
    // -------------------------------------------------------------------------

    public function dmGroupsIndex(Request $request): JsonResponse
    {
        $workspaceId = $this->workspaceResolver->activeWorkspaceId($request, $request->user());

        $groups = IgDmTargetGroup::tableReady()
            ? IgDmTargetGroup::query()
                ->accessibleBy($request->user(), $workspaceId !== '' ? $workspaceId : null)
                ->withCount([
                    'items as total_count',
                    'items as selected_count' => fn ($q) => $q->where('is_selected', true),
                ])
                ->orderByDesc('id')
                ->get()
            : collect();

        return response()->json([
            'ok' => true,
            'groups' => $groups,
        ]);
    }

    public function dmGroupShow(Request $request, IgDmTargetGroup $group): JsonResponse
    {
        $user = $request->user();
        if ($user && ! $user->isAdmin()) {
            $ws = trim((string) ($group->workspace_id ?? ''));
            $allowed = ($ws !== '' && $user->canAccessWorkspaceId($ws))
                || ((int) $group->user_id === (int) $user->id);
            if (! $allowed) {
                return response()->json(['ok' => false, 'message' => 'Tidak memiliki akses ke grup target ini.'], 403);
            }
        }

        $group->load(['items' => fn ($q) => $q->orderByDesc('is_selected')->orderBy('id')]);

        return response()->json([
            'ok' => true,
            'group' => $group,
        ]);
    }

    public function dmCampaignsIndex(Request $request): JsonResponse
    {
        $workspaceId = $this->workspaceResolver->activeWorkspaceId($request, $request->user());

        $campaigns = IgDmCampaign::tableReady()
            ? IgDmCampaign::query()
                ->accessibleBy($request->user(), $workspaceId !== '' ? $workspaceId : null)
                ->withCount([
                    'targets as total_targets_count',
                    'targets as sent_targets_count' => fn ($q) => $q->where('status', 'sent'),
                    'targets as pending_targets_count' => fn ($q) => $q->where('status', 'pending'),
                    'targets as failed_targets_count' => fn ($q) => $q->where('status', 'failed'),
                ])
                ->orderByDesc('id')
                ->get()
            : collect();

        return response()->json([
            'ok' => true,
            'campaigns' => $campaigns,
        ]);
    }

    // -------------------------------------------------------------------------
    // Admin Users & Settings
    // -------------------------------------------------------------------------

    public function adminUsersIndex(Request $request): JsonResponse
    {
        $users = User::query()
            ->orderByDesc('id')
            ->get(['id', 'name', 'email', 'role', 'is_active', 'sso_provider', 'created_at', 'updated_at']);

        return response()->json([
            'ok' => true,
            'users' => $users,
        ]);
    }

    public function adminUsersStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', Rule::in(['admin', 'user'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return response()->json(['ok' => true, 'user' => $user], 201);
    }

    public function adminUsersUpdate(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'role' => ['sometimes', Rule::in(['admin', 'user'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $user->update($validated);

        return response()->json(['ok' => true, 'user' => $user->fresh()]);
    }

    public function adminUsersDestroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()?->id === $user->id) {
            return response()->json(['ok' => false, 'message' => 'Tidak dapat menghapus akun yang sedang digunakan.'], 422);
        }

        $user->delete();

        return response()->json(['ok' => true]);
    }

    public function adminSettingsShow(Request $request): JsonResponse
    {
        $tebarCreds = $this->apiClient->resolveCredentials();
        $aiCfg = $this->bulkAiService->resolveConfig();
        $tgCfg = $this->telegramStorage->resolveConfig();

        $providers = $this->bulkAiService->listProviders()->map(fn (AiProvider $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'driver' => $p->driver,
            'model' => $p->model,
            'image_model' => $p->image_model,
            'is_active' => (bool) $p->is_active,
            'is_default' => (bool) $p->is_default,
        ])->values()->all();

        return response()->json([
            'ok' => true,
            'tebar' => [
                'base_url' => $this->apiClient->baseUrl(),
                'has_api_key' => $tebarCreds['api_key'] !== '',
                'default_profile_id' => $tebarCreds['profile_id'],
            ],
            'ai' => [
                'default_provider' => $aiCfg['provider'],
                'providers' => $providers,
                'role_routes' => $this->bulkAiService->getRoleRoutes(),
            ],
            'storage' => [
                'driver' => $tgCfg['driver'],
                'has_bot_token' => $tgCfg['bot_token'] !== '',
                'chat_id' => $tgCfg['chat_id'],
                'retention_policy' => $this->retentionService->resolveDefaultPolicy(),
            ],
        ]);
    }

    private function authorizeMediaAsset(Request $request, MediaAsset $asset): void
    {
        $user = $request->user();
        if (! $user || $user->isAdmin()) {
            return;
        }

        $ws = Schema::hasColumn('media_assets', 'workspace_id') ? trim((string) ($asset->workspace_id ?? '')) : '';
        if ($ws !== '' && $user->canAccessWorkspaceId($ws)) {
            return;
        }

        $owner = Schema::hasColumn('media_assets', 'user_id') ? $asset->user_id : null;
        if ($owner !== null && (int) $owner === (int) $user->id) {
            return;
        }

        if ($ws === '' && $owner === null) {
            return;
        }

        abort(403, 'Tidak memiliki akses ke media ini.');
    }

    private function authorizeDraft(Request $request, LocalDraft $draft): void
    {
        $user = $request->user();
        if (! $user || $user->isAdmin()) {
            return;
        }

        $pid = trim((string) ($draft->profile_id ?? ''));
        if ($pid === '' || $user->canAccessWorkspaceId($pid)) {
            return;
        }

        abort(403, 'Tidak memiliki akses ke draft ini.');
    }
}
