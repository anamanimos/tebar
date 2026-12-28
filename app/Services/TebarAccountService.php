<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class TebarAccountService
{
    public const PLATFORM_META = TebarApiClient::PLATFORM_META;

    public function __construct(
        private readonly TebarApiClient $client,
    ) {}

    /**
     * Fetch accounts directly from GET /v1/accounts (returns empty list when unconfigured).
     *
     * @return array{
     *   accounts: array<int, array<string, mixed>>,
     *   source: string,
     *   endpoint: string,
     *   error: array{code: string, message: string}|null,
     *   fetched_at: string,
     *   has_api_key: bool,
     *   profile_id: string|null
     * }
     */
    public function listAccounts(?string $overrideKey = null, ?string $overrideProfile = null, bool $forceRefresh = false): array
    {
        $endpoint = $this->client->baseUrl().'/accounts';
        $creds = $this->client->resolveEffectiveCredentials($overrideKey, $overrideProfile, $forceRefresh);
        $apiKey = $creds['api_key'];
        $profileId = $creds['profile_id'];
        $fetchedAt = $creds['fetched_at'];

        $authUser = Auth::user();
        $accessibleWsIds = null;
        if ($authUser instanceof User && ! $authUser->isAdmin()) {
            $accessibleWsIds = $authUser->accessibleWorkspacesQuery()
                ->pluck('workspaces.id')
                ->map(fn ($id) => (string) $id)
                ->all();

            if ($accessibleWsIds === []) {
                return [
                    'accounts' => [],
                    'source' => 'unconfigured',
                    'endpoint' => $endpoint,
                    'error' => null,
                    'fetched_at' => $fetchedAt,
                    'has_api_key' => false,
                    'profile_id' => null,
                ];
            }

            if ($profileId !== '' && ! in_array($profileId, $accessibleWsIds, true)) {
                return [
                    'accounts' => [],
                    'source' => 'unconfigured',
                    'endpoint' => $endpoint,
                    'error' => null,
                    'fetched_at' => $fetchedAt,
                    'has_api_key' => false,
                    'profile_id' => null,
                ];
            }

            if ($profileId === '' && $overrideProfile === null) {
                $profileId = $accessibleWsIds[0];
            }
        }

        if ($apiKey === '') {
            $waAccounts = $this->safeGowaAccounts($profileId, $forceRefresh);
            $merged = $this->safeMergeAiograpiAccounts($waAccounts, $profileId);

            return [
                'accounts' => $merged,
                'source' => $merged !== [] ? 'local' : 'unconfigured',
                'endpoint' => $endpoint,
                'error' => null,
                'fetched_at' => $fetchedAt,
                'has_api_key' => false,
                'profile_id' => $profileId !== '' ? $profileId : null,
            ];
        }

        $cacheKey = 'tebar_accounts_'.sha1($endpoint.'|'.$apiKey.'|'.$profileId);
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        $result = Cache::remember($cacheKey, now()->addSeconds(30), function () use ($apiKey, $profileId) {
            return $this->client->request('GET', '/accounts', $apiKey, $profileId);
        });

        if (! $result['ok']) {
            Cache::forget($cacheKey);
            $waAccounts = $this->safeGowaAccounts($profileId, $forceRefresh);
            $merged = $this->safeMergeAiograpiAccounts($waAccounts, $profileId);

            return [
                'accounts' => $merged,
                'source' => 'live_error',
                'endpoint' => $endpoint,
                'error' => $result['error'],
                'fetched_at' => $fetchedAt,
                'has_api_key' => true,
                'profile_id' => $profileId !== '' ? $profileId : null,
            ];
        }

        $raw = $result['body']['data'] ?? [];
        $tebarAccounts = $this->normalizeList(is_array($raw) ? $raw : []);
        if ($accessibleWsIds !== null) {
            $tebarAccounts = array_values(array_filter(
                $tebarAccounts,
                fn (array $acc) => in_array((string) ($acc['profile_id'] ?? ''), $accessibleWsIds, true)
            ));
        }
        $waAccounts = $this->safeGowaAccounts($profileId, $forceRefresh);
        $merged = $this->safeMergeAiograpiAccounts(array_values(array_merge($waAccounts, $tebarAccounts)), $profileId);
        usort($merged, fn (array $a, array $b) => ($b['connected_ts'] ?? 0) <=> ($a['connected_ts'] ?? 0));

        return [
            'accounts' => $merged,
            'source' => 'live',
            'endpoint' => $endpoint,
            'error' => null,
            'fetched_at' => $fetchedAt,
            'has_api_key' => true,
            'profile_id' => $profileId !== '' ? $profileId : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function safeGowaAccounts(string $profileId, bool $forceRefresh = false): array
    {
        try {
            if ($forceRefresh) {
                $authUser = \Illuminate\Support\Facades\Auth::user();
                Cache::forget('gowa_norm_accounts:'.md5($profileId.'|'.($authUser?->id ?? 'guest')));
            }

            return app(GowaService::class)->listNormalizedAccounts($profileId !== '' ? $profileId : null);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $accounts
     * @return array<int, array<string, mixed>>
     */
    private function safeMergeAiograpiAccounts(array $accounts, string $profileId): array
    {
        try {
            return app(AiograpiService::class)->mergeAccountsWithTebar(
                $accounts,
                $profileId !== '' ? $profileId : null,
                Auth::user()
            );
        } catch (\Throwable) {
            return $accounts;
        }
    }

    /**
     * Normalize raw Tebar /v1/accounts records into UI-ready items.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public function normalizeList(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $platformKey = strtolower((string) ($item['platform'] ?? 'threads'));
            $platformInfo = $this->client->platformInfo($platformKey);

            $rawUsername = trim((string) ($item['username'] ?? ''));
            $username = $rawUsername !== ''
                ? (str_starts_with($rawUsername, '@') ? $rawUsername : '@'.$rawUsername)
                : '—';

            $displayName = trim((string) ($item['display_name'] ?? ''));
            if ($displayName === '') {
                $displayName = $rawUsername !== '' ? $rawUsername : $platformInfo['label'].' Account';
            }

            $planSuspended = (bool) ($item['plan_suspended'] ?? false);
            $rawStatus = strtolower((string) ($item['status'] ?? 'active'));
            [$statusKey, $statusLabel, $badgeCls, $sqCls, $statusOrder] = $this->mapStatus($rawStatus, $planSuspended);

            [$connectedFormatted, $connectedRelative, $connectedTs] = $this->client->formatWib((string) ($item['connected_at'] ?? ''));

            $avatarUrl = $item['avatar_url'] ?? null;
            $fallbackAvatar = $this->client->buildFallbackAvatar($displayName, $platformKey);
            $permissionIssues = is_array($item['permission_issues'] ?? null) ? $item['permission_issues'] : [];

            $normalized[] = [
                'id' => (string) ($item['id'] ?? ''),
                'profile_id' => (string) ($item['profile_id'] ?? ''),
                'display_name' => $displayName,
                'username' => $username,
                'avatar_url' => is_string($avatarUrl) && $avatarUrl !== '' ? $avatarUrl : $fallbackAvatar,
                'fallback_avatar' => $fallbackAvatar,
                'platform' => $platformKey,
                'platform_label' => $platformInfo['label'],
                'platform_css' => $platformInfo['css'],
                'connected_at' => (string) ($item['connected_at'] ?? ''),
                'connected_at_formatted' => $connectedFormatted,
                'connected_at_relative' => $connectedRelative,
                'connected_ts' => $connectedTs,
                'status' => $statusKey,
                'raw_status' => $rawStatus,
                'status_label' => $statusLabel,
                'badge_class' => $badgeCls,
                'square_class' => $sqCls,
                'status_order' => $statusOrder,
                'plan_suspended' => $planSuspended,
                'expired_reason' => $item['expired_reason'] ?? null,
                'permission_issues_count' => count($permissionIssues),
                'followers_count' => $item['followers_count'] ?? null,
            ];
        }

        usort($normalized, fn (array $a, array $b) => $b['connected_ts'] <=> $a['connected_ts']);

        return $normalized;
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string, 4: int}
     */
    private function mapStatus(string $rawStatus, bool $planSuspended): array
    {
        if ($planSuspended) {
            return ['suspended', 'Nonaktif (Paket)', 'warning', 'warn', 3];
        }

        return match ($rawStatus) {
            'active' => ['active', 'Terhubung', 'connected', 'ok', 1],
            'expired' => ['expired', 'Perlu Reauth', 'warning', 'warn', 2],
            'revoked' => ['revoked', 'Terputus', 'offline', 'off', 4],
            default => ['revoked', ucfirst($rawStatus), 'offline', 'off', 5],
        };
    }
}
