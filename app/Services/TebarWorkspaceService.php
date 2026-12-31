<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceBusinessProfile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TebarWorkspaceService
{
    public function __construct(
        private readonly TebarApiClient $client,
        private readonly TebarAccountService $accountService,
    ) {}

    /**
     * List workspaces accessible by the current user (owned + workspace_user memberships),
     * syncing Tebar /v1/profiles for admins/owners when configured and attaching accounts per workspace.
     *
     * @return array{
     *   workspaces: array<int, array<string, mixed>>,
     *   source: string,
     *   endpoint: string,
     *   error: array{code: string, message: string}|null,
     *   has_api_key: bool,
     *   fetched_at: string
     * }
     */
    public function listWorkspaces(?string $overrideKey = null, bool $forceRefresh = false, ?User $user = null): array
    {
        $authUser = $user ?? (Auth::user() instanceof User ? Auth::user() : null);
        $endpoint = $this->client->baseUrl($authUser?->id).'/profiles';
        $creds = $this->client->resolveCredentials($overrideKey, '', $authUser?->id);
        $apiKey = $creds['api_key'];
        $fetchedAt = $creds['fetched_at'];
        $syncError = null;
        $hasLiveSource = false;

        $canFetchProfiles = $apiKey !== '' && ($authUser === null || $authUser->isAdmin() || $overrideKey !== null);
        if ($canFetchProfiles) {
            $cacheKey = 'tebar_profiles_'.sha1($endpoint.'|'.$apiKey);
            if ($forceRefresh) {
                Cache::forget($cacheKey);
            }

            $result = Cache::remember($cacheKey, now()->addSeconds(30), function () use ($apiKey) {
                return $this->client->request('GET', '/profiles', $apiKey);
            });

            if (! $result['ok']) {
                Cache::forget($cacheKey);
                $syncError = $result['error'];
            } else {
                $hasLiveSource = true;
                $raw = is_array($result['body']['data'] ?? null) ? $result['body']['data'] : [];
                $this->syncOwnedTebarProfiles($raw, $authUser);
            }
        }

        $dbWorkspaces = collect();
        if (Schema::hasTable('workspaces')) {
            $wsQuery = $authUser
                ? $authUser->accessibleWorkspacesQuery()
                : Workspace::query();

            if (Schema::hasColumn('workspaces', 'owner_id')) {
                $wsQuery->with(['owner:id,name,email']);
                if ($authUser) {
                    $wsQuery->orderByRaw('CASE WHEN owner_id = ? THEN 0 ELSE 1 END', [$authUser->id]);
                }
            }
            if (Schema::hasTable('workspace_user')) {
                $wsQuery->with(['members:id,name,email']);
            }

            $dbWorkspaces = $wsQuery
                ->orderByDesc('is_default')
                ->orderBy('created_at')
                ->get();
        }

        if ($syncError !== null && $dbWorkspaces->isEmpty()) {
            return [
                'workspaces' => [],
                'source' => 'live_error',
                'endpoint' => $endpoint,
                'error' => $syncError,
                'has_api_key' => true,
                'fetched_at' => $fetchedAt,
            ];
        }

        $profilesByWs = collect();
        if (WorkspaceBusinessProfile::tableReady() && $dbWorkspaces->isNotEmpty()) {
            $wsIds = $dbWorkspaces->pluck('id')->map(fn ($id) => (string) $id)->all();
            $profilesByWs = WorkspaceBusinessProfile::query()
                ->whereIn('workspace_id', $wsIds)
                ->get()
                ->keyBy('workspace_id');
        }

        $accountsCacheByKey = [];
        $workspaces = [];

        foreach ($dbWorkspaces as $ws) {
            $ownerKey = '';
            if (Schema::hasColumn('workspaces', 'owner_id') && $ws->owner_id !== null) {
                $ownerKey = trim((string) (Setting::getValue('tebar.api_key', '', (int) $ws->owner_id) ?? ''));
            }
            if ($ownerKey === '' && ($authUser === null || $authUser->isAdmin() || $ws->owner_id === null || (int) $ws->owner_id === (int) $authUser->id)) {
                $ownerKey = $apiKey;
            }

            $cacheBucket = $ownerKey !== '' ? $ownerKey : '__local__';
            if (! isset($accountsCacheByKey[$cacheBucket])) {
                $accountsCacheByKey[$cacheBucket] = $this->groupAccountsByProfile(
                    $ownerKey !== '' ? $ownerKey : null,
                    $forceRefresh
                );
                if ($ownerKey !== '') {
                    $hasLiveSource = true;
                }
            }

            $id = (string) $ws->id;
            $linkedAccounts = $accountsCacheByKey[$cacheBucket][$id] ?? [];
            [$createdFormatted] = $this->client->formatWib($ws->created_at?->toIso8601String());
            $name = trim((string) $ws->name) ?: 'Workspace';
            $canManage = $authUser ? $ws->canBeManagedBy($authUser) : true;
            $accessRole = $canManage ? 'owner' : 'employee';

            $members = $ws->relationLoaded('members')
                ? $ws->members->map(fn (User $m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'email' => $m->email,
                    'role' => $m->pivot->role ?? 'member',
                ])->values()->all()
                : [];

            $bp = $profilesByWs->get($id);

            $workspaces[] = [
                'id' => $id,
                'name' => $name,
                'initial' => mb_strtoupper(mb_substr($name, 0, 1) ?: 'W'),
                'external_id' => $ws->external_id,
                'is_default' => (bool) $ws->is_default,
                'source' => $ws->source ?? 'local',
                'owner_id' => $ws->owner_id ?? null,
                'owner_name' => $ws->owner?->name ?? 'Pemilik',
                'access_role' => $accessRole,
                'can_manage' => $canManage,
                'members_count' => count($members),
                'members' => $members,
                'business_profile' => $bp ? [
                    'business_name' => (string) ($bp->business_name ?? $name),
                    'industry' => (string) ($bp->industry ?? ''),
                    'business_description' => (string) ($bp->business_description ?? ''),
                    'ideal_audience' => (string) ($bp->ideal_audience ?? ''),
                    'avoid_audience' => (string) ($bp->avoid_audience ?? ''),
                    'target_locations' => (string) ($bp->target_locations ?? ''),
                    'brand_tone' => (string) ($bp->brand_tone ?? ''),
                    'suggested_keywords' => is_array($bp->suggested_keywords) ? $bp->suggested_keywords : [],
                    'ai_strategy_summary' => (string) ($bp->ai_strategy_summary ?? ''),
                ] : null,
                'created_at_formatted' => $createdFormatted,
                'accounts' => $linkedAccounts,
                'accounts_count' => count($linkedAccounts),
            ];
        }

        return [
            'workspaces' => $workspaces,
            'source' => $hasLiveSource ? 'live' : 'local',
            'endpoint' => $endpoint,
            'error' => null,
            'has_api_key' => $apiKey !== '',
            'fetched_at' => $fetchedAt,
        ];
    }

    /**
     * Create a new workspace via POST /v1/profiles or local DB.
     *
     * @param  array{name: string, external_id?: string|null}  $data
     * @return array{ok: bool, workspace: array<string, mixed>|null, error: array{code: string, message: string}|null}
     */
    public function createWorkspace(array $data, ?string $overrideKey = null, ?User $user = null): array
    {
        $authUser = $user ?? (Auth::user() instanceof User ? Auth::user() : null);
        $creds = $this->client->resolveCredentials($overrideKey, '', $authUser?->id);
        $name = trim((string) $data['name']);
        $externalId = trim((string) ($data['external_id'] ?? ''));

        if ($creds['api_key'] === '') {
            $isFirst = Workspace::query()->count() === 0;
            $ws = Workspace::create([
                'name' => $name,
                'external_id' => $externalId !== '' ? $externalId : null,
                'owner_id' => $authUser?->id,
                'is_default' => $isFirst,
                'source' => 'local',
            ]);

            return [
                'ok' => true,
                'workspace' => [
                    'id' => (string) $ws->id,
                    'name' => $ws->name,
                    'initial' => mb_strtoupper(mb_substr($ws->name, 0, 1) ?: 'W'),
                ],
                'error' => null,
            ];
        }

        $payload = ['name' => $name];
        if ($externalId !== '') {
            $payload['external_id'] = $externalId;
        }

        $res = $this->client->request('POST', '/profiles', $creds['api_key'], '', $payload);
        if (! $res['ok']) {
            return ['ok' => false, 'workspace' => null, 'error' => $res['error']];
        }

        $this->forgetCache($creds['api_key']);
        $created = $res['body']['data'] ?? $res['body'];
        if (is_array($created) && ! empty($created['id']) && Schema::hasTable('workspaces')) {
            Workspace::query()->updateOrCreate(
                ['id' => (string) $created['id']],
                [
                    'name' => trim((string) ($created['name'] ?? $name)),
                    'external_id' => $created['external_id'] ?? ($externalId !== '' ? $externalId : null),
                    'owner_id' => $authUser?->id,
                    'is_default' => (bool) ($created['is_default'] ?? false),
                    'source' => 'tebar',
                ]
            );
        }

        return [
            'ok' => true,
            'workspace' => is_array($created) ? $created : null,
            'error' => null,
        ];
    }

    /**
     * Update a workspace via PATCH /v1/profiles/{id} or local DB.
     *
     * @param  array{name: string, external_id?: string|null}  $data
     * @return array{ok: bool, error: array{code: string, message: string}|null}
     */
    public function updateWorkspace(string $id, array $data, ?string $overrideKey = null, ?User $user = null): array
    {
        $authUser = $user ?? (Auth::user() instanceof User ? Auth::user() : null);
        $ws = Schema::hasTable('workspaces') ? Workspace::query()->find($id) : null;
        if ($ws && $authUser && ! $ws->canBeManagedBy($authUser)) {
            return ['ok' => false, 'error' => ['code' => 'forbidden', 'message' => 'Anda tidak memiliki hak untuk mengubah workspace ini.']];
        }

        $creds = $this->client->resolveCredentials($overrideKey, $id, $authUser?->id);
        $name = trim((string) $data['name']);
        $externalId = trim((string) ($data['external_id'] ?? ''));

        if ($creds['api_key'] === '') {
            if (! $ws) {
                return ['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Workspace tidak ditemukan.']];
            }
            $ws->update([
                'name' => $name,
                'external_id' => $externalId !== '' ? $externalId : null,
            ]);

            return ['ok' => true, 'error' => null];
        }

        $payload = [
            'name' => $name,
            'external_id' => $externalId !== '' ? $externalId : null,
        ];
        $res = $this->client->request('PATCH', '/profiles/'.urlencode($id), $creds['api_key'], '', $payload);
        if ($res['ok']) {
            if ($ws) {
                $ws->update($payload);
            }
            $this->forgetCache($creds['api_key']);
        }

        return ['ok' => $res['ok'], 'error' => $res['error']];
    }

    /**
     * Delete a workspace via DELETE /v1/profiles/{id} or local DB.
     *
     * @return array{ok: bool, error: array{code: string, message: string}|null}
     */
    public function deleteWorkspace(string $id, ?string $overrideKey = null, ?User $user = null): array
    {
        $authUser = $user ?? (Auth::user() instanceof User ? Auth::user() : null);
        $ws = Schema::hasTable('workspaces') ? Workspace::query()->find($id) : null;
        if ($ws && $authUser && ! $ws->canBeManagedBy($authUser)) {
            return ['ok' => false, 'error' => ['code' => 'forbidden', 'message' => 'Anda tidak memiliki hak untuk menghapus workspace ini.']];
        }

        $creds = $this->client->resolveCredentials($overrideKey, $id, $authUser?->id);

        if ($creds['api_key'] === '') {
            Workspace::query()->where('id', $id)->delete();

            return ['ok' => true, 'error' => null];
        }

        $res = $this->client->request('DELETE', '/profiles/'.urlencode($id), $creds['api_key']);
        if ($res['ok']) {
            Workspace::query()->where('id', $id)->delete();
            $this->forgetCache($creds['api_key']);
        }

        return ['ok' => $res['ok'], 'error' => $res['error']];
    }

    /**
     * Move a connected account into another workspace via POST /v1/accounts/{id}/move.
     *
     * @return array{ok: bool, error: array{code: string, message: string}|null}
     */
    public function moveAccount(string $accountId, string $targetProfileId, ?string $overrideKey = null, ?User $user = null): array
    {
        $authUser = $user ?? (Auth::user() instanceof User ? Auth::user() : null);
        if ($authUser && ! $authUser->canAccessWorkspaceId($targetProfileId)) {
            return ['ok' => false, 'error' => ['code' => 'forbidden', 'message' => 'Anda tidak memiliki akses ke workspace tujuan.']];
        }

        $creds = $this->client->resolveCredentials($overrideKey, $targetProfileId, $authUser?->id);
        if ($creds['api_key'] === '') {
            return ['ok' => false, 'error' => ['code' => 'unconfigured', 'message' => 'TEBAR_API_KEY belum diisi.']];
        }

        $res = $this->client->request('POST', '/accounts/'.urlencode($accountId).'/move', $creds['api_key'], '', [
            'profile_id' => $targetProfileId,
        ]);

        if ($res['ok']) {
            $this->forgetCache($creds['api_key']);
        }

        return ['ok' => $res['ok'], 'error' => $res['error']];
    }

    /**
     * Group all accessible connected accounts by workspace profile_id.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function groupAccountsByProfile(?string $overrideKey, bool $forceRefresh): array
    {
        $allAccounts = $this->accountService->listAccounts($overrideKey, '', $forceRefresh);
        $accountsByProfile = [];

        foreach ($allAccounts['accounts'] as $acc) {
            $pid = trim((string) ($acc['profile_id'] ?? ''));
            if ($pid !== '') {
                $accountsByProfile[$pid][] = $acc;
            }
        }

        return $accountsByProfile;
    }

    /**
     * Upsert live Tebar /v1/profiles into local `workspaces` table without overwriting existing owners.
     *
     * @param  array<int, mixed>  $profiles
     */
    private function syncOwnedTebarProfiles(array $profiles, ?User $user): void
    {
        if (! Schema::hasTable('workspaces') || $profiles === []) {
            return;
        }

        foreach ($profiles as $item) {
            if (! is_array($item) || empty($item['id'])) {
                continue;
            }

            $id = (string) $item['id'];
            $name = trim((string) ($item['name'] ?? 'Workspace')) ?: 'Workspace';
            $existing = DB::table('workspaces')->where('id', $id)->first();

            if ($existing) {
                DB::table('workspaces')->where('id', $id)->update([
                    'name' => $name,
                    'external_id' => $item['external_id'] ?? $existing->external_id,
                    'is_default' => (bool) ($item['is_default'] ?? $existing->is_default),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('workspaces')->insert([
                    'id' => $id,
                    'owner_id' => $user?->id,
                    'name' => $name,
                    'external_id' => $item['external_id'] ?? null,
                    'is_default' => (bool) ($item['is_default'] ?? false),
                    'source' => 'tebar',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function forgetCache(string $apiKey): void
    {
        Cache::forget('tebar_profiles_'.sha1($this->client->baseUrl().'/profiles|'.$apiKey));
    }
}
