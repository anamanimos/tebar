<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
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
     * List workspaces accessible by the authenticated user (owned + employee memberships),
     * syncing owned Tebar API profiles into `workspaces` table when configured.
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
        $user = $user ?? (Auth::user() instanceof User ? Auth::user() : null);
        $endpoint = $this->client->baseUrl($user?->id).'/profiles';
        $creds = $this->client->resolveCredentials($overrideKey, '', $user?->id);
        $personalApiKey = $creds['api_key'];
        $fetchedAt = $creds['fetched_at'];
        $syncError = null;
        $hasLiveSource = false;

        if ($personalApiKey !== '') {
            $cacheKey = 'tebar_profiles_'.sha1($endpoint.'|'.$personalApiKey);
            if ($forceRefresh) {
                Cache::forget($cacheKey);
            }

            $result = Cache::remember($cacheKey, now()->addSeconds(30), function () use ($personalApiKey) {
                return $this->client->request('GET', '/profiles', $personalApiKey);
            });

            if (! $result['ok']) {
                Cache::forget($cacheKey);
                $syncError = $result['error'];
            } else {
                $hasLiveSource = true;
                $raw = is_array($result['body']['data'] ?? null) ? $result['body']['data'] : [];
                $this->syncOwnedTebarProfiles($raw, $user);
            }
        }

        $dbWorkspaces = collect();
        if (Schema::hasTable('workspaces')) {
            $query = $user
                ? $user->accessibleWorkspacesQuery()->with(['owner:id,name,email', 'members:id,name,email'])
                : Workspace::query()->with(['owner:id,name,email', 'members:id,name,email']);

            if ($user && Schema::hasColumn('workspaces', 'owner_id')) {
                $query->orderByRaw('CASE WHEN owner_id = ? THEN 0 ELSE 1 END', [$user->id]);
            }

            $dbWorkspaces = $query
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

        $accountsByOwnerKey = [];
        $workspaces = [];

        foreach ($dbWorkspaces as $ws) {
            $ownerKey = '';
            if ($ws->owner_id !== null) {
                $ownerKey = trim((string) (Setting::getValue('tebar.api_key', '', (int) $ws->owner_id) ?? ''));
            }
            if ($ownerKey === '' && ($user === null || $ws->owner_id === null || (int) $ws->owner_id === (int) $user->id)) {
                $ownerKey = $personalApiKey;
            }

            if ($ownerKey !== '' && ! isset($accountsByOwnerKey[$ownerKey])) {
                $allOwnerAccounts = $this->accountService->listAccounts($ownerKey, '', $forceRefresh);
                $grouped = [];
                foreach ($allOwnerAccounts['accounts'] as $acc) {
                    $pid = (string) ($acc['profile_id'] ?? '');
                    if ($pid !== '') {
                        $grouped[$pid][] = $acc;
                    }
                }
                $accountsByOwnerKey[$ownerKey] = $grouped;
                $hasLiveSource = true;
            }

            $linkedAccounts = $ownerKey !== '' ? ($accountsByOwnerKey[$ownerKey][(string) $ws->id] ?? []) : [];
            [$createdFormatted] = $this->client->formatWib($ws->created_at?->toIso8601String());
            $name = trim((string) $ws->name) ?: 'Workspace';
            $canManage = $user ? $ws->canBeManagedBy($user) : true;
            $accessRole = $canManage ? 'owner' : 'employee';

            $members = $ws->relationLoaded('members')
                ? $ws->members->map(fn (User $m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'email' => $m->email,
                    'role' => $m->pivot->role ?? 'member',
                ])->values()->all()
                : [];

            $workspaces[] = [
                'id' => (string) $ws->id,
                'name' => $name,
                'initial' => mb_strtoupper(mb_substr($name, 0, 1) ?: 'W'),
                'external_id' => $ws->external_id,
                'is_default' => (bool) $ws->is_default,
                'source' => $ws->source ?? 'local',
                'owner_id' => $ws->owner_id,
                'owner_name' => $ws->owner?->name ?? 'Pemilik',
                'access_role' => $accessRole,
                'can_manage' => $canManage,
                'members_count' => count($members),
                'members' => $members,
                'created_at_formatted' => $createdFormatted,
                'accounts' => $linkedAccounts,
                'accounts_count' => count($linkedAccounts),
            ];
        }

        return [
            'workspaces' => $workspaces,
            'source' => $hasLiveSource ? 'live' : 'local',
            'endpoint' => $endpoint,
            'error' => $syncError,
            'has_api_key' => $personalApiKey !== '',
            'fetched_at' => $fetchedAt,
        ];
    }

    /**
     * Create a new workspace owned by $user (via Tebar /v1/profiles if configured, or local DB).
     *
     * @param  array{name: string, external_id?: string|null}  $data
     * @return array{ok: bool, workspace: array<string, mixed>|null, error: array{code: string, message: string}|null}
     */
    public function createWorkspace(array $data, ?string $overrideKey = null, ?User $user = null): array
    {
        $user = $user ?? (Auth::user() instanceof User ? Auth::user() : null);
        $creds = $this->client->resolveCredentials($overrideKey, '', $user?->id);
        $name = trim((string) $data['name']);
        $externalId = trim((string) ($data['external_id'] ?? ''));

        if ($creds['api_key'] === '') {
            $isFirst = $user
                ? $user->ownedWorkspaces()->count() === 0
                : Workspace::query()->count() === 0;

            $ws = Workspace::create([
                'owner_id' => $user?->id,
                'name' => $name,
                'external_id' => $externalId !== '' ? $externalId : null,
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

        $this->forgetCache($creds['api_key'], $user?->id);
        $created = is_array($res['body']['data'] ?? null) ? $res['body']['data'] : (is_array($res['body']) ? $res['body'] : []);

        if (! empty($created['id']) && Schema::hasTable('workspaces')) {
            Workspace::query()->updateOrCreate(
                ['id' => (string) $created['id']],
                [
                    'owner_id' => $user?->id,
                    'name' => (string) ($created['name'] ?? $name),
                    'external_id' => $created['external_id'] ?? ($externalId !== '' ? $externalId : null),
                    'is_default' => (bool) ($created['is_default'] ?? false),
                    'source' => 'tebar',
                ]
            );
        }

        return [
            'ok' => true,
            'workspace' => $created !== [] ? $created : null,
            'error' => null,
        ];
    }

    /**
     * Update a workspace (only Owner or Admin).
     *
     * @param  array{name: string, external_id?: string|null}  $data
     * @return array{ok: bool, status?: int, error: array{code: string, message: string}|null}
     */
    public function updateWorkspace(string $id, array $data, ?string $overrideKey = null, ?User $user = null): array
    {
        $user = $user ?? (Auth::user() instanceof User ? Auth::user() : null);
        $ws = Schema::hasTable('workspaces') ? Workspace::query()->find($id) : null;

        if ($ws && $user && ! $ws->canBeManagedBy($user)) {
            return [
                'ok' => false,
                'status' => 403,
                'error' => ['code' => 'forbidden', 'message' => 'Karyawan tidak dapat mengubah pengaturan workspace ini.'],
            ];
        }

        $settingsOwnerId = $ws?->owner_id ?? $user?->id;
        $creds = $this->client->resolveCredentials($overrideKey, '', $settingsOwnerId);
        $name = trim((string) $data['name']);
        $externalId = trim((string) ($data['external_id'] ?? ''));

        if ($creds['api_key'] === '' || ($ws && $ws->source === 'local')) {
            if (! $ws) {
                return ['ok' => false, 'status' => 404, 'error' => ['code' => 'not_found', 'message' => 'Workspace tidak ditemukan.']];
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
            $this->forgetCache($creds['api_key'], $settingsOwnerId);
            if ($ws) {
                $ws->update([
                    'name' => $name,
                    'external_id' => $externalId !== '' ? $externalId : null,
                ]);
            }
        }

        return ['ok' => $res['ok'], 'error' => $res['error']];
    }

    /**
     * Delete a workspace (only Owner or Admin).
     *
     * @return array{ok: bool, status?: int, error: array{code: string, message: string}|null}
     */
    public function deleteWorkspace(string $id, ?string $overrideKey = null, ?User $user = null): array
    {
        $user = $user ?? (Auth::user() instanceof User ? Auth::user() : null);
        $ws = Schema::hasTable('workspaces') ? Workspace::query()->find($id) : null;

        if ($ws && $user && ! $ws->canBeManagedBy($user)) {
            return [
                'ok' => false,
                'status' => 403,
                'error' => ['code' => 'forbidden', 'message' => 'Karyawan tidak dapat menghapus workspace ini.'],
            ];
        }

        $settingsOwnerId = $ws?->owner_id ?? $user?->id;
        $creds = $this->client->resolveCredentials($overrideKey, '', $settingsOwnerId);

        if ($creds['api_key'] === '' || ($ws && $ws->source === 'local')) {
            Workspace::query()->where('id', $id)->delete();

            return ['ok' => true, 'error' => null];
        }

        $res = $this->client->request('DELETE', '/profiles/'.urlencode($id), $creds['api_key']);
        if ($res['ok']) {
            $this->forgetCache($creds['api_key'], $settingsOwnerId);
            Workspace::query()->where('id', $id)->delete();
        }

        return ['ok' => $res['ok'], 'error' => $res['error']];
    }

    /**
     * Move a connected account into another workspace via POST /v1/accounts/{id}/move.
     *
     * @return array{ok: bool, error: array{code: string, message: string}|null}
     */
    public function moveAccount(string $accountId, string $targetProfileId, ?string $overrideKey = null): array
    {
        $creds = $this->client->resolveCredentials($overrideKey, $targetProfileId);
        if ($creds['api_key'] === '') {
            return ['ok' => false, 'error' => ['code' => 'unconfigured', 'message' => 'TEBAR_API_KEY belum diisi.']];
        }

        $res = $this->client->request('POST', '/accounts/'.urlencode($accountId).'/move', $creds['api_key'], '', [
            'profile_id' => $targetProfileId,
        ]);

        if ($res['ok']) {
            $this->forgetCache($creds['api_key']);
        }

        return [
            'ok' => $res['ok'],
            'error' => $res['error'],
        ];
    }

    /**
     * Perform an explicit two-way synchronization between local `workspaces` and Tebar API `/profiles` + `/accounts`.
     *
     * @return array{
     *   ok: bool,
     *   status?: int,
     *   message: string,
     *   stats: array<string, int>,
     *   relinked_ids: array<string, string>,
     *   removed_ids: array<int, string>,
     *   warnings: array<int, string>,
     *   payload?: array<string, mixed>,
     *   error: array{code: string, message: string}|null
     * }
     */
    public function syncWorkspaces(?string $overrideKey = null, ?User $user = null): array
    {
        $user = $user ?? (Auth::user() instanceof User ? Auth::user() : null);
        $creds = $this->client->resolveCredentials($overrideKey, '', $user?->id);
        $personalApiKey = $creds['api_key'];

        $sharedOwners = $this->collectAccessibleOwnerKeys($user, $personalApiKey);

        if ($personalApiKey === '' && $sharedOwners === []) {
            $msg = 'TEBAR_API_KEY belum diisi. Silakan isi API Key Tebar di menu Pengaturan terlebih dahulu.';

            return [
                'ok' => false,
                'status' => 422,
                'message' => $msg,
                'stats' => ['pulled' => 0, 'created' => 0, 'updated' => 0, 'removed' => 0, 'pushed' => 0, 'linked' => 0, 'accounts' => 0],
                'relinked_ids' => [],
                'removed_ids' => [],
                'warnings' => [],
                'error' => ['code' => 'unconfigured', 'message' => $msg],
            ];
        }

        $stats = [
            'pulled' => 0,
            'created' => 0,
            'updated' => 0,
            'removed' => 0,
            'pushed' => 0,
            'linked' => 0,
            'accounts' => 0,
        ];
        $relinkedIds = [];
        $removedIds = [];
        $warnings = [];

        if ($personalApiKey !== '') {
            $this->forgetCache($personalApiKey, $user?->id);
            $endpoint = $this->client->baseUrl($user?->id).'/profiles';
            $cacheKey = 'tebar_profiles_'.sha1($endpoint.'|'.$personalApiKey);
            $res = $this->client->request('GET', '/profiles', $personalApiKey);

            if (! ($res['ok'] ?? false)) {
                $errMsg = $res['error']['message'] ?? 'Gagal terhubung ke API Tebar.';

                return [
                    'ok' => false,
                    'status' => 422,
                    'message' => $errMsg,
                    'stats' => $stats,
                    'relinked_ids' => [],
                    'removed_ids' => [],
                    'warnings' => [],
                    'error' => $res['error'] ?? ['code' => 'sync_failed', 'message' => $errMsg],
                ];
            }

            $rawProfiles = is_array($res['body']['data'] ?? null) ? $res['body']['data'] : [];

            if (Schema::hasTable('workspaces')) {
                $reconciled = $this->reconcileLocalWorkspacesWithRemote($rawProfiles, $personalApiKey, $user);
                $rawProfiles = $reconciled['profiles'];
                $stats['pushed'] = $reconciled['pushed'];
                $stats['linked'] = $reconciled['linked'];
                $relinkedIds = $reconciled['relinked_ids'];
                $warnings = array_merge($warnings, $reconciled['warnings']);
            }

            // Re-cache freshly reconciled rawProfiles before listWorkspaces
            Cache::put($cacheKey, [
                'ok' => true,
                'status' => (int) ($res['status'] ?? 200),
                'body' => ['data' => $rawProfiles],
                'error' => null,
            ], now()->addSeconds(30));

            $pullStats = $this->syncOwnedTebarProfiles($rawProfiles, $user);
            $stats['pulled'] = $pullStats['pulled'];
            $stats['created'] = $pullStats['created'];
            $stats['updated'] = $pullStats['updated'];
            $stats['removed'] = $pullStats['removed'];
            $removedIds = $pullStats['removed_ids'];

            $accountsRes = $this->accountService->listAccounts($personalApiKey, '', true);
            $stats['accounts'] = count($accountsRes['accounts'] ?? []);
        }

        foreach ($sharedOwners as $ownerInfo) {
            $ownerKey = $ownerInfo['api_key'];
            $ownerUser = $ownerInfo['user'];
            $this->forgetCache($ownerKey, $ownerUser?->id);
            $ownerRes = $this->client->request('GET', '/profiles', $ownerKey);
            if ($ownerRes['ok'] ?? false) {
                $ownerProfiles = is_array($ownerRes['body']['data'] ?? null) ? $ownerRes['body']['data'] : [];
                $ownerEndpoint = $this->client->baseUrl($ownerUser?->id).'/profiles';
                Cache::put('tebar_profiles_'.sha1($ownerEndpoint.'|'.$ownerKey), $ownerRes, now()->addSeconds(30));
                $ownerStats = $this->syncOwnedTebarProfiles($ownerProfiles, $ownerUser);
                $stats['pulled'] += $ownerStats['pulled'];
                $stats['created'] += $ownerStats['created'];
                $stats['updated'] += $ownerStats['updated'];
                $stats['removed'] += $ownerStats['removed'];
                $removedIds = array_values(array_unique(array_merge($removedIds, $ownerStats['removed_ids'])));
            }
            $ownerAccRes = $this->accountService->listAccounts($ownerKey, '', true);
            $stats['accounts'] += count($ownerAccRes['accounts'] ?? []);
        }

        $payload = $this->listWorkspaces($overrideKey, false, $user);

        $parts = ["{$stats['pulled']} workspace tersinkron dari API Tebar"];
        if ($stats['created'] > 0) {
            $parts[] = "{$stats['created']} baru";
        }
        if ($stats['updated'] > 0) {
            $parts[] = "{$stats['updated']} diperbarui";
        }
        if ($stats['pushed'] > 0) {
            $parts[] = "{$stats['pushed']} workspace lokal diunggah ke Tebar";
        }
        if ($stats['linked'] > 0) {
            $parts[] = "{$stats['linked']} workspace lokal ditautkan";
        }
        if ($stats['removed'] > 0) {
            $parts[] = "{$stats['removed']} dihapus";
        }
        $parts[] = "{$stats['accounts']} akun terhubung";

        $message = 'Sinkronisasi berhasil: '.implode(', ', $parts).'.';
        if ($warnings !== []) {
            $message .= ' Catatan: '.implode(' ', $warnings);
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => $message,
            'stats' => $stats,
            'relinked_ids' => $relinkedIds,
            'removed_ids' => $removedIds,
            'warnings' => $warnings,
            'payload' => $payload,
            'error' => null,
        ];
    }

    /**
     * Collect distinct workspace owners' Tebar API keys for accessible shared workspaces.
     *
     * @return array<int, array{user: User|null, api_key: string}>
     */
    private function collectAccessibleOwnerKeys(?User $user, string $personalApiKey): array
    {
        if (! Schema::hasTable('workspaces') || ! Schema::hasColumn('workspaces', 'owner_id')) {
            return [];
        }

        $query = $user ? $user->accessibleWorkspacesQuery() : Workspace::query();
        $ownerIds = $query->whereNotNull('owner_id')->pluck('owner_id')->unique()->all();

        $out = [];
        foreach ($ownerIds as $oid) {
            $oid = (int) $oid;
            if ($user && $oid === (int) $user->id) {
                continue;
            }
            $ownerKey = trim((string) (Setting::getValue('tebar.api_key', '', $oid) ?? ''));
            if ($ownerKey === '' || $ownerKey === $personalApiKey) {
                continue;
            }
            $out[$oid] = [
                'user' => User::query()->find($oid),
                'api_key' => $ownerKey,
            ];
        }

        return array_values($out);
    }

    /**
     * Link or push owned local-only workspaces to Tebar API so their IDs align with Tebar profiles.
     *
     * @param  array<int, mixed>  $rawProfiles
     * @return array{
     *   profiles: array<int, mixed>,
     *   pushed: int,
     *   linked: int,
     *   relinked_ids: array<string, string>,
     *   warnings: array<int, string>
     * }
     */
    private function reconcileLocalWorkspacesWithRemote(array $rawProfiles, string $apiKey, ?User $user): array
    {
        $remoteByExternal = [];
        $remoteByName = [];
        foreach ($rawProfiles as $rp) {
            if (! is_array($rp) || empty($rp['id'])) {
                continue;
            }
            $ext = trim((string) ($rp['external_id'] ?? ''));
            $nm = mb_strtolower(trim((string) ($rp['name'] ?? '')));
            if ($ext !== '') {
                $remoteByExternal[$ext] = $rp;
            }
            if ($nm !== '' && ! isset($remoteByName[$nm])) {
                $remoteByName[$nm] = $rp;
            }
        }

        $localQuery = Workspace::query()->where('source', 'local');
        if ($user) {
            $localQuery->where(function ($q) use ($user) {
                $q->where('owner_id', $user->id);
                if ($user->isAdmin()) {
                    $q->orWhereNull('owner_id');
                }
            });
        }
        $localWorkspaces = $localQuery->orderBy('created_at')->get();

        $pushed = 0;
        $linked = 0;
        $relinkedIds = [];
        $warnings = [];

        foreach ($localWorkspaces as $localWs) {
            $localExt = trim((string) ($localWs->external_id ?? ''));
            $localNameKey = mb_strtolower(trim((string) $localWs->name));

            $matched = null;
            if ($localExt !== '' && isset($remoteByExternal[$localExt])) {
                $matched = $remoteByExternal[$localExt];
            } elseif ($localNameKey !== '' && isset($remoteByName[$localNameKey])) {
                $matched = $remoteByName[$localNameKey];
            }

            if ($matched !== null) {
                $remoteId = (string) $matched['id'];
                $this->upsertTebarProfileRecord($matched, $user);
                if ($remoteId !== (string) $localWs->id) {
                    $this->relinkWorkspaceReferences((string) $localWs->id, $remoteId);
                    $relinkedIds[(string) $localWs->id] = $remoteId;
                }
                $linked++;

                continue;
            }

            $payload = ['name' => trim((string) $localWs->name) ?: 'Workspace'];
            if ($localExt !== '') {
                $payload['external_id'] = $localExt;
            }

            $pushRes = $this->client->request('POST', '/profiles', $apiKey, '', $payload);
            if (! ($pushRes['ok'] ?? false)) {
                $warnings[] = "Workspace lokal \"{$localWs->name}\" gagal diunggah: ".($pushRes['error']['message'] ?? 'error API');

                continue;
            }

            $created = is_array($pushRes['body']['data'] ?? null)
                ? $pushRes['body']['data']
                : (is_array($pushRes['body']) ? $pushRes['body'] : []);

            if (empty($created['id'])) {
                $warnings[] = "Workspace lokal \"{$localWs->name}\" diunggah tetapi API tidak mengembalikan ID.";

                continue;
            }

            $remoteId = (string) $created['id'];
            $this->upsertTebarProfileRecord($created, $user);
            if ($remoteId !== (string) $localWs->id) {
                $this->relinkWorkspaceReferences((string) $localWs->id, $remoteId);
                $relinkedIds[(string) $localWs->id] = $remoteId;
            }

            $rawProfiles[] = $created;
            $remoteByName[$localNameKey] = $created;
            if ($localExt !== '') {
                $remoteByExternal[$localExt] = $created;
            }
            $pushed++;
        }

        return [
            'profiles' => $rawProfiles,
            'pushed' => $pushed,
            'linked' => $linked,
            'relinked_ids' => $relinkedIds,
            'warnings' => $warnings,
        ];
    }

    /**
     * Ensure a remote Tebar profile is persisted in `workspaces` table.
     *
     * @param  array<string, mixed>  $item
     * @return array{action: string}
     */
    private function upsertTebarProfileRecord(array $item, ?User $user): array
    {
        $id = (string) $item['id'];
        $name = trim((string) ($item['name'] ?? 'Workspace'));
        $existing = Workspace::query()->find($id);

        if ($existing) {
            if ($existing->owner_id === null && $user !== null) {
                $existing->owner_id = $user->id;
            }
            if ($user === null || $existing->owner_id === null || (int) $existing->owner_id === (int) $user->id) {
                $dirty = $existing->name !== $name
                    || $existing->external_id !== ($item['external_id'] ?? null)
                    || (bool) $existing->is_default !== (bool) ($item['is_default'] ?? false)
                    || $existing->source !== 'tebar';

                $existing->name = $name;
                $existing->external_id = $item['external_id'] ?? null;
                $existing->is_default = (bool) ($item['is_default'] ?? false);
                $existing->source = 'tebar';
                $existing->save();

                return ['action' => $dirty ? 'updated' : 'unchanged'];
            }

            return ['action' => 'unchanged'];
        }

        Workspace::query()->create([
            'id' => $id,
            'owner_id' => $user?->id,
            'name' => $name,
            'external_id' => $item['external_id'] ?? null,
            'is_default' => (bool) ($item['is_default'] ?? false),
            'source' => 'tebar',
        ]);

        return ['action' => 'created'];
    }

    /**
     * Move employees, drafts, and gallery assets from a local workspace ID to the synced Tebar profile ID, then remove the old row.
     */
    private function relinkWorkspaceReferences(string $oldId, string $newId): void
    {
        if ($oldId === '' || $newId === '' || $oldId === $newId) {
            return;
        }

        DB::transaction(function () use ($oldId, $newId) {
            if (Schema::hasTable('workspace_user')) {
                $oldMembers = DB::table('workspace_user')->where('workspace_id', $oldId)->get();
                foreach ($oldMembers as $m) {
                    $already = DB::table('workspace_user')
                        ->where('workspace_id', $newId)
                        ->where('user_id', $m->user_id)
                        ->exists();

                    if (! $already) {
                        DB::table('workspace_user')->insert([
                            'workspace_id' => $newId,
                            'user_id' => $m->user_id,
                            'role' => $m->role ?? 'member',
                            'added_by' => $m->added_by ?? null,
                            'created_at' => $m->created_at ?? now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
                DB::table('workspace_user')->where('workspace_id', $oldId)->delete();
            }

            if (Schema::hasTable('local_drafts') && Schema::hasColumn('local_drafts', 'profile_id')) {
                DB::table('local_drafts')
                    ->where('profile_id', $oldId)
                    ->update(['profile_id' => $newId]);
            }

            if (Schema::hasTable('media_assets') && Schema::hasColumn('media_assets', 'workspace_id')) {
                DB::table('media_assets')
                    ->where('workspace_id', $oldId)
                    ->update(['workspace_id' => $newId]);
            }

            Workspace::query()->where('id', $oldId)->delete();
        });
    }

    /**
     * Sync live Tebar profiles into the `workspaces` table while preserving owner & employee relations.
     *
     * @param  array<int, mixed>  $rawProfiles
     * @return array{pulled: int, created: int, updated: int, removed: int, removed_ids: array<int, string>}
     */
    private function syncOwnedTebarProfiles(array $rawProfiles, ?User $user): array
    {
        $summary = ['pulled' => 0, 'created' => 0, 'updated' => 0, 'removed' => 0, 'removed_ids' => []];
        if (! Schema::hasTable('workspaces')) {
            return $summary;
        }

        $syncedIds = [];
        foreach ($rawProfiles as $item) {
            if (! is_array($item) || empty($item['id'])) {
                continue;
            }
            $id = (string) $item['id'];
            $syncedIds[] = $id;

            $res = $this->upsertTebarProfileRecord($item, $user);
            if ($res['action'] === 'created') {
                $summary['created']++;
            } elseif ($res['action'] === 'updated') {
                $summary['updated']++;
            }
        }

        $summary['pulled'] = count($syncedIds);

        if ($user !== null && $syncedIds !== []) {
            $staleQuery = Workspace::query()
                ->where('owner_id', $user->id)
                ->where('source', 'tebar')
                ->whereNotIn('id', $syncedIds);
            $removedIds = $staleQuery->pluck('id')->map(fn ($id) => (string) $id)->all();
            if ($removedIds !== []) {
                $summary['removed'] = Workspace::query()->whereIn('id', $removedIds)->delete();
                $summary['removed_ids'] = $removedIds;
            }
        }

        return $summary;
    }

    private function forgetCache(string $apiKey, ?int $userId = null): void
    {
        Cache::forget('tebar_profiles_'.sha1($this->client->baseUrl($userId).'/profiles|'.$apiKey));
    }
}
