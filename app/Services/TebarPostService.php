<?php

namespace App\Services;

use App\Http\Controllers\GalleryController;
use App\Models\MediaAsset;
use App\Models\RecurringPostSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class TebarPostService
{
    public function __construct(
        private readonly TebarApiClient $client,
        private readonly TebarAccountService $accountService,
    ) {}

    /**
     * Fetch posts from GET /v1/posts (returns empty list when unconfigured).
     *
     * @return array{
     *   posts: array<int, array<string, mixed>>,
     *   next_cursor: string|null,
     *   source: string,
     *   endpoint: string,
     *   error: array{code: string, message: string}|null,
     *   fetched_at: string,
     *   has_api_key: bool,
     *   profile_id: string|null
     * }
     */
    public function listPosts(
        ?string $overrideKey = null,
        ?string $overrideProfile = null,
        bool $forceRefresh = false,
        int $limit = 50,
        ?string $cursor = null,
        int $page = 1,
        bool $fetchAll = false,
        array $filters = []
    ): array {
        $limit = max(1, min(100, $limit));
        $targetPage = $fetchAll ? 1 : max(1, $page);
        $cleanCursor = (! $fetchAll && $cursor !== null && trim($cursor) !== '') ? trim($cursor) : null;
        $hasActiveFilter = $this->hasActiveFilters($filters);
        $endpoint = $this->client->baseUrl().'/posts';
        $creds = $this->client->resolveEffectiveCredentials($overrideKey, $overrideProfile, $forceRefresh);
        $apiKey = $creds['api_key'];
        $profileId = $creds['profile_id'];
        $fetchedAt = $creds['fetched_at'];

        $authUser = Auth::user();
        if ($authUser instanceof User && ! $authUser->isAdmin()) {
            if ($profileId === '' || ! $authUser->canAccessWorkspaceId($profileId)) {
                return [
                    'posts' => [],
                    'accounts' => [],
                    'page' => 1,
                    'known_pages' => 1,
                    'has_more_pages' => false,
                    'start_row' => 0,
                    'end_row' => 0,
                    'known_total_rows' => 0,
                    'total_label' => '0',
                    'cursor' => null,
                    'next_cursor' => null,
                    'limit' => $fetchAll ? 'all' : $limit,
                    'source' => 'unconfigured',
                    'endpoint' => $endpoint,
                    'error' => null,
                    'fetched_at' => $fetchedAt,
                    'has_api_key' => false,
                    'profile_id' => null,
                ];
            }
        }

        if ($apiKey === '') {
            if ($this->hasLocalSchedules($profileId)) {
                $accountsPayload = $this->accountService->listAccounts($overrideKey, $overrideProfile, $forceRefresh);
                $accountMap = [];
                foreach ($accountsPayload['accounts'] as $acc) {
                    if (! empty($acc['id'])) {
                        $accountMap[$acc['id']] = $acc;
                    }
                }
                $localRows = $this->loadLocalScheduleRows($profileId, $accountMap);
                if ($localRows !== []) {
                    if (! empty($filters['counts_only'])) {
                        return [
                            'ok' => true,
                            'filter_counts' => $this->computeFilterCounts($localRows),
                            'total_rows' => count($localRows),
                        ];
                    }

                    $localAllResult = [
                        'posts' => $localRows,
                        'accounts' => $accountsPayload['accounts'],
                        'source' => 'local',
                        'endpoint' => 'Scheduler Lokal (Aiograpi / GOWA)',
                        'fetched_at' => $fetchedAt,
                        'has_api_key' => false,
                        'profile_id' => $profileId !== '' ? $profileId : null,
                    ];

                    return $this->filterAndPaginatePosts($localAllResult, $filters, $targetPage, $limit, $fetchAll);
                }
            }

            return [
                'posts' => [],
                'accounts' => [],
                'page' => 1,
                'known_pages' => 1,
                'has_more_pages' => false,
                'start_row' => 0,
                'end_row' => 0,
                'known_total_rows' => 0,
                'total_label' => '0',
                'cursor' => null,
                'next_cursor' => null,
                'limit' => $fetchAll ? 'all' : $limit,
                'source' => 'unconfigured',
                'endpoint' => $endpoint,
                'error' => null,
                'fetched_at' => $fetchedAt,
                'has_api_key' => false,
                'profile_id' => $profileId !== '' ? $profileId : null,
            ];
        }

        $hasLocalSchedules = $this->hasLocalSchedules($profileId);
        if ($hasLocalSchedules || $fetchAll || $hasActiveFilter || ! empty($filters['counts_only'])) {
            $allResult = $this->fetchAllPosts($endpoint, $apiKey, $profileId, $overrideKey, $overrideProfile, $forceRefresh, $fetchedAt);
            if ($fetchAll && ! $hasActiveFilter && empty($filters['counts_only'])) {
                return $allResult;
            }

            if (! empty($filters['counts_only'])) {
                return [
                    'ok' => $allResult['source'] !== 'live_error',
                    'filter_counts' => $this->computeFilterCounts($allResult['posts'] ?? []),
                    'total_rows' => count($allResult['posts'] ?? []),
                ];
            }

            return $this->filterAndPaginatePosts($allResult, $filters, $targetPage, $limit, $fetchAll);
        }

        $streamKey = sha1($endpoint.'|'.$apiKey.'|'.$profileId.'|'.$limit);
        $mapCacheKey = 'tebar_posts_map_'.$streamKey;
        if ($forceRefresh) {
            Cache::forget($mapCacheKey);
        }

        $state = Cache::get($mapCacheKey, ['cursors' => [1 => null], 'has_more' => true]);
        if (! is_array($state) || ! is_array($state['cursors'] ?? null)) {
            $state = ['cursors' => [1 => null], 'has_more' => true];
        }

        if ($cleanCursor !== null) {
            $matchedPage = array_search($cleanCursor, $state['cursors'], true);
            if ($matchedPage !== false) {
                $targetPage = (int) $matchedPage;
            } else {
                $state['cursors'][$targetPage] = $cleanCursor;
            }
        }

        // Discover cursors up to targetPage + lookahead window (max 5 total pages initially, +3 ahead as user advances)
        $lookaheadEnd = max(5, $targetPage + 3);
        $cursorErr = null;
        $targetResult = null;

        for ($p = 1; $p <= $lookaheadEnd; $p++) {
            if (! array_key_exists($p, $state['cursors'])) {
                break;
            }
            $cur = $state['cursors'][$p];
            $pageCacheKey = 'tebar_posts_page_'.$streamKey.'_'.md5((string) ($cur ?? ''));
            if ($forceRefresh && $p === $targetPage) {
                Cache::forget($pageCacheKey);
            }

            $pageRes = Cache::remember($pageCacheKey, now()->addSeconds(45), function () use ($apiKey, $profileId, $limit, $cur) {
                $query = ['limit' => $limit, 'sort' => 'newest'];
                if ($cur !== null && $cur !== '') {
                    $query['cursor'] = $cur;
                }

                return $this->client->request('GET', '/posts', $apiKey, $profileId, $query);
            });

            if (! $pageRes['ok']) {
                Cache::forget($pageCacheKey);
                if ($p === $targetPage) {
                    $cursorErr = $pageRes['error'];
                }
                break;
            }

            if ($p === $targetPage) {
                $targetResult = $pageRes;
            }

            $next = $pageRes['body']['next_cursor'] ?? null;
            if (is_string($next) && $next !== '' && ! in_array($next, $state['cursors'], true)) {
                $state['cursors'][$p + 1] = $next;
                $state['has_more'] = true;
            } else {
                $state['has_more'] = false;
                break;
            }
        }

        // Fallback if explicit cursor beyond lookahead was requested directly
        if ($targetResult === null && $cursorErr === null && $cleanCursor !== null) {
            $directCacheKey = 'tebar_posts_page_'.$streamKey.'_'.md5($cleanCursor);
            if ($forceRefresh) {
                Cache::forget($directCacheKey);
            }
            $targetResult = Cache::remember($directCacheKey, now()->addSeconds(45), function () use ($apiKey, $profileId, $limit, $cleanCursor) {
                return $this->client->request('GET', '/posts', $apiKey, $profileId, [
                    'limit' => $limit,
                    'sort' => 'newest',
                    'cursor' => $cleanCursor,
                ]);
            });
            if (! $targetResult['ok']) {
                Cache::forget($directCacheKey);
                $cursorErr = $targetResult['error'];
            }
        }

        // Clamp targetPage back to last available discovered page if requested page > available
        if ($targetResult === null && $cursorErr === null) {
            $lastPage = (int) max(array_keys($state['cursors']));
            $targetPage = $lastPage;
            $lastCur = $state['cursors'][$lastPage];
            $targetResult = Cache::get('tebar_posts_page_'.$streamKey.'_'.md5((string) ($lastCur ?? '')));
        }

        Cache::put($mapCacheKey, $state, now()->addSeconds(45));

        if ($cursorErr !== null || ! is_array($targetResult) || ! ($targetResult['ok'] ?? false)) {
            return [
                'posts' => [],
                'accounts' => [],
                'page' => $targetPage,
                'known_pages' => count($state['cursors']),
                'has_more_pages' => (bool) $state['has_more'],
                'cursor' => $state['cursors'][$targetPage] ?? $cleanCursor,
                'next_cursor' => null,
                'limit' => $limit,
                'source' => 'live_error',
                'endpoint' => $endpoint,
                'error' => $cursorErr ?? ($targetResult['error'] ?? ['code' => 'unknown', 'message' => 'Gagal memuat post.']),
                'fetched_at' => $fetchedAt,
                'has_api_key' => true,
                'profile_id' => $profileId !== '' ? $profileId : null,
            ];
        }

        // Cross-reference avatars and target choices from /v1/accounts
        $accountMap = [];
        $accountsPayload = $this->accountService->listAccounts($overrideKey, $overrideProfile, $forceRefresh);
        foreach ($accountsPayload['accounts'] as $acc) {
            if (! empty($acc['id'])) {
                $accountMap[$acc['id']] = $acc;
            }
        }

        $raw = $targetResult['body']['data'] ?? [];
        $normalized = $this->normalizeList(is_array($raw) ? $raw : [], $accountMap);
        $nextCursor = $targetResult['body']['next_cursor'] ?? null;

        // Calculate accurate row range & known minimum total from cached pages
        $startRow = 1;
        $knownTotalRows = 0;
        $maxPageNum = max(array_keys($state['cursors']));
        for ($p = 1; $p <= $maxPageNum; $p++) {
            $pCur = $state['cursors'][$p] ?? null;
            $cachedPage = Cache::get('tebar_posts_page_'.$streamKey.'_'.md5((string) ($pCur ?? '')));
            if (! is_array($cachedPage) || ! ($cachedPage['ok'] ?? false)) {
                $rowCount = count($normalized);
            } else {
                $pRaw = is_array($cachedPage['body']['data'] ?? null) ? $cachedPage['body']['data'] : [];
                $rowCount = 0;
                foreach ($pRaw as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $tgts = is_array($item['targets'] ?? null) ? $item['targets'] : [];
                    $rowCount += max(1, count($tgts));
                }
            }
            if ($p < $targetPage) {
                $startRow += $rowCount;
            }
            $knownTotalRows += $rowCount;
        }

        $currentCount = count($normalized);
        $effectiveStart = $currentCount > 0 ? $startRow : 0;
        $effectiveEnd = $currentCount > 0 ? ($startRow + $currentCount - 1) : 0;
        $knownTotalRows = max($knownTotalRows, $effectiveEnd);
        $totalLabel = $state['has_more'] ? $knownTotalRows.'+' : (string) $knownTotalRows;

        return [
            'posts' => $normalized,
            'accounts' => $accountsPayload['accounts'],
            'page' => $targetPage,
            'known_pages' => count($state['cursors']),
            'has_more_pages' => (bool) $state['has_more'],
            'start_row' => $effectiveStart,
            'end_row' => $effectiveEnd,
            'known_total_rows' => $knownTotalRows,
            'total_label' => $totalLabel,
            'cursor' => $state['cursors'][$targetPage] ?? $cleanCursor,
            'next_cursor' => is_string($nextCursor) && $nextCursor !== '' ? $nextCursor : null,
            'limit' => $limit,
            'source' => 'live',
            'endpoint' => $endpoint,
            'error' => null,
            'fetched_at' => $fetchedAt,
            'has_api_key' => true,
            'profile_id' => $profileId !== '' ? $profileId : null,
        ];
    }

    /**
     * Walk all cursor pages (limit=100 per call, capped at 50 pages) when the user selects "Semua".
     *
     * @return array<string, mixed>
     */
    private function fetchAllPosts(
        string $endpoint,
        string $apiKey,
        string $profileId,
        ?string $overrideKey,
        ?string $overrideProfile,
        bool $forceRefresh,
        string $fetchedAt
    ): array {
        $allCacheKey = 'tebar_posts_all_'.sha1($endpoint.'|'.$apiKey.'|'.$profileId);
        if ($forceRefresh) {
            Cache::forget($allCacheKey);
        }

        $aggregated = Cache::remember($allCacheKey, now()->addSeconds(45), function () use ($apiKey, $profileId) {
            $rawAll = [];
            $seenCursors = [];
            $cur = null;
            $err = null;

            for ($i = 0; $i < 50; $i++) {
                $query = ['limit' => 100, 'sort' => 'newest'];
                if ($cur !== null && $cur !== '') {
                    $query['cursor'] = $cur;
                }

                $res = $this->client->request('GET', '/posts', $apiKey, $profileId, $query);
                if (! $res['ok']) {
                    $err = $res['error'];
                    break;
                }

                $items = is_array($res['body']['data'] ?? null) ? $res['body']['data'] : [];
                foreach ($items as $it) {
                    if (is_array($it)) {
                        $rawAll[] = $it;
                    }
                }

                $next = $res['body']['next_cursor'] ?? null;
                if (! is_string($next) || $next === '' || isset($seenCursors[$next])) {
                    break;
                }
                $seenCursors[$next] = true;
                $cur = $next;
            }

            return [
                'ok' => $err === null || $rawAll !== [],
                'raw' => $rawAll,
                'error' => $err,
            ];
        });

        if (! ($aggregated['ok'] ?? false)) {
            Cache::forget($allCacheKey);

            return [
                'posts' => [],
                'accounts' => [],
                'page' => 1,
                'known_pages' => 1,
                'has_more_pages' => false,
                'start_row' => 0,
                'end_row' => 0,
                'known_total_rows' => 0,
                'total_label' => '0',
                'cursor' => null,
                'next_cursor' => null,
                'limit' => 'all',
                'source' => 'live_error',
                'endpoint' => $endpoint,
                'error' => $aggregated['error'],
                'fetched_at' => $fetchedAt,
                'has_api_key' => true,
                'profile_id' => $profileId !== '' ? $profileId : null,
            ];
        }

        $accountMap = [];
        $accountsPayload = $this->accountService->listAccounts($overrideKey, $overrideProfile, $forceRefresh);
        foreach ($accountsPayload['accounts'] as $acc) {
            if (! empty($acc['id'])) {
                $accountMap[$acc['id']] = $acc;
            }
        }

        $normalized = $this->normalizeList($aggregated['raw'] ?? [], $accountMap);
        $localRows = $this->loadLocalScheduleRows($profileId, $accountMap);
        if ($localRows !== []) {
            $normalized = array_merge($localRows, $normalized);
            usort($normalized, fn (array $a, array $b) => $b['scheduled_ts'] <=> $a['scheduled_ts']);
        }
        $count = count($normalized);

        return [
            'posts' => $normalized,
            'accounts' => $accountsPayload['accounts'],
            'page' => 1,
            'known_pages' => 1,
            'has_more_pages' => false,
            'start_row' => $count > 0 ? 1 : 0,
            'end_row' => $count,
            'known_total_rows' => $count,
            'total_label' => (string) $count,
            'cursor' => null,
            'next_cursor' => null,
            'limit' => 'all',
            'source' => 'live',
            'endpoint' => $endpoint,
            'error' => null,
            'fetched_at' => $fetchedAt,
            'has_api_key' => true,
            'profile_id' => $profileId !== '' ? $profileId : null,
        ];
    }

    /**
     * Update an unpublished post via PATCH /v1/posts/{id}.
     *
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, status: int, body: array<string, mixed>, error: array{code: string, message: string}|null}
     */
    public function updatePost(string $id, array $data, ?string $overrideKey = null, ?string $overrideProfile = null): array
    {
        if (str_starts_with($id, 'local_sched:')) {
            return $this->updateLocalSchedule($id, $data, $overrideProfile);
        }

        $creds = $this->client->resolveEffectiveCredentials($overrideKey, $overrideProfile);
        if ($creds['api_key'] === '') {
            return [
                'ok' => false,
                'status' => 401,
                'body' => [],
                'error' => ['code' => 'unconfigured', 'message' => 'TEBAR_API_KEY belum dikonfigurasi.'],
            ];
        }

        $payload = [];
        if (array_key_exists('content', $data)) {
            $payload['content'] = (string) $data['content'];
        }
        if (! empty($data['scheduled_at'])) {
            $payload['scheduled_at'] = Carbon::parse((string) $data['scheduled_at'], 'Asia/Jakarta')->toIso8601String();
        }

        $res = $this->client->request('PATCH', '/posts/'.urlencode($id), $creds['api_key'], $creds['profile_id'], $payload);
        if ($res['ok']) {
            $this->forgetPostsCache($creds['api_key'], $creds['profile_id']);
        }

        return $res;
    }

    /**
     * Cancel an unpublished (scheduled/draft) post or specific target account(s) via DELETE /v1/posts/{id}.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>, error: array{code: string, message: string}|null}
     */
    public function cancelPost(string $id, ?string $accountIds = null, ?string $overrideKey = null, ?string $overrideProfile = null): array
    {
        if (str_starts_with($id, 'local_sched:')) {
            return $this->cancelLocalSchedule($id, $accountIds, $overrideProfile);
        }

        $creds = $this->client->resolveEffectiveCredentials($overrideKey, $overrideProfile);
        if ($creds['api_key'] === '') {
            return [
                'ok' => false,
                'status' => 401,
                'body' => [],
                'error' => ['code' => 'unconfigured', 'message' => 'TEBAR_API_KEY belum dikonfigurasi.'],
            ];
        }

        $path = '/posts/'.urlencode($id);
        $cleanAccountIds = trim((string) ($accountIds ?? ''));
        if ($cleanAccountIds !== '') {
            $path .= '?'.http_build_query(['account_ids' => $cleanAccountIds]);
        }

        $res = $this->client->request('DELETE', $path, $creds['api_key'], $creds['profile_id']);
        if ($res['ok']) {
            $this->forgetPostsCache($creds['api_key'], $creds['profile_id']);
        }

        return $res;
    }

    /**
     * Bulk cancel multiple unpublished (scheduled/draft) post rows via DELETE /v1/posts/{id},
     * grouping targets by post_id so multi-platform posts cancel only the selected accounts cleanly.
     *
     * @param  array<int, array{post_id: string, account_id?: string|null}>  $items
     * @return array{
     *   ok: bool,
     *   status: int,
     *   succeeded_count: int,
     *   failed_count: int,
     *   errors: array<int, array{post_id: string, message: string}>,
     *   error: array{code: string, message: string}|null
     * }
     */
    public function bulkCancelPosts(array $items, ?string $overrideKey = null, ?string $overrideProfile = null): array
    {
        $creds = $this->client->resolveEffectiveCredentials($overrideKey, $overrideProfile);

        /** @var array<string, array{whole_post: bool, account_ids: array<int, string>, count: int}> $grouped */
        $grouped = [];
        $hasRemoteTargets = false;
        foreach ($items as $item) {
            $pid = trim((string) ($item['post_id'] ?? ''));
            if ($pid === '') {
                continue;
            }
            if (! str_starts_with($pid, 'local_sched:')) {
                $hasRemoteTargets = true;
            }
            $aid = trim((string) ($item['account_id'] ?? ''));
            if (! isset($grouped[$pid])) {
                $grouped[$pid] = ['whole_post' => false, 'account_ids' => [], 'count' => 0];
            }
            $grouped[$pid]['count']++;
            if ($aid === '') {
                $grouped[$pid]['whole_post'] = true;
            } elseif (! in_array($aid, $grouped[$pid]['account_ids'], true)) {
                $grouped[$pid]['account_ids'][] = $aid;
            }
        }

        if ($grouped === []) {
            return [
                'ok' => false,
                'status' => 422,
                'succeeded_count' => 0,
                'failed_count' => 0,
                'errors' => [],
                'error' => ['code' => 'validation_error', 'message' => 'Tidak ada post valid yang dipilih.'],
            ];
        }

        if ($hasRemoteTargets && $creds['api_key'] === '') {
            return [
                'ok' => false,
                'status' => 401,
                'succeeded_count' => 0,
                'failed_count' => count($items),
                'errors' => [],
                'error' => ['code' => 'unconfigured', 'message' => 'TEBAR_API_KEY belum dikonfigurasi.'],
            ];
        }

        $succeededCount = 0;
        $failedCount = 0;
        $errors = [];

        foreach ($grouped as $postId => $group) {
            if (str_starts_with($postId, 'local_sched:')) {
                $accountIdsStr = (! $group['whole_post'] && $group['account_ids'] !== [])
                    ? implode(',', $group['account_ids'])
                    : null;
                $res = $this->cancelLocalSchedule($postId, $accountIdsStr, $overrideProfile ?: $creds['profile_id']);
            } else {
                $path = '/posts/'.urlencode($postId);
                if (! $group['whole_post'] && $group['account_ids'] !== []) {
                    $path .= '?'.http_build_query(['account_ids' => implode(',', $group['account_ids'])]);
                }

                $res = $this->client->request('DELETE', $path, $creds['api_key'], $creds['profile_id']);
            }

            if ($res['ok']) {
                $succeededCount += $group['count'];
            } else {
                $failedCount += $group['count'];
                $errors[] = [
                    'post_id' => $postId,
                    'message' => (string) ($res['error']['message'] ?? 'Gagal membatalkan post.'),
                ];
            }
        }

        if ($succeededCount > 0 && $creds['api_key'] !== '') {
            $this->forgetPostsCache($creds['api_key'], $creds['profile_id']);
        }

        if ($succeededCount === 0 && $failedCount > 0) {
            return [
                'ok' => false,
                'status' => 422,
                'succeeded_count' => 0,
                'failed_count' => $failedCount,
                'errors' => $errors,
                'error' => [
                    'code' => 'bulk_cancel_failed',
                    'message' => $errors[0]['message'] ?? 'Gagal membatalkan post terpilih.',
                ],
            ];
        }

        return [
            'ok' => true,
            'status' => 200,
            'succeeded_count' => $succeededCount,
            'failed_count' => $failedCount,
            'errors' => $errors,
            'error' => null,
        ];
    }

    /**
     * Bulk reschedule multiple unpublished/scheduled posts with sequential or per-account interval slots.
     *
     * @param  array<string, mixed>  $params
     * @return array{
     *   ok: bool,
     *   status: int,
     *   total_targets: int,
     *   succeeded_count: int,
     *   failed_count: int,
     *   errors: array<int, array{post_id: string, message: string}>,
     *   error: array{code: string, message: string}|null
     * }
     */
    public function bulkSchedulePosts(array $params, ?string $overrideKey = null, ?string $overrideProfile = null): array
    {
        $creds = $this->client->resolveEffectiveCredentials($overrideKey, $overrideProfile);
        $scope = ($params['scope'] ?? 'all_scheduled') === 'selected' ? 'selected' : 'all_scheduled';

        try {
            $startAtWib = Carbon::parse((string) ($params['start_at'] ?? ''), 'Asia/Jakarta');
        } catch (\Throwable) {
            return [
                'ok' => false,
                'status' => 422,
                'total_targets' => 0,
                'succeeded_count' => 0,
                'failed_count' => 0,
                'errors' => [],
                'error' => ['code' => 'validation_error', 'message' => 'Format waktu mulai terbit tidak valid.'],
            ];
        }

        if ($startAtWib->copy()->setTimezone('UTC')->lessThanOrEqualTo(now())) {
            return [
                'ok' => false,
                'status' => 422,
                'total_targets' => 0,
                'succeeded_count' => 0,
                'failed_count' => 0,
                'errors' => [],
                'error' => ['code' => 'validation_error', 'message' => 'Waktu mulai jadwal baru harus lebih lambat dari waktu sekarang.'],
            ];
        }

        $intervalMin = max(1, min(10080, (int) ($params['interval_min'] ?? 1)));
        $intervalMax = max($intervalMin, min(10080, (int) ($params['interval_max'] ?? $intervalMin)));
        $intervalUnit = ($params['interval_unit'] ?? 'hours') === 'minutes' ? 'minutes' : 'hours';
        $distMode = ($params['distribution_mode'] ?? 'sequential') === 'per_account' ? 'per_account' : 'sequential';
        $orderMode = ($params['order_mode'] ?? 'existing') === 'random' ? 'random' : 'existing';

        /** @var array<string, array{post_id: string, account_id: string, scheduled_ts: int}> $uniquePosts */
        $uniquePosts = [];

        if ($scope === 'selected') {
            foreach ((array) ($params['items'] ?? []) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $pid = trim((string) ($item['post_id'] ?? ''));
                if ($pid === '' || isset($uniquePosts[$pid])) {
                    continue;
                }
                $uniquePosts[$pid] = [
                    'post_id' => $pid,
                    'account_id' => trim((string) ($item['account_id'] ?? '')),
                    'scheduled_ts' => (int) ($item['scheduled_ts'] ?? 0),
                ];
            }
        } else {
            $rawFilters = is_array($params['filters'] ?? null) ? $params['filters'] : [];
            $effectiveFilters = [
                'platforms' => array_values(array_filter(array_map('strval', (array) ($rawFilters['platforms'] ?? [])))),
                'accounts' => array_values(array_filter(array_map('strval', (array) ($rawFilters['accounts'] ?? [])))),
                'statuses' => ['scheduled'],
                'schedules' => [],
                'q' => trim((string) ($rawFilters['q'] ?? '')),
                'counts_only' => false,
            ];

            $allPayload = $this->listPosts($overrideKey, $overrideProfile, true, 100, null, 1, true, $effectiveFilters);
            if (($allPayload['source'] ?? '') === 'live_error') {
                return [
                    'ok' => false,
                    'status' => 422,
                    'total_targets' => 0,
                    'succeeded_count' => 0,
                    'failed_count' => 0,
                    'errors' => [],
                    'error' => $allPayload['error'] ?? ['code' => 'fetch_error', 'message' => 'Gagal memuat daftar post terjadwal.'],
                ];
            }

            foreach ((array) ($allPayload['posts'] ?? []) as $row) {
                if (! is_array($row)) {
                    continue;
                }
                if (($row['status'] ?? '') !== 'scheduled') {
                    continue;
                }
                $pid = trim((string) ($row['post_id'] ?? ''));
                if ($pid === '' || isset($uniquePosts[$pid])) {
                    continue;
                }
                $uniquePosts[$pid] = [
                    'post_id' => $pid,
                    'account_id' => trim((string) ($row['account_id'] ?? '')),
                    'scheduled_ts' => (int) ($row['scheduled_ts'] ?? 0),
                ];
            }
        }

        $queue = array_values($uniquePosts);
        if ($queue === []) {
            return [
                'ok' => false,
                'status' => 422,
                'total_targets' => 0,
                'succeeded_count' => 0,
                'failed_count' => 0,
                'errors' => [],
                'error' => ['code' => 'no_targets', 'message' => 'Tidak ada post berstatus Terjadwal untuk dijadwalkan ulang.'],
            ];
        }

        if ($orderMode === 'random') {
            shuffle($queue);
        } else {
            usort($queue, fn (array $a, array $b) => $a['scheduled_ts'] <=> $b['scheduled_ts']);
        }

        $hasRemote = collect($queue)->contains(fn (array $q) => ! str_starts_with($q['post_id'], 'local_sched:'));
        if ($hasRemote && $creds['api_key'] === '') {
            return [
                'ok' => false,
                'status' => 401,
                'total_targets' => count($queue),
                'succeeded_count' => 0,
                'failed_count' => count($queue),
                'errors' => [],
                'error' => ['code' => 'unconfigured', 'message' => 'TEBAR_API_KEY belum dikonfigurasi.'],
            ];
        }

        $multMinutes = $intervalUnit === 'minutes' ? 1 : 60;
        $minStepMins = max(1, $intervalMin * $multMinutes);
        $maxStepMins = max($minStepMins, $intervalMax * $multMinutes);

        /** @var array<string, Carbon> $cursorPerBucket */
        $cursorPerBucket = [];
        $succeededCount = 0;
        $failedCount = 0;
        $errors = [];

        foreach ($queue as $entry) {
            $bucketKey = $distMode === 'per_account'
                ? ($entry['account_id'] !== '' ? $entry['account_id'] : 'default')
                : '__global__';

            if (! isset($cursorPerBucket[$bucketKey])) {
                $slotAt = $startAtWib->copy();
            } else {
                $stepMins = $maxStepMins > $minStepMins
                    ? random_int($minStepMins, $maxStepMins)
                    : $minStepMins;
                $slotAt = $cursorPerBucket[$bucketKey]->copy()->addMinutes($stepMins);
            }
            $cursorPerBucket[$bucketKey] = $slotAt;

            $slotInputWib = $slotAt->format('Y-m-d\TH:i');
            $pid = $entry['post_id'];

            if (str_starts_with($pid, 'local_sched:')) {
                $res = $this->updateLocalSchedule($pid, ['scheduled_at' => $slotInputWib], $overrideProfile);
            } else {
                $res = $this->client->request(
                    'PATCH',
                    '/posts/'.urlencode($pid),
                    $creds['api_key'],
                    $creds['profile_id'],
                    ['scheduled_at' => $slotAt->copy()->toIso8601String()]
                );
            }

            if ($res['ok']) {
                $succeededCount++;
            } else {
                $failedCount++;
                $errors[] = [
                    'post_id' => $pid,
                    'message' => (string) ($res['error']['message'] ?? 'Gagal memperbarui jadwal post.'),
                ];
            }
        }

        if ($succeededCount > 0 && $creds['api_key'] !== '') {
            $this->forgetPostsCache($creds['api_key'], $creds['profile_id']);
        }

        if ($succeededCount === 0 && $failedCount > 0) {
            return [
                'ok' => false,
                'status' => 422,
                'total_targets' => count($queue),
                'succeeded_count' => 0,
                'failed_count' => $failedCount,
                'errors' => $errors,
                'error' => [
                    'code' => 'bulk_schedule_failed',
                    'message' => $errors[0]['message'] ?? 'Gagal menjadwalkan ulang post.',
                ],
            ];
        }

        return [
            'ok' => true,
            'status' => 200,
            'total_targets' => count($queue),
            'succeeded_count' => $succeededCount,
            'failed_count' => $failedCount,
            'errors' => $errors,
            'error' => null,
        ];
    }

    private function forgetPostsCache(string $apiKey, string $profileId): void
    {
        $endpoint = $this->client->baseUrl().'/posts';
        Cache::forget('tebar_posts_all_'.sha1($endpoint.'|'.$apiKey.'|'.$profileId));

        foreach ([10, 25, 50, 100] as $limit) {
            $streamKey = sha1($endpoint.'|'.$apiKey.'|'.$profileId.'|'.$limit);
            $mapKey = 'tebar_posts_map_'.$streamKey;
            $state = Cache::get($mapKey);
            if (is_array($state) && is_array($state['cursors'] ?? null)) {
                foreach ($state['cursors'] as $cur) {
                    Cache::forget('tebar_posts_page_'.$streamKey.'_'.md5((string) ($cur ?? '')));
                }
            }
            Cache::forget('tebar_posts_page_'.$streamKey.'_'.md5(''));
            Cache::forget($mapKey);
        }
    }

    /**
     * Create or duplicate a post via POST /v1/posts with Idempotency-Key.
     * Supports both simple account_ids and rich per-target objects with options/content overrides.
     *
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, status: int, body: array<string, mixed>, error: array{code: string, message: string}|null}
     */
    public function createPost(array $data, ?string $overrideKey = null, ?string $overrideProfile = null): array
    {
        $creds = $this->client->resolveEffectiveCredentials($overrideKey, $overrideProfile);
        if ($creds['api_key'] === '') {
            return [
                'ok' => false,
                'status' => 401,
                'body' => [],
                'error' => ['code' => 'unconfigured', 'message' => 'TEBAR_API_KEY belum dikonfigurasi.'],
            ];
        }

        $targets = [];
        if (! empty($data['targets']) && is_array($data['targets'])) {
            foreach ($data['targets'] as $t) {
                if (! is_array($t) || empty($t['account_id'])) {
                    continue;
                }
                $targetItem = ['account_id' => trim((string) $t['account_id'])];

                if (array_key_exists('content', $t) && $t['content'] !== null && trim((string) $t['content']) !== '') {
                    $targetItem['content'] = trim((string) $t['content']);
                }
                if (! empty($t['options']) && is_array($t['options'])) {
                    $cleanOptions = $this->sanitizeOptions($t['options']);
                    if ($cleanOptions !== []) {
                        $targetItem['options'] = $cleanOptions;
                    }
                }
                $targets[] = $targetItem;
            }
        } else {
            foreach ((array) ($data['account_ids'] ?? []) as $accountId) {
                $id = trim((string) $accountId);
                if ($id !== '') {
                    $targets[] = ['account_id' => $id];
                }
            }
        }

        $payload = [
            'targets' => $targets,
        ];

        $content = trim((string) ($data['content'] ?? ''));
        if ($content !== '') {
            $payload['content'] = $content;
        }

        if (! empty($data['media_ids']) && is_array($data['media_ids'])) {
            $mediaIds = array_values(array_filter(array_map('strval', $data['media_ids'])));
            if ($mediaIds !== []) {
                $payload['media_ids'] = $mediaIds;
            }
        }

        if (! empty($data['media_urls']) && is_array($data['media_urls'])) {
            $mediaUrls = array_values(array_filter(array_map('trim', array_map('strval', $data['media_urls']))));
            if ($mediaUrls !== []) {
                $payload['media_urls'] = $mediaUrls;
            }
        }

        if (! empty($data['scheduled_at'])) {
            $payload['scheduled_at'] = Carbon::parse((string) $data['scheduled_at'], 'Asia/Jakarta')->toIso8601String();
        }

        $res = $this->client->request(
            'POST',
            '/posts',
            $creds['api_key'],
            $creds['profile_id'],
            $payload,
            ['Idempotency-Key' => (string) Str::uuid()]
        );

        if ($res['ok']) {
            $this->forgetPostsCache($creds['api_key'], $creds['profile_id']);
        }

        return $res;
    }

    /**
     * Fetch Pinterest boards for a connected Pinterest account (GET /v1/accounts/{id}/pinterest/boards).
     *
     * @return array{ok: bool, boards: array<int, array<string, mixed>>, error: array{code: string, message: string}|null}
     */
    public function listPinterestBoards(string $accountId, ?string $overrideKey = null, ?string $overrideProfile = null): array
    {
        $creds = $this->client->resolveEffectiveCredentials($overrideKey, $overrideProfile);
        if ($creds['api_key'] === '') {
            return ['ok' => false, 'boards' => [], 'error' => ['code' => 'unconfigured', 'message' => 'TEBAR_API_KEY belum diisi.']];
        }

        $res = $this->client->request('GET', '/accounts/'.urlencode($accountId).'/pinterest/boards', $creds['api_key'], $creds['profile_id']);
        $boards = $res['ok'] && is_array($res['body']['data'] ?? null) ? $res['body']['data'] : [];

        return ['ok' => $res['ok'], 'boards' => $boards, 'error' => $res['error']];
    }

    /**
     * Remove empty string / null / empty array values recursively from platform options.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function sanitizeOptions(array $options): array
    {
        $clean = [];
        foreach ($options as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (is_array($value)) {
                $nested = $this->sanitizeOptions($value);
                if ($nested !== []) {
                    $clean[$key] = $nested;
                }

                continue;
            }
            $clean[$key] = $value;
        }

        return $clean;
    }

    /**
     * Duplicate an existing post via POST /v1/posts.
     *
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, status: int, body: array<string, mixed>, error: array{code: string, message: string}|null}
     */
    public function duplicatePost(array $data, ?string $overrideKey = null, ?string $overrideProfile = null): array
    {
        return $this->createPost($data, $overrideKey, $overrideProfile);
    }

    /**
     * Upload a local media file (raw bytes or stream resource) to POST /v1/media/upload so its id can be attached to media_ids.
     *
     * @param  string|resource  $bytesOrStream
     * @return array{ok: bool, status: int, body: array<string, mixed>, error: array{code: string, message: string}|null}
     */
    public function uploadMedia(string $filename, mixed $bytesOrStream, ?string $overrideKey = null, ?string $overrideProfile = null): array
    {
        $creds = $this->client->resolveEffectiveCredentials($overrideKey, $overrideProfile);
        if ($creds['api_key'] === '') {
            return [
                'ok' => false,
                'status' => 401,
                'body' => [],
                'error' => ['code' => 'unconfigured', 'message' => 'TEBAR_API_KEY belum dikonfigurasi.'],
            ];
        }

        $safeName = basename($filename) ?: 'media';

        return $this->client->uploadBinary('/media/upload', $creds['api_key'], $creds['profile_id'], $bytesOrStream, [
            'name' => $safeName,
        ]);
    }

    /**
     * Normalize raw Tebar /v1/posts records into one UI row per platform target.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, array<string, mixed>>  $accountMap
     * @return array<int, array<string, mixed>>
     */
    public function normalizeList(array $items, array $accountMap = []): array
    {
        $rows = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $targets = is_array($item['targets'] ?? null) ? $item['targets'] : [];
            if ($targets === []) {
                $targets = [[]];
            }

            foreach ($targets as $idx => $target) {
                if (! is_array($target)) {
                    continue;
                }
                $rows[] = $this->normalizeTargetRow($item, $target, (int) $idx, $accountMap);
            }
        }

        usort($rows, fn (array $a, array $b) => $b['scheduled_ts'] <=> $a['scheduled_ts']);

        return $rows;
    }

    /**
     * Build a single per-platform row from a Post and one PostTarget.
     *
     * @param  array<string, mixed>  $post
     * @param  array<string, mixed>  $target
     * @param  array<string, array<string, mixed>>  $accountMap
     * @return array<string, mixed>
     */
    private function normalizeTargetRow(array $post, array $target, int $index, array $accountMap): array
    {
        $postId = (string) ($post['id'] ?? '');
        $targetId = (string) ($target['id'] ?? $index);
        $accountId = (string) ($target['account_id'] ?? '');
        $matchedAccount = $accountMap[$accountId] ?? null;

        $platformKey = strtolower((string) ($target['platform'] ?? ($matchedAccount['platform'] ?? 'threads')));
        $platformInfo = $this->client->platformInfo($platformKey);

        $rawUsername = trim((string) ($target['username'] ?? ($matchedAccount['username'] ?? '')));
        $username = $rawUsername !== ''
            ? (str_starts_with($rawUsername, '@') ? $rawUsername : '@'.$rawUsername)
            : '—';

        $displayName = trim((string) ($target['display_name'] ?? ($matchedAccount['display_name'] ?? '')));
        if ($displayName === '') {
            $displayName = $rawUsername !== '' ? $rawUsername : $platformInfo['label'].' Account';
        }

        $fallbackAvatar = $this->client->buildFallbackAvatar($displayName, $platformKey);
        $avatarUrl = $matchedAccount['avatar_url'] ?? $fallbackAvatar;

        $postStatus = strtolower((string) ($post['status'] ?? 'draft'));
        $targetStatus = strtolower((string) ($target['status'] ?? ''));

        $rowStatus = $this->resolveRowStatus($postStatus, $targetStatus);
        [$statusLabel, $badgeCls, $statusOrder] = $this->mapStatus($rowStatus);
        $isPublished = $rowStatus === 'published';

        $permalink = $isPublished && ! empty($target['permalink']) ? (string) $target['permalink'] : null;

        $scheduleRaw = ! empty($post['scheduled_at'])
            ? (string) $post['scheduled_at']
            : (! empty($target['published_at'])
                ? (string) $target['published_at']
                : (string) ($post['queued_at'] ?? $post['created_at'] ?? ''));

        $scheduleEmptyLabel = $rowStatus === 'draft' ? 'Belum dijadwalkan' : 'Segera / Langsung';
        [$scheduleFormatted, $scheduleRelative, $scheduleTs] = $this->client->formatWib($scheduleRaw, $scheduleEmptyLabel);

        $scheduleInput = '';
        if (! empty($post['scheduled_at'])) {
            try {
                $scheduleInput = Carbon::parse((string) $post['scheduled_at'])->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i');
            } catch (\Throwable) {
                $scheduleInput = '';
            }
        }

        $content = trim((string) ($target['content'] ?? ''));
        if ($content === '') {
            $content = trim((string) ($post['content'] ?? ''));
        }

        $mediaList = is_array($target['media'] ?? null) && $target['media'] !== []
            ? $target['media']
            : (is_array($post['media'] ?? null) ? $post['media'] : []);

        $mediaUrls = [];
        $thumbUrl = null;
        foreach ($mediaList as $m) {
            if (! is_array($m)) {
                continue;
            }
            if (! empty($m['public_url'])) {
                $mediaUrls[] = (string) $m['public_url'];
                if ($thumbUrl === null) {
                    $thumbUrl = (string) ($m['poster_url'] ?? $m['public_url']);
                }
            }
        }

        $postType = strtolower((string) ($post['type'] ?? 'text'));
        $typeLabel = match ($postType) {
            'image' => 'Foto',
            'video' => 'Video',
            'carousel' => 'Carousel',
            default => 'Teks',
        };

        $isScheduled = $rowStatus === 'scheduled' && ! empty($post['scheduled_at']);

        return [
            'id' => $postId.'::'.$targetId,
            'post_id' => $postId,
            'target_id' => $targetId,
            'account_id' => $accountId,
            'account_ids' => $accountId !== '' ? [$accountId] : [],
            'display_name' => $displayName,
            'username' => $username,
            'avatar_url' => $avatarUrl,
            'fallback_avatar' => $fallbackAvatar,
            'platform' => $platformKey,
            'platform_label' => $platformInfo['label'],
            'platform_css' => $platformInfo['css'],
            'content' => $content,
            'type' => $postType,
            'type_label' => $typeLabel,
            'media_count' => count($mediaList),
            'media_urls' => $mediaUrls,
            'thumb_url' => $thumbUrl,
            'status' => $rowStatus,
            'schedule_state' => $isScheduled ? 'scheduled' : 'unscheduled',
            'status_label' => $statusLabel,
            'badge_class' => $badgeCls,
            'status_order' => $statusOrder,
            'is_published' => $isPublished,
            'can_edit' => ! $isPublished && $postStatus !== 'published',
            'can_cancel' => ! $isPublished && $postStatus !== 'published' && in_array($rowStatus, ['scheduled', 'draft'], true),
            'permalink' => $permalink,
            'error_message' => $target['error_message'] ?? null,
            'scheduled_at' => $scheduleRaw,
            'scheduled_at_input' => $scheduleInput,
            'scheduled_at_formatted' => $scheduleFormatted,
            'scheduled_at_relative' => $scheduleRelative,
            'scheduled_ts' => $scheduleTs,
            'created_at' => (string) ($post['created_at'] ?? ''),
        ];
    }

    /**
     * Check whether local Aiograpi / GOWA scheduled posts exist for the current workspace.
     */
    private function hasLocalSchedules(string $profileId): bool
    {
        if (! RecurringPostSchedule::tableReady()) {
            return false;
        }

        return RecurringPostSchedule::query()
            ->accessibleBy(Auth::user(), $profileId !== '' ? $profileId : null)
            ->exists();
    }

    /**
     * Load local Aiograpi / GOWA scheduled posts (RecurringPostSchedule) formatted identically to Tebar post rows.
     *
     * @param  array<string, array<string, mixed>>  $accountMap
     * @return array<int, array<string, mixed>>
     */
    private function loadLocalScheduleRows(string $profileId, array $accountMap): array
    {
        if (! RecurringPostSchedule::tableReady()) {
            return [];
        }

        $schedulesQuery = RecurringPostSchedule::query()
            ->accessibleBy(Auth::user(), $profileId !== '' ? $profileId : null);
        if (\App\Models\RecurringPostRun::tableReady()) {
            $schedulesQuery->with(['runs' => fn ($q) => $q->orderByDesc('executed_at')->orderByDesc('id')]);
        }
        $schedules = $schedulesQuery
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        if ($schedules->isEmpty()) {
            return [];
        }

        $allAssetIds = [];
        foreach ($schedules as $sched) {
            foreach ((array) ($sched->media_asset_ids ?? []) as $mid) {
                $intId = (int) $mid;
                if ($intId > 0) {
                    $allAssetIds[$intId] = $intId;
                }
            }
        }
        $assetsById = $allAssetIds !== []
            ? MediaAsset::query()->whereIn('id', array_values($allAssetIds))->get()->keyBy('id')
            : collect();

        $rows = [];
        foreach ($schedules as $schedule) {
            $targets = is_array($schedule->targets) && $schedule->targets !== [] ? $schedule->targets : [[]];
            foreach ($targets as $idx => $target) {
                if (! is_array($target)) {
                    continue;
                }
                $rows[] = $this->normalizeRecurringScheduleRow($schedule, $target, (int) $idx, $accountMap, $assetsById);
            }
        }

        usort($rows, fn (array $a, array $b) => $b['scheduled_ts'] <=> $a['scheduled_ts']);

        return $rows;
    }

    /**
     * Normalize one target inside a local RecurringPostSchedule into the /posts table row shape.
     *
     * @param  array<string, mixed>  $target
     * @param  array<string, array<string, mixed>>  $accountMap
     * @param  \Illuminate\Support\Collection<int, MediaAsset>  $assetsById
     * @return array<string, mixed>
     */
    private function normalizeRecurringScheduleRow(
        RecurringPostSchedule $schedule,
        array $target,
        int $index,
        array $accountMap,
        mixed $assetsById
    ): array {
        $accountId = trim((string) ($target['account_id'] ?? ''));
        $matchedAccount = $accountMap[$accountId] ?? null;

        $via = strtolower(trim((string) ($target['publish_via'] ?? '')));
        if ($via === '') {
            if (str_starts_with($accountId, 'wa:') || str_starts_with($accountId, 'wa_nl:')) {
                $via = 'gowa';
            } elseif (str_starts_with($accountId, 'ig_priv:') || (($matchedAccount['provider'] ?? '') === 'aiograpi_instagram')) {
                $via = 'aiograpi';
            }
        }

        $platformKey = strtolower(trim((string) ($target['platform'] ?? ($matchedAccount['platform'] ?? ($via === 'gowa' ? 'whatsapp' : 'instagram')))));
        $platformInfo = $this->client->platformInfo($platformKey);

        $rawUsername = trim((string) ($matchedAccount['username'] ?? ($target['username'] ?? '')));
        $username = $rawUsername !== ''
            ? ((str_starts_with($rawUsername, '@') || str_starts_with($rawUsername, '+') || $platformKey === 'whatsapp') ? $rawUsername : '@'.$rawUsername)
            : '—';

        $displayName = trim((string) ($matchedAccount['display_name'] ?? ($target['account_name'] ?? ($target['display_name'] ?? ''))));
        if ($displayName === '') {
            $displayName = $rawUsername !== '' ? $rawUsername : ($accountId !== '' ? $accountId : $platformInfo['label'].' Account');
        }

        $fallbackAvatar = $this->client->buildFallbackAvatar($displayName, $platformKey);
        $avatarUrl = $matchedAccount['avatar_url'] ?? $fallbackAvatar;

        $rowStatus = match ($schedule->status) {
            RecurringPostSchedule::STATUS_COMPLETED => 'published',
            RecurringPostSchedule::STATUS_FAILED => 'failed',
            RecurringPostSchedule::STATUS_CANCELED => 'canceled',
            RecurringPostSchedule::STATUS_PAUSED => 'draft',
            default => 'scheduled',
        };
        [$statusLabel, $badgeCls, $statusOrder] = $this->mapStatus($rowStatus);
        if ($schedule->status === RecurringPostSchedule::STATUS_PAUSED) {
            $statusLabel = 'Dijeda';
            $badgeCls = 'warning';
        }

        $isPublished = $rowStatus === 'published';
        $scheduleMoment = $schedule->next_run_at ?? $schedule->last_run_at ?? $schedule->start_at ?? $schedule->created_at;
        $scheduleRaw = $scheduleMoment ? $scheduleMoment->toIso8601String() : '';
        [$scheduleFormatted, $scheduleRelative, $scheduleTs] = $this->client->formatWib($scheduleRaw, 'Segera / Langsung');

        $scheduleInput = '';
        if ($scheduleMoment) {
            $scheduleInput = $scheduleMoment->copy()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i');
        }

        $content = trim((string) ($target['content'] ?? ''));
        if ($content === '') {
            $content = trim((string) ($schedule->content ?? ''));
        }

        $mediaUrls = array_values(array_filter(array_map('strval', (array) ($schedule->media_urls ?? []))));
        $thumbUrl = $mediaUrls[0] ?? null;
        $mediaCount = count($mediaUrls);
        $hasVideo = false;

        $assetIds = array_values(array_filter(array_map('intval', (array) ($schedule->media_asset_ids ?? []))));
        if ($assetIds !== []) {
            $mediaCount = max($mediaCount, count($assetIds));
            foreach ($assetIds as $aid) {
                $asset = $assetsById->get($aid);
                if (! $asset) {
                    continue;
                }
                if (GalleryController::isVideoAsset($asset)) {
                    $hasVideo = true;
                }
                if ($thumbUrl === null) {
                    $thumbUrl = route('gallery.preview', $asset);
                }
            }
        }

        $postType = 'text';
        if ($mediaCount > 1 && ! $hasVideo) {
            $postType = 'carousel';
        } elseif ($hasVideo) {
            $postType = 'video';
        } elseif ($mediaCount > 0) {
            $postType = 'image';
        }
        $typeLabel = match ($postType) {
            'image' => 'Foto',
            'video' => 'Video',
            'carousel' => 'Carousel',
            default => 'Teks',
        };

        $canModify = in_array($rowStatus, ['scheduled', 'draft'], true);
        $targetKey = $accountId !== '' ? $accountId : (string) $index;
        $permalink = $isPublished
            ? $this->resolveLocalSchedulePermalink($schedule, $target, $accountId, $username, $assetIds, $assetsById)
            : null;

        return [
            'id' => 'local_sched:'.$schedule->id.'::'.$targetKey,
            'post_id' => 'local_sched:'.$schedule->id,
            'target_id' => $targetKey,
            'account_id' => $accountId,
            'account_ids' => $accountId !== '' ? [$accountId] : [],
            'display_name' => $displayName,
            'username' => $username,
            'avatar_url' => $avatarUrl,
            'fallback_avatar' => $fallbackAvatar,
            'platform' => $platformKey,
            'platform_label' => $platformInfo['label'],
            'platform_css' => $platformInfo['css'],
            'publish_via' => $via !== '' ? $via : 'local',
            'publish_via_label' => $via === 'aiograpi' ? 'Aiograpi' : ($via === 'gowa' ? 'GOWA' : 'Lokal'),
            'is_local_schedule' => true,
            'schedule_interval_label' => (int) $schedule->interval_minutes > 0 ? $schedule->intervalHumanLabel() : null,
            'target_options' => is_array($target['options'] ?? null) ? $target['options'] : [],
            'content' => $content,
            'type' => $postType,
            'type_label' => $typeLabel,
            'media_count' => $mediaCount,
            'media_asset_ids' => $assetIds,
            'media_urls' => $mediaUrls,
            'thumb_url' => $thumbUrl,
            'status' => $rowStatus,
            'schedule_state' => $rowStatus === 'scheduled' ? 'scheduled' : 'unscheduled',
            'status_label' => $statusLabel,
            'badge_class' => $badgeCls,
            'status_order' => $statusOrder,
            'is_published' => $isPublished,
            'can_edit' => $canModify,
            'can_cancel' => $canModify,
            'permalink' => $permalink,
            'error_message' => $schedule->last_error,
            'scheduled_at' => $scheduleRaw,
            'scheduled_at_input' => $scheduleInput,
            'scheduled_at_formatted' => $scheduleFormatted,
            'scheduled_at_relative' => $scheduleRelative,
            'scheduled_ts' => $scheduleTs,
            'created_at' => $schedule->created_at ? $schedule->created_at->toIso8601String() : '',
        ];
    }

    /**
     * Resolve published permalink from RecurringPostRun results or MediaAsset usage records.
     *
     * @param  array<string, mixed>  $target
     * @param  array<int, int>  $assetIds
     * @param  \Illuminate\Support\Collection<int, MediaAsset>  $assetsById
     */
    private function resolveLocalSchedulePermalink(
        RecurringPostSchedule $schedule,
        array $target,
        string $accountId,
        string $username,
        array $assetIds,
        mixed $assetsById
    ): ?string {
        $directTargetLink = trim((string) ($target['permalink'] ?? ''));
        if ($directTargetLink !== '') {
            return $directTargetLink;
        }

        $targetsCount = is_array($schedule->targets) ? count($schedule->targets) : 1;
        $cleanHandle = ltrim(strtolower(trim($username)), '@');

        if ($schedule->relationLoaded('runs')) {
            foreach ($schedule->runs as $run) {
                $results = is_array($run->results ?? null) ? $run->results : [];
                $aiResults = is_array($results['aiograpi_results'] ?? null) ? $results['aiograpi_results'] : [];

                foreach ($aiResults as $ar) {
                    if (! is_array($ar)) {
                        continue;
                    }
                    $arAcc = trim((string) ($ar['account_id'] ?? ''));
                    $arUser = ltrim(strtolower(trim((string) ($ar['username'] ?? ''))), '@');
                    $arLink = trim((string) ($ar['permalink'] ?? ''));
                    if ($arLink === '') {
                        continue;
                    }
                    $matchesAccount = ($accountId !== '' && $arAcc === $accountId)
                        || ($cleanHandle !== '' && $cleanHandle !== '—' && $arUser === $cleanHandle)
                        || $targetsCount <= 1;
                    if ($matchesAccount) {
                        return $arLink;
                    }
                }
            }
        }

        foreach ($assetIds as $aid) {
            $asset = $assetsById->get($aid);
            if (! $asset || ! is_array($asset->usages)) {
                continue;
            }
            foreach (array_reverse($asset->usages) as $usage) {
                if (! is_array($usage)) {
                    continue;
                }
                $uLink = trim((string) ($usage['permalink'] ?? ''));
                if ($uLink === '') {
                    continue;
                }
                $uAcc = trim((string) ($usage['account_id'] ?? ''));
                if ($accountId === '' || $uAcc === '' || $uAcc === $accountId) {
                    return $uLink;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, status: int, body: array<string, mixed>, error: array{code: string, message: string}|null}
     */
    private function updateLocalSchedule(string $compositeId, array $data, ?string $overrideProfile = null): array
    {
        if (! RecurringPostSchedule::tableReady()) {
            return ['ok' => false, 'status' => 404, 'body' => [], 'error' => ['code' => 'not_found', 'message' => 'Jadwal lokal tidak ditemukan.']];
        }

        $scheduleId = (int) substr($compositeId, strlen('local_sched:'));
        $creds = $this->client->resolveEffectiveCredentials(null, $overrideProfile);
        $profileId = $creds['profile_id'];

        $schedule = RecurringPostSchedule::query()
            ->accessibleBy(Auth::user(), $profileId !== '' ? $profileId : null)
            ->find($scheduleId);

        if (! $schedule) {
            return ['ok' => false, 'status' => 404, 'body' => [], 'error' => ['code' => 'not_found', 'message' => 'Jadwal lokal tidak ditemukan atau tidak memiliki akses.']];
        }

        if ($schedule->status === RecurringPostSchedule::STATUS_COMPLETED) {
            return ['ok' => false, 'status' => 409, 'body' => [], 'error' => ['code' => 'post_not_editable', 'message' => 'Jadwal yang sudah selesai tidak dapat diedit.']];
        }

        $updates = [];
        $targetAccountId = trim((string) ($data['account_id'] ?? ''));
        if (array_key_exists('content', $data)) {
            $content = trim((string) $data['content']);
            $updates['content'] = $content !== '' ? $content : null;
            if ($content !== '') {
                $updates['title'] = Str::limit($content, 90);
            }

            $targets = is_array($schedule->targets) ? $schedule->targets : [];
            if ($targets !== []) {
                $targetsChanged = false;
                if (count($targets) === 1 && is_array($targets[0]) && array_key_exists('content', $targets[0])) {
                    unset($targets[0]['content']);
                    $targetsChanged = true;
                } elseif (count($targets) > 1 && $targetAccountId !== '') {
                    foreach ($targets as $idx => $tgt) {
                        if (! is_array($tgt)) {
                            continue;
                        }
                        if (trim((string) ($tgt['account_id'] ?? '')) === $targetAccountId) {
                            $targets[$idx]['content'] = $content;
                            $targetsChanged = true;
                        }
                    }
                }
                if ($targetsChanged) {
                    $updates['targets'] = $targets;
                }
            }
        }
        if (! empty($data['scheduled_at'])) {
            $dt = Carbon::parse((string) $data['scheduled_at'], 'Asia/Jakarta')->setTimezone(config('app.timezone', 'UTC'));
            $updates['start_at'] = $dt;
            $updates['next_run_at'] = $dt;
        }

        if ($updates !== []) {
            $schedule->update($updates);
        }

        return [
            'ok' => true,
            'status' => 200,
            'body' => ['data' => ['id' => $compositeId]],
            'error' => null,
        ];
    }

    /**
     * @return array{ok: bool, status: int, body: array<string, mixed>, error: array{code: string, message: string}|null}
     */
    private function cancelLocalSchedule(string $compositeId, ?string $accountIds = null, ?string $overrideProfile = null): array
    {
        if (! RecurringPostSchedule::tableReady()) {
            return ['ok' => false, 'status' => 404, 'body' => [], 'error' => ['code' => 'not_found', 'message' => 'Jadwal lokal tidak ditemukan.']];
        }

        $scheduleId = (int) substr($compositeId, strlen('local_sched:'));
        $creds = $this->client->resolveEffectiveCredentials(null, $overrideProfile);
        $profileId = $creds['profile_id'];

        $schedule = RecurringPostSchedule::query()
            ->accessibleBy(Auth::user(), $profileId !== '' ? $profileId : null)
            ->find($scheduleId);

        if (! $schedule) {
            return ['ok' => false, 'status' => 404, 'body' => [], 'error' => ['code' => 'not_found', 'message' => 'Jadwal lokal tidak ditemukan atau tidak memiliki akses.']];
        }

        $cancelIds = array_values(array_filter(array_map('trim', explode(',', (string) ($accountIds ?? '')))));
        $targets = is_array($schedule->targets) ? $schedule->targets : [];

        if ($cancelIds !== [] && count($targets) > 1) {
            $remaining = array_values(array_filter($targets, function (mixed $t) use ($cancelIds): bool {
                $aid = is_array($t) ? trim((string) ($t['account_id'] ?? '')) : '';

                return $aid === '' || ! in_array($aid, $cancelIds, true);
            }));

            if ($remaining !== []) {
                $schedule->update(['targets' => $remaining]);

                return [
                    'ok' => true,
                    'status' => 200,
                    'body' => ['data' => ['id' => $compositeId, 'status' => 'active']],
                    'error' => null,
                ];
            }
        }

        $schedule->update([
            'status' => RecurringPostSchedule::STATUS_CANCELED,
            'next_run_at' => null,
        ]);

        return [
            'ok' => true,
            'status' => 200,
            'body' => ['data' => ['id' => $compositeId, 'status' => 'canceled']],
            'error' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function hasActiveFilters(array $filters): bool
    {
        return ! empty($filters['platforms'])
            || ! empty($filters['accounts'])
            || ! empty($filters['statuses'])
            || ! empty($filters['schedules'])
            || trim((string) ($filters['q'] ?? '')) !== '';
    }

    /**
     * @param  array<string, mixed>  $allResult
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function filterAndPaginatePosts(array $allResult, array $filters, int $page, int $limit, bool $fetchAll): array
    {
        if (($allResult['source'] ?? '') === 'live_error') {
            return $allResult;
        }

        $platforms = array_values(array_filter(array_map('strval', (array) ($filters['platforms'] ?? []))));
        $accounts = array_values(array_filter(array_map('strval', (array) ($filters['accounts'] ?? []))));
        $statuses = array_values(array_filter(array_map('strval', (array) ($filters['statuses'] ?? []))));
        $schedules = array_values(array_filter(array_map('strval', (array) ($filters['schedules'] ?? []))));
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));

        $allRows = is_array($allResult['posts'] ?? null) ? $allResult['posts'] : [];
        $filtered = array_values(array_filter($allRows, function (array $row) use ($platforms, $accounts, $statuses, $schedules, $search): bool {
            if ($platforms !== [] && ! in_array((string) ($row['platform'] ?? ''), $platforms, true)) {
                return false;
            }
            if ($accounts !== [] && ! in_array((string) ($row['account_id'] ?? ''), $accounts, true)) {
                return false;
            }
            if ($statuses !== [] && ! in_array((string) ($row['status'] ?? ''), $statuses, true)) {
                return false;
            }
            if ($schedules !== [] && ! in_array((string) ($row['schedule_state'] ?? 'unscheduled'), $schedules, true)) {
                return false;
            }
            if ($search !== '') {
                $hay = mb_strtolower(implode(' ', [
                    (string) ($row['display_name'] ?? ''),
                    (string) ($row['username'] ?? ''),
                    (string) ($row['platform_label'] ?? ''),
                    (string) ($row['content'] ?? ''),
                ]));
                if (! str_contains($hay, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $totalFiltered = count($filtered);
        if ($fetchAll) {
            $slice = $filtered;
            $page = 1;
            $totalPages = 1;
            $startRow = $totalFiltered > 0 ? 1 : 0;
            $endRow = $totalFiltered;
        } else {
            $totalPages = max(1, (int) ceil($totalFiltered / $limit));
            $page = min($page, $totalPages);
            $offset = ($page - 1) * $limit;
            $slice = array_slice($filtered, $offset, $limit);
            $startRow = $totalFiltered > 0 ? ($offset + 1) : 0;
            $endRow = $totalFiltered > 0 ? ($offset + count($slice)) : 0;
        }

        return [
            'posts' => $slice,
            'accounts' => $allResult['accounts'] ?? [],
            'page' => $page,
            'known_pages' => $totalPages,
            'has_more_pages' => false,
            'start_row' => $startRow,
            'end_row' => $endRow,
            'known_total_rows' => $totalFiltered,
            'total_label' => (string) $totalFiltered,
            'cursor' => null,
            'next_cursor' => null,
            'limit' => $fetchAll ? 'all' : $limit,
            'filter_counts' => $this->computeFilterCounts($allRows),
            'source' => $allResult['source'] ?? 'live',
            'endpoint' => $allResult['endpoint'] ?? '',
            'error' => null,
            'fetched_at' => $allResult['fetched_at'] ?? '',
            'has_api_key' => (bool) ($allResult['has_api_key'] ?? true),
            'profile_id' => $allResult['profile_id'] ?? null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{
     *   platforms: array<string, int>,
     *   accounts: array<string, int>,
     *   account_meta: array<string, array{key: string, label: string, platform: string, platform_label: string}>,
     *   statuses: array<string, int>,
     *   schedules: array<string, int>
     * }
     */
    private function computeFilterCounts(array $rows): array
    {
        $counts = [
            'platforms' => [],
            'accounts' => [],
            'account_meta' => [],
            'statuses' => [],
            'schedules' => ['scheduled' => 0, 'unscheduled' => 0],
        ];

        foreach ($rows as $row) {
            $plat = (string) ($row['platform'] ?? '');
            if ($plat !== '') {
                $counts['platforms'][$plat] = ($counts['platforms'][$plat] ?? 0) + 1;
            }
            $accId = trim((string) ($row['account_id'] ?? ''));
            if ($accId !== '') {
                $counts['accounts'][$accId] = ($counts['accounts'][$accId] ?? 0) + 1;
                if (! isset($counts['account_meta'][$accId])) {
                    $uname = trim((string) ($row['username'] ?? ''));
                    $dname = trim((string) ($row['display_name'] ?? ''));
                    $platLabel = trim((string) ($row['platform_label'] ?? ''));
                    $namePart = ($uname !== '' && $uname !== '—') ? $uname : $dname;
                    $counts['account_meta'][$accId] = [
                        'key' => $accId,
                        'label' => $namePart !== ''
                            ? ($platLabel !== '' ? "{$namePart} · {$platLabel}" : $namePart)
                            : $accId,
                        'platform' => $plat,
                        'platform_label' => $platLabel,
                    ];
                }
            }
            $st = (string) ($row['status'] ?? '');
            if ($st !== '') {
                $counts['statuses'][$st] = ($counts['statuses'][$st] ?? 0) + 1;
            }
            $sched = (string) ($row['schedule_state'] ?? 'unscheduled');
            $counts['schedules'][$sched] = ($counts['schedules'][$sched] ?? 0) + 1;
        }

        return $counts;
    }

    private function resolveRowStatus(string $postStatus, string $targetStatus): string
    {
        if ($targetStatus === '' || $targetStatus === 'pending') {
            return match ($postStatus) {
                'draft', 'scheduled', 'publishing', 'published', 'failed', 'canceled' => $postStatus,
                default => 'scheduled',
            };
        }

        return $targetStatus;
    }

    /**
     * @return array{0: string, 1: string, 2: int}
     */
    private function mapStatus(string $rawStatus): array
    {
        return match ($rawStatus) {
            'published' => ['Publish', 'connected', 1],
            'scheduled' => ['Terjadwal', 'info', 2],
            'publishing' => ['Diproses', 'warning', 3],
            'draft' => ['Draft', 'offline', 4],
            'partial' => ['Sebagian Terbit', 'warning', 5],
            'failed' => ['Gagal', 'danger', 6],
            'canceled' => ['Dibatalkan', 'offline', 7],
            default => [ucfirst($rawStatus), 'offline', 8],
        };
    }
}
