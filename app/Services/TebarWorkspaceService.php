<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class TebarWorkspaceService
{
    public function __construct(
        private readonly TebarApiClient $client,
        private readonly TebarAccountService $accountService,
    ) {}

    /**
     * List workspaces from Tebar API (/v1/profiles) when API key is configured,
     * or from local SQLite `workspaces` table when unconfigured.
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
    public function listWorkspaces(?string $overrideKey = null, bool $forceRefresh = false): array
    {
        $endpoint = $this->client->baseUrl().'/profiles';
        $creds = $this->client->resolveCredentials($overrideKey);
        $apiKey = $creds['api_key'];
        $fetchedAt = $creds['fetched_at'];

        if ($apiKey === '') {
            $authUser = Auth::user();
            $localQuery = $authUser instanceof User
                ? $authUser->accessibleWorkspacesQuery()
                : Workspace::query();
            $local = Schema::hasTable('workspaces')
                ? $localQuery
                    ->orderByDesc('is_default')
                    ->orderBy('created_at')
                    ->get()
                : collect();

            $accountsByProfile = $this->groupAccountsByProfile($overrideKey, $forceRefresh);

            $workspaces = $local->map(function (Workspace $ws) use ($accountsByProfile) {
                [$createdFormatted] = $this->client->formatWib($ws->created_at?->toIso8601String());
                $id = (string) $ws->id;
                $linkedAccounts = $accountsByProfile[$id] ?? [];

                return [
                    'id' => $id,
                    'name' => $ws->name,
                    'initial' => mb_strtoupper(mb_substr(trim($ws->name), 0, 1) ?: 'W'),
                    'external_id' => $ws->external_id,
                    'is_default' => (bool) $ws->is_default,
                    'created_at_formatted' => $createdFormatted,
                    'accounts' => $linkedAccounts,
                    'accounts_count' => count($linkedAccounts),
                ];
            })->all();

            return [
                'workspaces' => $workspaces,
                'source' => 'local',
                'endpoint' => $endpoint,
                'error' => null,
                'has_api_key' => false,
                'fetched_at' => $fetchedAt,
            ];
        }

        $cacheKey = 'tebar_profiles_'.sha1($endpoint.'|'.$apiKey);
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        $result = Cache::remember($cacheKey, now()->addSeconds(30), function () use ($apiKey) {
            return $this->client->request('GET', '/profiles', $apiKey);
        });

        if (! $result['ok']) {
            Cache::forget($cacheKey);

            return [
                'workspaces' => [],
                'source' => 'live_error',
                'endpoint' => $endpoint,
                'error' => $result['error'],
                'has_api_key' => true,
                'fetched_at' => $fetchedAt,
            ];
        }

        // Fetch owner-wide accounts (empty profile_id override) to attach accounts per workspace
        $accountsByProfile = $this->groupAccountsByProfile($overrideKey, $forceRefresh);

        $raw = is_array($result['body']['data'] ?? null) ? $result['body']['data'] : [];
        $workspaces = [];

        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $id = (string) ($item['id'] ?? '');
            $name = trim((string) ($item['name'] ?? 'Workspace'));
            [$createdFormatted] = $this->client->formatWib((string) ($item['created_at'] ?? ''));
            $linkedAccounts = $accountsByProfile[$id] ?? [];

            $workspaces[] = [
                'id' => $id,
                'name' => $name,
                'initial' => mb_strtoupper(mb_substr($name, 0, 1) ?: 'W'),
                'external_id' => $item['external_id'] ?? null,
                'is_default' => (bool) ($item['is_default'] ?? false),
                'created_at_formatted' => $createdFormatted,
                'accounts' => $linkedAccounts,
                'accounts_count' => count($linkedAccounts),
            ];
        }

        return [
            'workspaces' => $workspaces,
            'source' => 'live',
            'endpoint' => $endpoint,
            'error' => null,
            'has_api_key' => true,
            'fetched_at' => $fetchedAt,
        ];
    }

    /**
     * Create a new workspace via POST /v1/profiles or local DB.
     *
     * @param  array{name: string, external_id?: string|null}  $data
     * @return array{ok: bool, workspace: array<string, mixed>|null, error: array{code: string, message: string}|null}
     */
    public function createWorkspace(array $data, ?string $overrideKey = null): array
    {
        $creds = $this->client->resolveCredentials($overrideKey);
        $name = trim((string) $data['name']);
        $externalId = trim((string) ($data['external_id'] ?? ''));

        if ($creds['api_key'] === '') {
            $isFirst = Workspace::query()->count() === 0;
            $ws = Workspace::create([
                'name' => $name,
                'external_id' => $externalId !== '' ? $externalId : null,
                'owner_id' => Auth::id(),
                'is_default' => $isFirst,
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
    public function updateWorkspace(string $id, array $data, ?string $overrideKey = null): array
    {
        $creds = $this->client->resolveCredentials($overrideKey);
        $name = trim((string) $data['name']);
        $externalId = trim((string) ($data['external_id'] ?? ''));

        if ($creds['api_key'] === '') {
            $ws = Workspace::query()->find($id);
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
            $this->forgetCache($creds['api_key']);
        }

        return ['ok' => $res['ok'], 'error' => $res['error']];
    }

    /**
     * Delete a workspace via DELETE /v1/profiles/{id} or local DB.
     *
     * @return array{ok: bool, error: array{code: string, message: string}|null}
     */
    public function deleteWorkspace(string $id, ?string $overrideKey = null): array
    {
        $creds = $this->client->resolveCredentials($overrideKey);

        if ($creds['api_key'] === '') {
            Workspace::query()->where('id', $id)->delete();

            return ['ok' => true, 'error' => null];
        }

        $res = $this->client->request('DELETE', '/profiles/'.urlencode($id), $creds['api_key']);
        if ($res['ok']) {
            $this->forgetCache($creds['api_key']);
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
        $creds = $this->client->resolveCredentials($overrideKey);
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

    private function forgetCache(string $apiKey): void
    {
        Cache::forget('tebar_profiles_'.sha1($this->client->baseUrl().'/profiles|'.$apiKey));
    }
}
