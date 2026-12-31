<?php

namespace App\Services;

use App\Models\IgAccountSnapshot;
use App\Models\IgMediaSnapshot;
use App\Models\InstagramConnection;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class IgStatisticsService
{
    public const TZ_WIB = 'Asia/Jakarta';

    public function __construct(
        private readonly AiograpiService $aiograpi,
    ) {}

    /**
     * Synchronize account summary, recent posts, unanswered comments, optional Business insights, and active stories.
     *
     * @return array<string, mixed>
     */
    public function syncConnection(
        InstagramConnection $conn,
        string $range = '30d',
        bool $includeStories = true,
        bool $includeCommentsCheck = true
    ): array {
        if (! IgAccountSnapshot::tableReady() || ! IgMediaSnapshot::tableReady()) {
            throw new RuntimeException('Tabel statistik Instagram belum dimigrasi.');
        }

        if ($conn->status !== 'active') {
            throw new RuntimeException('Akun @'.($conn->username ?: $conn->session_name).' tidak aktif atau sedang dikarantina.');
        }

        if ($conn->cooldown_until && $conn->cooldown_until->isFuture()) {
            throw new RuntimeException('Akun sedang dalam masa jeda hingga '.$conn->cooldown_until->setTimezone(self::TZ_WIB)->format('d M H:i').' WIB.');
        }

        $syncLock = Cache::lock('ig_stats_sync_v1:'.$conn->id, 180);
        if (! $syncLock->get()) {
            throw new RuntimeException('Sinkronisasi akun @'.($conn->username ?: $conn->session_name).' sedang berlangsung. Tunggu sebentar.');
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        try {
            return $this->performSyncConnection($conn, $range, $includeStories, $includeCommentsCheck);
        } finally {
            $syncLock->release();
        }
    }

    /**
     * Execute sequential synchronization steps for an Instagram connection.
     *
     * @return array<string, mixed>
     */
    private function performSyncConnection(
        InstagramConnection $conn,
        string $range,
        bool $includeStories,
        bool $includeCommentsCheck
    ): array {
        $nowWib = Carbon::now(self::TZ_WIB);
        $todayDate = $nowWib->toDateString();

        // 1. Fetch profile metrics (user_info strictly expects numeric user_id; fallback to user_info_by_username / account_info)
        $igUserId = trim((string) $conn->ig_user_id);
        $usernameClean = ltrim(trim((string) $conn->username), '@');
        $userProfile = [];

        if ($igUserId !== '' && ctype_digit($igUserId)) {
            $uRes = $this->callOrHandleRestriction($conn, 'user_info', [], ['user_id' => $igUserId, 'use_cache' => false]);
            if ($uRes['ok'] && is_array($uRes['result'])) {
                $userProfile = $uRes['result'];
            }
        } elseif ($usernameClean !== '') {
            $uRes = $this->callOrHandleRestriction($conn, 'user_info_by_username', [], ['username' => $usernameClean, 'use_cache' => true]);
            if ($uRes['ok'] && is_array($uRes['result'])) {
                $userProfile = $uRes['result'];
                $igUserId = (string) ($userProfile['pk'] ?? $userProfile['id'] ?? $igUserId);
            }
        }

        if ($userProfile === []) {
            $accRes = $this->callOrHandleRestriction($conn, 'account_info');
            if (! $accRes['ok'] || ! is_array($accRes['result'])) {
                throw new RuntimeException($accRes['message'] ?? 'Gagal mengambil informasi akun dari Aiograpi.');
            }
            $accInfo = $accRes['result'];
            $igUserId = (string) ($accInfo['pk'] ?? $accInfo['id'] ?? $igUserId);
            if ($igUserId !== '' && ctype_digit($igUserId)) {
                $uRes = $this->callOrHandleRestriction($conn, 'user_info', [], ['user_id' => $igUserId, 'use_cache' => false]);
                $userProfile = ($uRes['ok'] && is_array($uRes['result'])) ? $uRes['result'] : $accInfo;
            } else {
                $userProfile = $accInfo;
            }
        }

        if ($igUserId === '') {
            $igUserId = (string) ($userProfile['pk'] ?? $userProfile['id'] ?? '');
        }

        $followerCount = (int) ($userProfile['follower_count'] ?? 0);
        $followingCount = (int) ($userProfile['following_count'] ?? 0);
        $mediaCount = (int) ($userProfile['media_count'] ?? 0);
        $isBusinessProfile = (bool) ($userProfile['is_business'] ?? false)
            || in_array((int) ($userProfile['account_type'] ?? 0), [2, 3], true);

        $newUsername = isset($userProfile['username']) ? ltrim(trim((string) $userProfile['username']), '@') : '';
        $newAvatar = trim((string) ($userProfile['profile_pic_url_hd'] ?? $userProfile['profile_pic_url'] ?? ''));
        $newDisplay = trim((string) ($userProfile['full_name'] ?? ''));

        $connUpdates = [];
        if ($igUserId !== '' && $conn->ig_user_id !== $igUserId) {
            $connUpdates['ig_user_id'] = $igUserId;
        }
        if ($newUsername !== '' && $conn->username !== $newUsername) {
            $connUpdates['username'] = $newUsername;
        }
        if ($newDisplay !== '' && $conn->display_name !== $newDisplay) {
            $connUpdates['display_name'] = $newDisplay;
        }
        if ($newAvatar !== '' && $conn->avatar_url !== $newAvatar) {
            $connUpdates['avatar_url'] = $newAvatar;
        }
        if ($connUpdates !== []) {
            $conn->update($connUpdates);
        }

        // 2. Fetch recent posts (`user_medias`, capped at 20 to keep session lock duration short)
        $medias = [];
        if ($igUserId !== '') {
            $mRes = $this->callOrHandleRestriction($conn, 'user_medias', [], [
                'user_id' => $igUserId,
                'amount' => 20,
                'sleep' => 0,
            ]);
            if ($mRes['ok'] && is_array($mRes['result'])) {
                $medias = $mRes['result'];
            }
        }

        $syncedMediaRows = [];
        $nowUtc = Carbon::now();

        foreach ($medias as $m) {
            if (! is_array($m)) {
                continue;
            }
            $pk = trim((string) ($m['pk'] ?? $m['id'] ?? ''));
            if ($pk === '') {
                continue;
            }
            if (str_contains($pk, '_')) {
                $pkOnly = explode('_', $pk)[0];
            } else {
                $pkOnly = $pk;
            }

            $takenAt = $this->parseInstagramTimestamp($m['taken_at'] ?? null);
            $caption = $this->extractMediaCaption($m);
            $thumbUrl = $this->extractMediaThumbnail($m);
            $likeCount = max(0, (int) ($m['like_count'] ?? 0));
            $commentCount = max(0, (int) ($m['comment_count'] ?? 0));
            $viewCount = max(
                0,
                (int) ($m['view_count'] ?? 0),
                (int) ($m['play_count'] ?? 0),
                (int) ($m['ig_play_count'] ?? 0)
            );

            $row = IgMediaSnapshot::query()->updateOrCreate(
                [
                    'instagram_connection_id' => $conn->id,
                    'media_pk' => $pkOnly,
                ],
                [
                    'workspace_id' => $conn->workspace_id,
                    'media_id' => (string) ($m['id'] ?? $pk),
                    'code' => isset($m['code']) ? (string) $m['code'] : null,
                    'media_type' => (int) ($m['media_type'] ?? 1),
                    'product_type' => isset($m['product_type']) ? (string) $m['product_type'] : null,
                    'caption' => $caption,
                    'thumbnail_url' => $thumbUrl,
                    'taken_at' => $takenAt,
                    'like_count' => $likeCount,
                    'comment_count' => $commentCount,
                    'view_count' => $viewCount,
                    'last_synced_at' => $nowUtc,
                ]
            );
            $syncedMediaRows[$pkOnly] = $row;
        }

        // 3. Optional unanswered comments check on up to 2 newest posts that have comments (avoids long session lock queues)
        $unansweredTotal = 0;
        if ($includeCommentsCheck && $syncedMediaRows !== []) {
            $candidates = collect($syncedMediaRows)
                ->filter(fn (IgMediaSnapshot $r) => $r->comment_count > 0)
                ->sortByDesc(fn (IgMediaSnapshot $r) => $r->taken_at?->timestamp ?? 0)
                ->take(2);

            foreach ($candidates as $postRow) {
                $mediaArg = $postRow->media_id ?: $postRow->media_pk;
                $cRes = $this->aiograpi->callMethod('media_comments', $conn->session_name, [], [
                    'media_id' => $mediaArg,
                    'amount' => 10,
                ]);
                if (! $cRes['ok'] || ! is_array($cRes['result'])) {
                    continue;
                }
                $unanswered = $this->countUnansweredComments($cRes['result'], $igUserId);
                $postRow->unanswered_comments = $unanswered;
                $postRow->save();
                $unansweredTotal += $unanswered;
            }
        }

        // 4. Optional Business/Creator Insights (`insights_account` + `insights_media_feed_all`)
        $insightsAvailable = false;
        $insightsError = null;
        $reachTotal = null;
        $impressionsTotal = null;
        $profileViewsTotal = null;
        $bioClicksTotal = null;
        $savesTotal = null;
        $sharesTotal = null;
        $audiencePayload = null;

        $timeFrame = match ($range) {
            '7d' => 'ONE_WEEK',
            '90d', 'custom' => 'THREE_MONTHS',
            default => 'ONE_MONTH',
        };

        $insAccRes = $this->aiograpi->callMethod('insights_account', $conn->session_name, [], [], false);
        if ($insAccRes['ok'] && is_array($insAccRes['result'])) {
            $insightsAvailable = true;
            $isBusinessProfile = true;
            $parsedAccountIns = $this->parseAccountInsightsPayload($insAccRes['result']);
            $reachTotal = $parsedAccountIns['reach'];
            $impressionsTotal = $parsedAccountIns['impressions'];
            $profileViewsTotal = $parsedAccountIns['profile_views'];
            $bioClicksTotal = $parsedAccountIns['bio_link_clicks'];
            $audiencePayload = $parsedAccountIns['audience'];
        } else {
            $errText = (string) ($insAccRes['message'] ?? '');
            if ($this->isNotBusinessError($errText)) {
                $insightsError = 'Khusus akun Bisnis/Kreator';
                $isBusinessProfile = false;
            } elseif ($errText !== '') {
                $insightsError = Str::limit($errText, 220);
            }
        }

        if ($insightsAvailable || $isBusinessProfile) {
            $insFeedRes = $this->aiograpi->callMethod('insights_media_feed_all', $conn->session_name, [], [
                'post_type' => 'ALL',
                'time_frame' => $timeFrame,
                'data_ordering' => 'REACH_COUNT',
                'count' => 20,
            ], false);

            if ($insFeedRes['ok'] && is_array($insFeedRes['result'])) {
                $insightsAvailable = true;
                $parsedFeed = $this->applyMediaFeedInsights($conn, $insFeedRes['result']);
                if ($parsedFeed['saves'] !== null) {
                    $savesTotal = $parsedFeed['saves'];
                }
                if ($parsedFeed['shares'] !== null) {
                    $sharesTotal = $parsedFeed['shares'];
                }
                if ($reachTotal === null && $parsedFeed['reach'] !== null) {
                    $reachTotal = $parsedFeed['reach'];
                }
                if ($impressionsTotal === null && $parsedFeed['impressions'] !== null) {
                    $impressionsTotal = $parsedFeed['impressions'];
                }
                if ($profileViewsTotal === null && $parsedFeed['profile_views'] !== null) {
                    $profileViewsTotal = $parsedFeed['profile_views'];
                }
            } elseif (! $insightsAvailable && ! empty($insFeedRes['message'])) {
                $errText = (string) $insFeedRes['message'];
                if ($this->isNotBusinessError($errText)) {
                    $insightsError = 'Khusus akun Bisnis/Kreator';
                    $isBusinessProfile = false;
                }
            }
        }

        // 5. Recompute outlier scores & engagement rate across synced posts
        $allPosts = IgMediaSnapshot::query()
            ->where('instagram_connection_id', $conn->id)
            ->orderByDesc('taken_at')
            ->get();

        $totalLikes = (int) $allPosts->sum('like_count');
        $totalComments = (int) $allPosts->sum('comment_count');
        $totalViews = (int) $allPosts->sum('view_count');

        if ($allPosts->isNotEmpty()) {
            $avgInteractions = max(1.0, (float) $allPosts->avg(fn (IgMediaSnapshot $p) => $p->totalInteractions()));
            $denomFollowers = max(1, $followerCount);

            foreach ($allPosts as $p) {
                $inter = $p->totalInteractions();
                $outlier = round($inter / $avgInteractions, 2);
                $engRate = round(($inter / $denomFollowers) * 100, 2);
                if (abs((float) $p->outlier_score - $outlier) > 0.01 || abs((float) $p->engagement_rate - $engRate) > 0.01) {
                    $p->outlier_score = $outlier;
                    $p->engagement_rate = $engRate;
                    $p->save();
                }
            }

            if ($unansweredTotal === 0) {
                $unansweredTotal = (int) $allPosts->sum('unanswered_comments');
            }
        }

        $bestHourWib = $this->computeBestHourWib($allPosts);

        // 6. Save today's snapshot row (WIB date)
        $snapshot = IgAccountSnapshot::query()->updateOrCreate(
            [
                'instagram_connection_id' => $conn->id,
                'snapshot_date' => $todayDate,
            ],
            [
                'workspace_id' => $conn->workspace_id,
                'captured_at' => $nowUtc,
                'follower_count' => $followerCount,
                'following_count' => $followingCount,
                'media_count' => max($mediaCount, $allPosts->count()),
                'is_business' => $isBusinessProfile,
                'total_likes' => $totalLikes,
                'total_comments' => $totalComments,
                'total_views' => $totalViews,
                'reach_count' => $reachTotal,
                'impressions_count' => $impressionsTotal,
                'profile_views' => $profileViewsTotal,
                'bio_link_clicks' => $bioClicksTotal,
                'saves_count' => $savesTotal,
                'shares_count' => $sharesTotal,
                'unanswered_comments_count' => $unansweredTotal,
                'best_hour_wib' => $bestHourWib,
                'audience_payload' => $audiencePayload,
                'insights_error' => $insightsAvailable ? null : ($insightsError ?: 'Khusus akun Bisnis/Kreator'),
                'raw_meta' => [
                    'synced_posts_count' => count($syncedMediaRows),
                    'time_frame' => $timeFrame,
                ],
            ]
        );

        // 7. Fetch & cache active Stories if requested
        $stories = [];
        if ($includeStories && $igUserId !== '') {
            $stories = $this->fetchActiveStories($conn, $igUserId, true);
        }

        return [
            'snapshot' => $snapshot,
            'synced_posts' => count($syncedMediaRows),
            'stories' => $stories,
            'is_business' => $isBusinessProfile,
            'insights_available' => $insightsAvailable,
        ];
    }

    /**
     * Build full statistics view/JSON payload for a single Instagram connection.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildDashboardData(?InstagramConnection $conn, array $filters = []): array
    {
        return $this->buildDashboardDataForConnections($conn ? collect([$conn]) : collect(), $filters);
    }

    /**
     * Build unified statistics payload for one or multiple Instagram connections ("Semua akun").
     *
     * @param  Collection<int, InstagramConnection>  $connections
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildDashboardDataForConnections(Collection $connections, array $filters = []): array
    {
        $range = in_array($filters['range'] ?? '30d', ['7d', '30d', '90d', 'custom'], true)
            ? (string) $filters['range']
            : '30d';

        $nowWib = Carbon::now(self::TZ_WIB);
        [$periodStartWib, $periodEndWib] = $this->resolvePeriodWindow($range, $filters['start_date'] ?? null, $filters['end_date'] ?? null, $nowWib);

        $periodDays = max(1, $periodStartWib->diffInDays($periodEndWib) + 1);
        $prevEndWib = $periodStartWib->copy()->subDay()->endOfDay();
        $prevStartWib = $prevEndWib->copy()->subDays($periodDays - 1)->startOfDay();

        $periodLabel = $periodStartWib->translatedFormat('j M').' – '.$periodEndWib->translatedFormat('j M');
        $prevLabel = $prevStartWib->translatedFormat('j M').' – '.$prevEndWib->translatedFormat('j M');

        $rawSort = (string) ($filters['sort'] ?? 'newest');
        $sortBy = in_array($rawSort, ['newest', 'outlier', 'interactions', 'views'], true)
            ? $rawSort
            : 'newest';
        $search = trim((string) ($filters['q'] ?? ''));
        $perPage = (int) ($filters['per_page'] ?? 10);
        if (! in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }
        $page = max(1, (int) ($filters['page'] ?? 1));

        if ($connections->isEmpty() || ! IgAccountSnapshot::tableReady()) {
            return [
                'has_account' => false,
                'has_data' => false,
                'is_all_accounts' => false,
                'range' => $range,
                'start_date' => $periodStartWib->toDateString(),
                'end_date' => $periodEndWib->toDateString(),
                'period_label' => $periodLabel,
                'prev_label' => $prevLabel,
                'summary' => [],
                'insights_banners' => [],
                'chart' => ['labels' => [], 'posts' => [], 'followers' => [], 'dates' => []],
                'posts' => [],
                'posts_pagination' => ['total' => 0, 'page' => 1, 'per_page' => $perPage, 'last_page' => 1],
                'stories' => [],
                'audience' => ['available' => false, 'reason' => 'Pilih atau hubungkan akun Instagram Aiograpi terlebih dahulu.'],
                'last_synced_wib' => null,
            ];
        }

        $isAllMode = $connections->count() > 1;
        $connIds = $connections->pluck('id')->map(fn ($id) => (int) $id)->all();
        $connMap = $connections->keyBy('id');

        $allSnapshotsDesc = IgAccountSnapshot::query()
            ->whereIn('instagram_connection_id', $connIds)
            ->orderByDesc('snapshot_date')
            ->get();

        $latestByConn = $allSnapshotsDesc->unique('instagram_connection_id');
        $latestSnapshot = $latestByConn->sortByDesc(fn (IgAccountSnapshot $s) => $s->captured_at?->timestamp ?? 0)->first();

        $snapshotsInRange = IgAccountSnapshot::query()
            ->whereIn('instagram_connection_id', $connIds)
            ->whereBetween('snapshot_date', [$periodStartWib->toDateString(), $periodEndWib->toDateString()])
            ->orderBy('snapshot_date')
            ->get();

        $prevSnapshotsByConn = IgAccountSnapshot::query()
            ->whereIn('instagram_connection_id', $connIds)
            ->where('snapshot_date', '<', $periodStartWib->toDateString())
            ->orderByDesc('snapshot_date')
            ->get()
            ->unique('instagram_connection_id')
            ->keyBy('instagram_connection_id');

        $periodStartUtc = $periodStartWib->copy()->setTimezone(config('app.timezone', 'UTC'));
        $periodEndUtc = $periodEndWib->copy()->setTimezone(config('app.timezone', 'UTC'));
        $prevStartUtc = $prevStartWib->copy()->setTimezone(config('app.timezone', 'UTC'));
        $prevEndUtc = $prevEndWib->copy()->setTimezone(config('app.timezone', 'UTC'));

        $postsCurrent = IgMediaSnapshot::query()
            ->whereIn('instagram_connection_id', $connIds)
            ->whereBetween('taken_at', [$periodStartUtc, $periodEndUtc])
            ->orderByDesc('taken_at')
            ->get();

        $postsPrev = IgMediaSnapshot::query()
            ->whereIn('instagram_connection_id', $connIds)
            ->whereBetween('taken_at', [$prevStartUtc, $prevEndUtc])
            ->get();

        $allKnownPostsCount = IgMediaSnapshot::query()
            ->whereIn('instagram_connection_id', $connIds)
            ->count();

        $hasData = $latestByConn->isNotEmpty() || $allKnownPostsCount > 0;

        $followerCount = (int) $latestByConn->sum('follower_count');

        $baselineFollowerSum = 0;
        $hasBaselineFollowers = false;
        foreach ($latestByConn as $cidSnap) {
            $cid = (int) $cidSnap->instagram_connection_id;
            $firstInWin = $snapshotsInRange->where('instagram_connection_id', $cid)->first();
            $prevForCid = $prevSnapshotsByConn->get($cid);
            $baseSnap = $firstInWin ?? $prevForCid;
            if ($baseSnap !== null) {
                $baselineFollowerSum += (int) $baseSnap->follower_count;
                $hasBaselineFollowers = true;
            }
        }
        $followerDelta = ($latestByConn->isNotEmpty() && $hasBaselineFollowers)
            ? ($followerCount - $baselineFollowerSum)
            : null;

        $currPostCount = $postsCurrent->count();
        $prevPostCount = $postsPrev->count();

        $currLikes = (int) $postsCurrent->sum('like_count');
        $currComments = (int) $postsCurrent->sum('comment_count');

        $sumNullableSnapshot = static function (Collection $snaps, string $field): ?int {
            $withVal = $snaps->filter(fn ($s) => $s->{$field} !== null);

            return $withVal->isNotEmpty() ? (int) $withVal->sum($field) : null;
        };

        $currSaves = $postsCurrent->whereNotNull('save_count')->isNotEmpty()
            ? (int) $postsCurrent->sum('save_count')
            : $sumNullableSnapshot($latestByConn, 'saves_count');
        $currShares = $postsCurrent->whereNotNull('share_count')->isNotEmpty()
            ? (int) $postsCurrent->sum('share_count')
            : $sumNullableSnapshot($latestByConn, 'shares_count');

        $currInteractions = $currLikes + $currComments + (int) ($currSaves ?? 0) + (int) ($currShares ?? 0);
        $prevInteractions = (int) $postsPrev->sum(fn (IgMediaSnapshot $p) => $p->totalInteractions());

        $currImpressionsFromPosts = $postsCurrent->whereNotNull('impression_count')->isNotEmpty()
            ? (int) $postsCurrent->sum('impression_count')
            : null;
        $currViews = $currImpressionsFromPosts ?? ($sumNullableSnapshot($latestByConn, 'impressions_count') ?? (int) $postsCurrent->sum('view_count'));
        $prevViews = $postsPrev->whereNotNull('impression_count')->isNotEmpty()
            ? (int) $postsPrev->sum('impression_count')
            : (int) $postsPrev->sum('view_count');

        $currReach = $postsCurrent->whereNotNull('reach_count')->isNotEmpty()
            ? (int) $postsCurrent->sum('reach_count')
            : $sumNullableSnapshot($latestByConn, 'reach_count');

        $currProfileViews = $postsCurrent->whereNotNull('profile_view_count')->isNotEmpty()
            ? (int) $postsCurrent->sum('profile_view_count')
            : $sumNullableSnapshot($latestByConn, 'profile_views');

        $currFollowsFromPosts = $postsCurrent->whereNotNull('follow_count')->isNotEmpty()
            ? (int) $postsCurrent->sum('follow_count')
            : null;
        $newFollowersMetric = $currFollowsFromPosts ?? ($followerDelta !== null && $followerDelta > 0 ? $followerDelta : null);

        $currEngRate = ($currPostCount > 0 && $followerCount > 0)
            ? round(($currInteractions / max(1, $currPostCount) / $followerCount) * 100, 2)
            : ($currPostCount > 0 ? round($postsCurrent->avg('engagement_rate'), 2) : 0.0);
        $prevEngRate = ($prevPostCount > 0 && $followerCount > 0)
            ? round(($prevInteractions / max(1, $prevPostCount) / $followerCount) * 100, 2)
            : null;

        $isBusiness = $latestByConn->contains(fn (IgAccountSnapshot $s) => (bool) $s->is_business);
        $hasInsightsNumbers = $isBusiness && ($currReach !== null || $currSaves !== null || $currShares !== null || $latestByConn->contains(fn ($s) => $s->audience_payload !== null));

        // Top banners
        $topPost = $postsCurrent->sortByDesc(fn (IgMediaSnapshot $p) => $p->totalInteractions())->first()
            ?? IgMediaSnapshot::query()->whereIn('instagram_connection_id', $connIds)->orderByDesc('like_count')->first();

        $bestHourWib = $this->computeBestHourWib($postsCurrent->isNotEmpty() ? $postsCurrent : IgMediaSnapshot::query()->whereIn('instagram_connection_id', $connIds)->get())
            ?? $latestSnapshot?->best_hour_wib;

        $unansweredCount = $postsCurrent->isNotEmpty()
            ? (int) $postsCurrent->sum('unanswered_comments')
            : (int) $latestByConn->sum('unanswered_comments_count');

        $viewsDeltaPct = $this->percentChange($currViews, $prevViews);
        $postsDeltaPct = $this->percentChange($currPostCount, $prevPostCount);
        $interDeltaPct = $this->percentChange($currInteractions, $prevInteractions);
        $likesDeltaPct = $this->percentChange($currLikes, (int) $postsPrev->sum('like_count'));
        $commentsDeltaPct = $this->percentChange($currComments, (int) $postsPrev->sum('comment_count'));
        $engDeltaPct = $prevEngRate !== null ? $this->percentChange($currEngRate, $prevEngRate) : null;

        // Chart daily series ("Dampak konten: Post per hari dan jumlah followers")
        $postsByDay = [];
        foreach ($postsCurrent as $post) {
            if (! $post->taken_at) {
                continue;
            }
            $dKey = $post->taken_at->copy()->setTimezone(self::TZ_WIB)->toDateString();
            $postsByDay[$dKey] = ($postsByDay[$dKey] ?? 0) + 1;
        }

        $snapsByDateAndConn = [];
        foreach ($snapshotsInRange as $s) {
            $dStr = substr((string) $s->snapshot_date, 0, 10);
            $snapsByDateAndConn[$dStr][(int) $s->instagram_connection_id] = (int) $s->follower_count;
        }

        $runningFollowersByConn = [];
        foreach ($connIds as $cid) {
            $prevForCid = $prevSnapshotsByConn->get($cid);
            if ($prevForCid !== null) {
                $runningFollowersByConn[$cid] = (int) $prevForCid->follower_count;
            }
        }

        $chartDates = [];
        $chartLabels = [];
        $chartPosts = [];
        $chartFollowers = [];

        $cursor = $periodStartWib->copy()->startOfDay();
        $endCursor = $periodEndWib->copy()->startOfDay();
        while ($cursor->lte($endCursor)) {
            $dStr = $cursor->toDateString();
            if (isset($snapsByDateAndConn[$dStr])) {
                foreach ($snapsByDateAndConn[$dStr] as $cid => $fc) {
                    $runningFollowersByConn[$cid] = $fc;
                }
            }
            $chartDates[] = $dStr;
            $chartLabels[] = $cursor->translatedFormat('j M');
            $chartPosts[] = (int) ($postsByDay[$dStr] ?? 0);
            $chartFollowers[] = $runningFollowersByConn !== [] ? array_sum($runningFollowersByConn) : null;
            $cursor->addDay();
        }

        // Performa per post query (supports search, sort, pagination)
        $postsQuery = IgMediaSnapshot::query()
            ->whereIn('instagram_connection_id', $connIds)
            ->whereBetween('taken_at', [$periodStartUtc, $periodEndUtc]);

        if ($search !== '') {
            $postsQuery->where('caption', 'like', '%'.$search.'%');
        }

        match ($sortBy) {
            'outlier' => $postsQuery->orderByDesc('outlier_score')->orderByDesc('taken_at'),
            'interactions' => $postsQuery->orderByRaw('(like_count + comment_count + COALESCE(save_count, 0) + COALESCE(share_count, 0)) DESC'),
            'views' => $postsQuery->orderByDesc('view_count')->orderByDesc('taken_at'),
            default => $postsQuery->orderByDesc('taken_at'),
        };

        $totalPostsFiltered = (clone $postsQuery)->count();
        $lastPage = max(1, (int) ceil($totalPostsFiltered / $perPage));
        $page = min($page, $lastPage);

        $pagedPosts = $postsQuery
            ->forPage($page, $perPage)
            ->get()
            ->map(function (IgMediaSnapshot $p) use ($connMap): array {
                $ownerConn = $connMap->get($p->instagram_connection_id);
                $ownerUsername = $ownerConn ? ($ownerConn->username ?: $ownerConn->session_name) : 'IG';
                $takenWib = $p->taken_at?->copy()->setTimezone(self::TZ_WIB);
                $viewsVal = $p->impression_count ?? $p->view_count;
                $typeLabel = match (true) {
                    $p->media_type === 8 => 'Carousel',
                    $p->product_type === 'clips' => 'Reels',
                    $p->media_type === 2 => 'Video',
                    default => 'Foto',
                };

                return [
                    'media_pk' => $p->media_pk,
                    'account_handle' => '@'.$ownerUsername,
                    'caption' => trim((string) $p->caption) !== '' ? trim((string) $p->caption) : '(Tanpa caption)',
                    'caption_short' => Str::limit(trim((string) $p->caption) !== '' ? trim((string) $p->caption) : '(Tanpa caption)', 95),
                    'taken_at_wib' => $takenWib ? $takenWib->translatedFormat('j M Y, H.i') : '-',
                    'type_label' => $typeLabel,
                    'thumbnail_proxy' => $p->thumbnail_url
                        ? route('api.dm.avatar', ['u' => $p->thumbnail_url, 'n' => $ownerUsername])
                        : null,
                    'outlier_score' => round((float) $p->outlier_score, 1),
                    'interactions' => $p->totalInteractions(),
                    'likes' => $p->like_count,
                    'comments' => $p->comment_count,
                    'saves' => $p->save_count,
                    'shares' => $p->share_count,
                    'engagement_rate' => round((float) $p->engagement_rate, 2),
                    'views' => $viewsVal,
                    'follow_gain' => $p->follow_count,
                    'unanswered_comments' => $p->unanswered_comments,
                    'permalink' => $p->permalink(),
                ];
            })
            ->values()
            ->all();

        // Active Stories from cache (15 min TTL; populated on Sync)
        $stories = [];
        foreach ($connections as $cItem) {
            if (! $cItem->ig_user_id) {
                continue;
            }
            $cachedStories = Cache::get($this->storiesCacheKey($cItem->id), []);
            if (! is_array($cachedStories)) {
                continue;
            }
            foreach ($cachedStories as $st) {
                if (! is_array($st)) {
                    continue;
                }
                $st['account_id'] = $cItem->id;
                $st['account_handle'] = '@'.($cItem->username ?: $cItem->session_name);
                $stories[] = $st;
            }
        }

        // Audience breakdown
        if ($isAllMode) {
            $audience = [
                'available' => false,
                'reason' => 'Pilih satu akun Instagram spesifik pada dropdown untuk melihat rincian demografi Audiens (Negara, Kota, Umur, Gender).',
            ];
        } else {
            $singleConn = $connections->first();
            $audienceSnap = $latestSnapshot?->audience_payload
                ? $latestSnapshot
                : IgAccountSnapshot::query()
                    ->where('instagram_connection_id', $singleConn->id)
                    ->whereNotNull('audience_payload')
                    ->orderByDesc('snapshot_date')
                    ->first();

            $audience = $audienceSnap?->audience_payload
                ? array_merge(['available' => true], $audienceSnap->audience_payload)
                : [
                    'available' => false,
                    'reason' => $latestSnapshot?->insights_error ?: 'Khusus akun Bisnis/Kreator. Klik Perbarui untuk memeriksa dukungan Insights pada akun ini.',
                ];
        }

        return [
            'has_account' => true,
            'has_data' => $hasData,
            'is_all_accounts' => $isAllMode,
            'is_business' => $isBusiness,
            'has_insights' => $hasInsightsNumbers,
            'range' => $range,
            'start_date' => $periodStartWib->toDateString(),
            'end_date' => $periodEndWib->toDateString(),
            'period_label' => $periodLabel,
            'prev_label' => $prevLabel,
            'sort' => $sortBy,
            'q' => $search,
            'last_synced_wib' => $latestSnapshot?->captured_at?->copy()->setTimezone(self::TZ_WIB)->translatedFormat('j M Y, H.i').' WIB',
            'insights_banners' => [
                'unanswered_comments' => $unansweredCount,
                'best_hour_wib' => $bestHourWib,
                'top_post' => $topPost ? [
                    'caption' => Str::limit(trim((string) $topPost->caption) ?: '(Tanpa caption)', 72),
                    'interactions' => $topPost->totalInteractions(),
                    'permalink' => $topPost->permalink(),
                ] : null,
                'views_delta_pct' => $viewsDeltaPct,
            ],
            'summary' => [
                'posts' => $currPostCount,
                'posts_delta_pct' => $postsDeltaPct,
                'posts_total_all' => max((int) $latestByConn->sum('media_count'), $allKnownPostsCount),
                'followers' => $followerCount,
                'followers_delta' => $followerDelta,
                'views' => $currViews,
                'views_delta_pct' => $viewsDeltaPct,
                'engagement_rate' => $currEngRate,
                'engagement_delta_pct' => $engDeltaPct,
                'reach' => $currReach,
                'interactions' => $currInteractions,
                'interactions_delta_pct' => $interDeltaPct,
                'likes' => $currLikes,
                'likes_delta_pct' => $likesDeltaPct,
                'comments' => $currComments,
                'comments_delta_pct' => $commentsDeltaPct,
                'saves' => $currSaves,
                'shares' => $currShares,
                'profile_clicks' => $currProfileViews,
                'bio_link_clicks' => $sumNullableSnapshot($latestByConn, 'bio_link_clicks'),
                'new_followers' => $newFollowersMetric,
            ],
            'chart' => [
                'dates' => $chartDates,
                'labels' => $chartLabels,
                'posts' => $chartPosts,
                'followers' => $chartFollowers,
                'total_posts' => $currPostCount,
                'latest_followers' => $followerCount,
            ],
            'posts' => $pagedPosts,
            'posts_pagination' => [
                'total' => $totalPostsFiltered,
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => $lastPage,
            ],
            'stories' => $stories,
            'audience' => $audience,
        ];
    }

    /**
     * Fetch active stories for an IG connection (and optionally their viewer counts).
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchActiveStories(InstagramConnection $conn, string $igUserId, bool $forceRefresh = false): array
    {
        $cacheKey = $this->storiesCacheKey($conn->id);
        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);

            return is_array($cached) ? $cached : [];
        }

        $res = $this->aiograpi->callMethod('user_stories', $conn->session_name, [], [
            'user_id' => $igUserId,
            'amount' => 20,
        ], false);

        if (! $res['ok'] || ! is_array($res['result'])) {
            return [];
        }

        $nowWib = Carbon::now(self::TZ_WIB);
        $items = [];

        foreach (array_slice($res['result'], 0, 12) as $idx => $s) {
            if (! is_array($s)) {
                continue;
            }
            $storyPk = trim((string) ($s['pk'] ?? $s['id'] ?? ''));
            if ($storyPk === '') {
                continue;
            }
            if (str_contains($storyPk, '_')) {
                $storyPk = explode('_', $storyPk)[0];
            }

            $takenAt = $this->parseInstagramTimestamp($s['taken_at'] ?? null);
            $expiresAt = $this->parseInstagramTimestamp($s['expiring_at'] ?? null)
                ?? $takenAt?->copy()->addHours(24);

            $remainingLabel = '-';
            if ($expiresAt !== null) {
                $minsLeft = max(0, (int) $nowWib->diffInMinutes($expiresAt->copy()->setTimezone(self::TZ_WIB), false));
                if ($minsLeft >= 60) {
                    $remainingLabel = intdiv($minsLeft, 60).' jam lagi';
                } elseif ($minsLeft > 0) {
                    $remainingLabel = $minsLeft.' mnt lagi';
                } else {
                    $remainingLabel = 'Segera berakhir';
                }
            }

            $thumbRaw = $this->extractMediaThumbnail($s);
            $viewerCount = isset($s['viewer_count']) ? (int) $s['viewer_count'] : null;

            // Fetch story_viewers on first 5 active stories if viewer_count wasn't returned directly
            if ($viewerCount === null && $idx < 5) {
                $vRes = $this->aiograpi->callMethod('story_viewers', $conn->session_name, [], [
                    'story_pk' => $storyPk,
                    'amount' => 50,
                ], false);
                if ($vRes['ok'] && is_array($vRes['result'])) {
                    $viewerCount = count($vRes['result']);
                }
            }

            $items[] = [
                'story_pk' => $storyPk,
                'media_type' => (int) ($s['media_type'] ?? 1),
                'thumbnail_proxy' => $thumbRaw
                    ? route('api.dm.avatar', ['u' => $thumbRaw, 'n' => $conn->username ?: 'ST'])
                    : null,
                'taken_at_wib' => $takenAt?->copy()->setTimezone(self::TZ_WIB)->translatedFormat('j M, H.i').' WIB',
                'remaining_label' => $remainingLabel,
                'viewer_count' => $viewerCount ?? 0,
            ];
        }

        Cache::put($cacheKey, $items, now()->addMinutes(15));

        return $items;
    }

    /**
     * Fetch viewer list for a specific active story (`story_viewers`).
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchStoryViewers(InstagramConnection $conn, string $storyPk): array
    {
        $res = $this->aiograpi->callMethod('story_viewers', $conn->session_name, [], [
            'story_pk' => $storyPk,
            'amount' => 100,
        ], false);

        if (! $res['ok'] || ! is_array($res['result'])) {
            throw new RuntimeException($res['message'] ?? 'Gagal mengambil daftar penonton story.');
        }

        $viewers = [];
        foreach ($res['result'] as $u) {
            if (! is_array($u)) {
                continue;
            }
            $uname = trim((string) ($u['username'] ?? ''));
            $avatar = trim((string) ($u['profile_pic_url'] ?? ''));
            $viewers[] = [
                'pk' => (string) ($u['pk'] ?? $u['id'] ?? ''),
                'username' => $uname !== '' ? '@'.$uname : '-',
                'full_name' => trim((string) ($u['full_name'] ?? '')),
                'avatar_proxy' => $avatar !== '' ? route('api.dm.avatar', ['u' => $avatar, 'n' => $uname ?: 'U']) : null,
            ];
        }

        return $viewers;
    }

    /**
     * Batch scheduled daily/6-hourly snapshot across all active Instagram connections.
     *
     * @return array{processed: int, ok: int, skipped: int, failed: int}
     */
    public function snapshotAllActiveConnections(): array
    {
        if (! InstagramConnection::tableReady() || ! IgAccountSnapshot::tableReady()) {
            return ['processed' => 0, 'ok' => 0, 'skipped' => 0, 'failed' => 0];
        }

        $connections = InstagramConnection::query()
            ->where('status', 'active')
            ->orderBy('id')
            ->get();

        $summary = ['processed' => 0, 'ok' => 0, 'skipped' => 0, 'failed' => 0];

        foreach ($connections as $conn) {
            if ($conn->cooldown_until && $conn->cooldown_until->isFuture()) {
                $summary['skipped']++;

                continue;
            }

            // Skip if already synced within the last 5 hours
            $recent = IgAccountSnapshot::query()
                ->where('instagram_connection_id', $conn->id)
                ->whereDate('snapshot_date', Carbon::now(self::TZ_WIB)->toDateString())
                ->where('captured_at', '>=', now()->subHours(5))
                ->exists();

            if ($recent) {
                $summary['skipped']++;

                continue;
            }

            $summary['processed']++;
            try {
                // Skip slow media_comments calls during background cron snapshots
                $this->syncConnection($conn, '30d', false, false);
                $summary['ok']++;
            } catch (Throwable) {
                $summary['failed']++;
            }
        }

        return $summary;
    }

    /**
     * Execute an Aiograpi method and classify/persist restriction signals cleanly if Instagram blocks the call.
     *
     * @param  array<int, mixed>  $args
     * @param  array<string, mixed>  $kwargs
     * @return array{ok: bool, status_code: int, result: mixed, message: string|null}
     */
    private function callOrHandleRestriction(
        InstagramConnection $conn,
        string $method,
        array $args = [],
        array $kwargs = []
    ): array {
        $res = $this->aiograpi->callMethod($method, $conn->session_name, $args, $kwargs, false);
        if (! $res['ok'] && ! empty($res['message'])) {
            // Note: AiograpiService::callMethod already runs handleDetectedSessionIssue for structured HTTP 401/403 issues;
            // keep local fallback here if only plain message matched.
            $conn->refresh();
            if ($conn->status === 'active') {
                $restriction = AiograpiService::classifyRestriction($res['message']);
                if ($restriction !== null) {
                    $isHardLock = in_array($restriction['type'], ['suspended', 'challenge', 'login'], true);
                    if ($isHardLock) {
                        $conn->status = $restriction['type'] === 'suspended' ? 'suspended' : 'expired';
                    }
                    if (Schema::hasColumn('instagram_connections', 'suspended_reason')) {
                        $conn->suspended_reason = Str::limit((string) $res['message'], 240);
                    }
                    $conn->last_error = $restriction['short'].': '.$restriction['guide'];
                    if (Schema::hasColumn('instagram_connections', 'cooldown_until')) {
                        $conn->cooldown_until = now()->addHours($isHardLock ? 24 : 6);
                    }
                    $conn->save();
                }
            }
        }

        return $res;
    }

    /**
     * @param  array<int, mixed>  $comments
     */
    private function countUnansweredComments(array $comments, string $ownerIgUserId): int
    {
        if ($ownerIgUserId === '') {
            return 0;
        }

        $unanswered = 0;
        foreach ($comments as $c) {
            if (! is_array($c)) {
                continue;
            }
            $authorPk = (string) ($c['user_id'] ?? $c['user']['pk'] ?? $c['user']['id'] ?? '');
            if ($authorPk === $ownerIgUserId) {
                continue;
            }

            $repliedByOwner = false;
            $childComments = $c['preview_child_comments'] ?? $c['child_comments'] ?? [];
            if (is_array($childComments)) {
                foreach ($childComments as $child) {
                    if (! is_array($child)) {
                        continue;
                    }
                    $childAuthor = (string) ($child['user_id'] ?? $child['user']['pk'] ?? $child['user']['id'] ?? '');
                    if ($childAuthor === $ownerIgUserId) {
                        $repliedByOwner = true;
                        break;
                    }
                }
            }

            $childCount = (int) ($c['child_comment_count'] ?? 0);
            if (! $repliedByOwner && $childCount === 0) {
                $unanswered++;
            }
        }

        return $unanswered;
    }

    /**
     * Parse account-level Business insights and audience demographics flexibly.
     *
     * @param  array<string, mixed>  $raw
     * @return array{reach: int|null, impressions: int|null, profile_views: int|null, bio_link_clicks: int|null, audience: array<string, mixed>|null}
     */
    private function parseAccountInsightsPayload(array $raw): array
    {
        $summarySource = $raw['business_manager'] ?? $raw['account_insights_unit'] ?? $raw['summary'] ?? $raw;
        if (! is_array($summarySource)) {
            $summarySource = $raw;
        }

        $reach = $this->findNumericMetric($summarySource, ['reach_count', 'reach', 'accounts_reached']);
        $impressions = $this->findNumericMetric($summarySource, ['impressions_count', 'impressions', 'impression_count', 'views']);
        $profileViews = $this->findNumericMetric($summarySource, ['profile_visits_count', 'profile_views', 'profile_visits']);
        $bioClicks = $this->findNumericMetric($summarySource, ['website_visits_count', 'bio_link_clicks', 'website_clicks']);

        $audienceTab = $raw['audienceTab']
            ?? $raw['audience_tab']
            ?? $raw['followers_unit']
            ?? $raw['audience']
            ?? $raw;

        $audience = is_array($audienceTab) ? $this->extractAudienceBreakdown($audienceTab) : null;

        return [
            'reach' => $reach,
            'impressions' => $impressions,
            'profile_views' => $profileViews,
            'bio_link_clicks' => $bioClicks,
            'audience' => $audience,
        ];
    }

    /**
     * @param  array<string, mixed>  $tab
     * @return array<string, mixed>|null
     */
    private function extractAudienceBreakdown(array $tab): ?array
    {
        $countries = $this->normalizeGraphBars($tab['top_countries_graph'] ?? $tab['countries'] ?? $tab['country'] ?? []);
        $cities = $this->normalizeGraphBars($tab['top_cities_graph'] ?? $tab['cities'] ?? $tab['city'] ?? []);
        $ages = $this->normalizeGraphBars($tab['all_followers_age_graph'] ?? $tab['age_range_graph'] ?? $tab['ages'] ?? $tab['age'] ?? []);
        $gender = $this->normalizeGraphBars($tab['gender_graph'] ?? $tab['gender'] ?? []);

        $followerPct = $this->findNumericMetric($tab, ['follower_percentage', 'followers_pct', 'follower_pct']);
        $nonFollowerPct = $this->findNumericMetric($tab, ['non_follower_percentage', 'non_followers_pct', 'non_follower_pct']);

        if ($countries === [] && $cities === [] && $ages === [] && $gender === [] && $followerPct === null) {
            return null;
        }

        return [
            'follower_pct' => $followerPct !== null ? min(100, max(0, $followerPct)) : null,
            'non_follower_pct' => $nonFollowerPct !== null
                ? min(100, max(0, $nonFollowerPct))
                : ($followerPct !== null ? max(0, 100 - min(100, $followerPct)) : null),
            'countries' => array_slice($countries, 0, 5),
            'cities' => array_slice($cities, 0, 5),
            'ages' => array_slice($ages, 0, 7),
            'genders' => array_slice($gender, 0, 4),
        ];
    }

    /**
     * @return array<int, array{label: string, pct: float}>
     */
    private function normalizeGraphBars(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        // Unwrap {"data_points": [...]} or {"nodes": [...]}
        $rows = $raw['data_points'] ?? $raw['nodes'] ?? $raw['items'] ?? $raw;
        if (! is_array($rows)) {
            return [];
        }

        $parsed = [];
        $total = 0.0;
        foreach ($rows as $key => $entry) {
            if (is_array($entry)) {
                $label = trim((string) ($entry['label'] ?? $entry['name'] ?? $entry['x'] ?? $key));
                $val = (float) ($entry['value'] ?? $entry['y'] ?? $entry['percentage'] ?? $entry['count'] ?? 0);
            } elseif (is_numeric($entry) && is_string($key)) {
                $label = trim($key);
                $val = (float) $entry;
            } else {
                continue;
            }
            if ($label === '' || $val <= 0) {
                continue;
            }
            $total += $val;
            $parsed[] = ['label' => $label, 'raw' => $val];
        }

        if ($parsed === []) {
            return [];
        }

        // If values look like raw counts (> 100 sum), convert to percentage
        $convertPct = $total > 105.0;
        $out = [];
        foreach ($parsed as $item) {
            $pct = $convertPct ? round(($item['raw'] / max(1.0, $total)) * 100, 1) : round($item['raw'], 1);
            $out[] = ['label' => $item['label'], 'pct' => $pct];
        }

        usort($out, fn ($a, $b) => $b['pct'] <=> $a['pct']);

        return $out;
    }

    /**
     * Apply per-post insights returned by `insights_media_feed_all` onto local `ig_media_snapshots`.
     *
     * @param  array<int, mixed>  $items
     * @return array{reach: int|null, impressions: int|null, saves: int|null, shares: int|null, profile_views: int|null}
     */
    private function applyMediaFeedInsights(InstagramConnection $conn, array $items): array
    {
        $sumReach = 0;
        $sumImpr = 0;
        $sumSaves = 0;
        $sumShares = 0;
        $sumProfile = 0;
        $hasReach = false;
        $hasImpr = false;
        $hasSaves = false;
        $hasShares = false;
        $hasProfile = false;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $rawId = trim((string) ($item['instagram_media_id'] ?? $item['pk'] ?? $item['id'] ?? ''));
            if ($rawId === '') {
                continue;
            }
            $pkOnly = str_contains($rawId, '_') ? explode('_', $rawId)[0] : $rawId;

            $inline = $item['inline_insights_node'] ?? $item['metrics'] ?? $item;
            if (! is_array($inline)) {
                $inline = $item;
            }

            $metrics = $inline['metrics'] ?? $inline;
            $reach = $this->findNumericMetric($metrics, ['REACH_COUNT', 'reach_count', 'reach']);
            $impr = $this->findNumericMetric($metrics, ['IMPRESSION_COUNT', 'impression_count', 'impressions', 'VIDEO_VIEW_COUNT']);
            $save = $this->findNumericMetric($metrics, ['SAVE_COUNT', 'save_count', 'saves']);
            $share = $this->findNumericMetric($metrics, ['SHARE_COUNT', 'share_count', 'shares']);
            $follow = $this->findNumericMetric($metrics, ['FOLLOW', 'follow_count', 'follows']);
            $profile = $this->findNumericMetric($metrics, ['PROFILE_VIEW', 'profile_view_count', 'profile_views', 'profile_visits']);

            if ($reach !== null) {
                $sumReach += $reach;
                $hasReach = true;
            }
            if ($impr !== null) {
                $sumImpr += $impr;
                $hasImpr = true;
            }
            if ($save !== null) {
                $sumSaves += $save;
                $hasSaves = true;
            }
            if ($share !== null) {
                $sumShares += $share;
                $hasShares = true;
            }
            if ($profile !== null) {
                $sumProfile += $profile;
                $hasProfile = true;
            }

            $post = IgMediaSnapshot::query()
                ->where('instagram_connection_id', $conn->id)
                ->where('media_pk', $pkOnly)
                ->first();

            if ($post !== null) {
                if ($reach !== null) {
                    $post->reach_count = $reach;
                }
                if ($impr !== null) {
                    $post->impression_count = $impr;
                }
                if ($save !== null) {
                    $post->save_count = $save;
                }
                if ($share !== null) {
                    $post->share_count = $share;
                }
                if ($follow !== null) {
                    $post->follow_count = $follow;
                }
                if ($profile !== null) {
                    $post->profile_view_count = $profile;
                }
                $post->save();
            }
        }

        return [
            'reach' => $hasReach ? $sumReach : null,
            'impressions' => $hasImpr ? $sumImpr : null,
            'saves' => $hasSaves ? $sumSaves : null,
            'shares' => $hasShares ? $sumShares : null,
            'profile_views' => $hasProfile ? $sumProfile : null,
        ];
    }

    /**
     * Search a nested array for the first matching numeric key.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $keys
     */
    private function findNumericMetric(array $data, array $keys): ?int
    {
        foreach ($keys as $k) {
            if (array_key_exists($k, $data) && is_numeric($data[$k])) {
                return max(0, (int) $data[$k]);
            }
            if (isset($data[$k]) && is_array($data[$k]) && isset($data[$k]['value']) && is_numeric($data[$k]['value'])) {
                return max(0, (int) $data[$k]['value']);
            }
        }

        foreach ($data as $val) {
            if (is_array($val)) {
                $found = $this->findNumericMetric($val, $keys);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, IgMediaSnapshot>  $posts
     */
    private function computeBestHourWib(Collection $posts): ?string
    {
        if ($posts->isEmpty()) {
            return null;
        }

        $buckets = [];
        foreach ($posts as $post) {
            if (! $post->taken_at) {
                continue;
            }
            $hour = (int) $post->taken_at->copy()->setTimezone(self::TZ_WIB)->format('G');
            $startSlot = intdiv($hour, 2) * 2;
            $buckets[$startSlot]['sum'] = ($buckets[$startSlot]['sum'] ?? 0) + $post->totalInteractions();
            $buckets[$startSlot]['cnt'] = ($buckets[$startSlot]['cnt'] ?? 0) + 1;
        }

        if ($buckets === []) {
            return null;
        }

        $bestSlot = null;
        $bestAvg = -1.0;
        foreach ($buckets as $slot => $stats) {
            $avg = $stats['sum'] / max(1, $stats['cnt']);
            if ($avg > $bestAvg) {
                $bestAvg = $avg;
                $bestSlot = $slot;
            }
        }

        if ($bestSlot === null) {
            return null;
        }

        $endSlot = ($bestSlot + 2) % 24;

        return sprintf('%02d.00–%02d.00 WIB', $bestSlot, $endSlot === 0 ? 24 : $endSlot);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolvePeriodWindow(string $range, mixed $startRaw, mixed $endRaw, Carbon $nowWib): array
    {
        if ($range === 'custom' && is_string($startRaw) && is_string($endRaw) && $startRaw !== '' && $endRaw !== '') {
            try {
                $s = Carbon::parse($startRaw, self::TZ_WIB)->startOfDay();
                $e = Carbon::parse($endRaw, self::TZ_WIB)->endOfDay();
                if ($e->lt($s)) {
                    [$s, $e] = [$e->startOfDay(), $s->endOfDay()];
                }

                return [$s, $e];
            } catch (Throwable) {
                // fallback to 30d
            }
        }

        $days = match ($range) {
            '7d' => 6,
            '90d' => 89,
            default => 29,
        };

        return [
            $nowWib->copy()->subDays($days)->startOfDay(),
            $nowWib->copy()->endOfDay(),
        ];
    }

    private function percentChange(float|int|null $current, float|int|null $previous): ?float
    {
        if ($current === null || $previous === null || (float) $previous <= 0.0) {
            return null;
        }

        return round((((float) $current - (float) $previous) / (float) $previous) * 100, 1);
    }

    private function isNotBusinessError(string $message): bool
    {
        $lower = strtolower($message);

        return str_contains($lower, 'not business')
            || str_contains($lower, 'not_business')
            || str_contains($lower, 'business account')
            || str_contains($lower, 'creator account');
    }

    private function parseInstagramTimestamp(mixed $raw): ?CarbonInterface
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        try {
            if (is_numeric($raw)) {
                return Carbon::createFromTimestamp((int) $raw, config('app.timezone', 'UTC'));
            }

            return Carbon::parse((string) $raw)->setTimezone(config('app.timezone', 'UTC'));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $m
     */
    private function extractMediaCaption(array $m): ?string
    {
        $txt = $m['caption_text'] ?? null;
        if (is_string($txt) && trim($txt) !== '') {
            return trim($txt);
        }
        if (isset($m['caption']) && is_array($m['caption']) && is_string($m['caption']['text'] ?? null)) {
            return trim((string) $m['caption']['text']);
        }
        if (is_string($m['caption'] ?? null)) {
            return trim((string) $m['caption']);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $m
     */
    private function extractMediaThumbnail(array $m): ?string
    {
        if (is_string($m['thumbnail_url'] ?? null) && trim((string) $m['thumbnail_url']) !== '') {
            return trim((string) $m['thumbnail_url']);
        }
        $candidates = $m['image_versions2']['candidates'] ?? null;
        if (is_array($candidates) && isset($candidates[0]['url']) && is_string($candidates[0]['url'])) {
            return trim((string) $candidates[0]['url']);
        }
        $resources = $m['resources'] ?? null;
        if (is_array($resources) && isset($resources[0]) && is_array($resources[0])) {
            $first = $resources[0];
            if (is_string($first['thumbnail_url'] ?? null) && trim((string) $first['thumbnail_url']) !== '') {
                return trim((string) $first['thumbnail_url']);
            }
            if (is_string($first['image_versions2']['candidates'][0]['url'] ?? null)) {
                return trim((string) $first['image_versions2']['candidates'][0]['url']);
            }
        }

        return null;
    }

    private function storiesCacheKey(int $connectionId): string
    {
        return 'ig_stats_stories_v1:'.$connectionId;
    }
}
