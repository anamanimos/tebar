<?php

namespace App\Http\Controllers;

use App\Models\AgentRun;
use App\Models\IgAutomationLog;
use App\Models\IgAutomationRule;
use App\Models\IgDmTarget;
use App\Models\InstagramConnection;
use App\Models\RecurringPostRun;
use App\Models\User;
use App\Services\TebarAccountService;
use App\Services\WorkspaceContextResolver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function __construct(
        private readonly TebarAccountService $accountService,
        private readonly WorkspaceContextResolver $workspaceResolver,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->buildLogPageData($request);

        return view('logs.index', array_merge($data, [
            'activeNav' => 'logs',
            'payload' => $this->accountsPayload($request),
        ]));
    }

    public function apiIndex(Request $request): JsonResponse
    {
        $data = $this->buildLogPageData($request);

        return response()->json([
            'ok' => true,
            'kpis' => $data['kpis'],
            'warm_up_accounts' => $data['warmUpAccounts'],
            'items' => $data['items'],
            'pagination' => $data['pagination'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildLogPageData(Request $request): array
    {
        $user = $request->user();
        $workspaceId = $this->activeWorkspaceId($request);

        $validCats = ['scroll_like', 'ig_automation', 'dm_campaign', 'agent_run', 'recurring_post'];
        $selectedCategories = $this->parseMultiString($request->query('category'), $validCats);

        $validStatuses = ['success', 'failed', 'skipped'];
        $selectedStatuses = $this->parseMultiString($request->query('status'), $validStatuses);

        $dateRange = (string) $request->query('date_range', 'all');
        if (! in_array($dateRange, ['all', 'today', '7d', '30d'], true)) {
            $dateRange = 'all';
        }

        $selectedAccountIds = $this->parseMultiInt($request->query('account_id'));
        $search = trim((string) $request->query('q', ''));

        $perPage = (int) $request->query('per_page', 50);
        if (! in_array($perPage, [25, 50, 100], true)) {
            $perPage = 50;
        }
        $page = max(1, (int) $request->query('page', 1));

        $igConnections = InstagramConnection::tableReady()
            ? InstagramConnection::query()
                ->accessibleBy($user, $workspaceId)
                ->orderBy('username')
                ->orderBy('id')
                ->get(['id', 'username', 'session_name', 'status', 'proxy'])
            : collect();

        $warmUpAccounts = $this->buildWarmUpSummary($igConnections);
        $kpis = $this->buildTodayKpis($user, $workspaceId);

        $sinceUtc = $this->resolveSinceUtc($dateRange);
        $entries = collect();

        $wantAllCats = $selectedCategories === [];
        $wantScrollLike = $wantAllCats || in_array('scroll_like', $selectedCategories, true);
        $wantIgAuto = $wantAllCats || in_array('ig_automation', $selectedCategories, true);
        $wantDmCampaign = $wantAllCats || in_array('dm_campaign', $selectedCategories, true);
        $wantAgentRun = $wantAllCats || in_array('agent_run', $selectedCategories, true);
        $wantRecurringPost = $wantAllCats || in_array('recurring_post', $selectedCategories, true);

        // 1. Engagement & Warm-Up (scroll.like) + Auto DM / Follower (follower.new, dm.message)
        if (($wantScrollLike || $wantIgAuto) && IgAutomationLog::tableReady()) {
            $autoQuery = IgAutomationLog::query()
                ->accessibleBy($user, $workspaceId)
                ->with('connection:id,username,session_name')
                ->orderByDesc('executed_at')
                ->orderByDesc('id');

            $eventTypes = [];
            if ($wantScrollLike) {
                $eventTypes[] = 'scroll.like';
            }
            if ($wantIgAuto) {
                $eventTypes[] = 'follower.new';
                $eventTypes[] = 'dm.message';
                $eventTypes[] = 'session.issue';
            }
            $autoQuery->whereIn('event_type', $eventTypes);

            if ($selectedAccountIds !== []) {
                $autoQuery->whereIn('instagram_connection_id', $selectedAccountIds);
            }

            if ($sinceUtc !== null) {
                $autoQuery->where('executed_at', '>=', $sinceUtc);
            }

            foreach ($autoQuery->limit(300)->get() as $row) {
                $entries->push($this->normalizeAutomationLog($row));
            }
        }

        // 2. Campaign DM Instagram outbound actions (DM, Follow, Like before DM)
        if ($wantDmCampaign && IgDmTarget::tableReady()) {
            $dmQuery = IgDmTarget::query()
                ->with([
                    'campaign:id,name,workspace_id',
                    'senderConnection:id,username,session_name',
                ])
                ->where(function (Builder $q): void {
                    $q->whereNotNull('sent_at')
                        ->orWhereNotNull('followed_at')
                        ->orWhereNotNull('liked_at')
                        ->orWhereIn('status', ['sent', 'sent_manual', 'failed', 'skipped']);
                })
                ->orderByDesc('sent_at')
                ->orderByDesc('updated_at')
                ->orderByDesc('id');

            $this->scopeByWorkspace($dmQuery, $user, $workspaceId);

            if ($selectedAccountIds !== []) {
                $dmQuery->whereIn('sender_connection_id', $selectedAccountIds);
            }

            if ($sinceUtc !== null) {
                $dmQuery->where('updated_at', '>=', $sinceUtc);
            }

            foreach ($dmQuery->limit(300)->get() as $row) {
                $entries->push($this->normalizeDmTarget($row));
            }
        }

        // 3. AI Agent runs (skipped when filtering to specific Instagram connections)
        if ($wantAgentRun && $selectedAccountIds === [] && Schema::hasTable('agent_runs')) {
            $agentQuery = AgentRun::query()
                ->with('agent:id,name')
                ->orderByDesc('created_at')
                ->orderByDesc('id');

            $this->scopeByWorkspace($agentQuery, $user, $workspaceId);

            if ($sinceUtc !== null) {
                $agentQuery->where('created_at', '>=', $sinceUtc);
            }

            foreach ($agentQuery->limit(250)->get() as $row) {
                $entries->push($this->normalizeAgentRun($row));
            }
        }

        // 4. Recurring post executions (Status WA, Story IG, etc.)
        if ($wantRecurringPost && $selectedAccountIds === [] && RecurringPostRun::tableReady()) {
            $recQuery = RecurringPostRun::query()
                ->with('schedule:id,title,interval_minutes,max_runs,runs_count')
                ->orderByDesc('executed_at')
                ->orderByDesc('id');

            $this->scopeByWorkspace($recQuery, $user, $workspaceId);

            if ($sinceUtc !== null) {
                $recQuery->where('executed_at', '>=', $sinceUtc);
            }

            foreach ($recQuery->limit(250)->get() as $row) {
                $entries->push($this->normalizeRecurringRun($row));
            }
        }

        // Filter by normalized status & free-text search, then sort newest first
        $filtered = $entries->filter(function (array $item) use ($selectedStatuses, $search): bool {
            if ($selectedStatuses !== [] && ! in_array($item['status_norm'], $selectedStatuses, true)) {
                return false;
            }

            if ($search !== '') {
                $haystack = Str::lower(implode(' ', [
                    $item['category_label'],
                    $item['action_label'],
                    $item['account_handle'],
                    $item['target_label'],
                    $item['context_text'],
                    $item['detail_text'],
                    $item['error_text'],
                ]));

                return str_contains($haystack, Str::lower($search));
            }

            return true;
        })->sortByDesc('timestamp_ts')->values();

        $total = $filtered->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        $items = $filtered->slice(($page - 1) * $perPage, $perPage)->values()->all();

        $activeTab = count($selectedCategories) === 1 ? $selectedCategories[0] : 'all';

        return [
            'filters' => [
                'category' => $activeTab,
                'categories' => $selectedCategories,
                'statuses' => $selectedStatuses,
                'account_ids' => $selectedAccountIds,
                'date_range' => $dateRange,
                'q' => $search,
                'per_page' => $perPage,
            ],
            'kpis' => $kpis,
            'igConnections' => $igConnections,
            'warmUpAccounts' => $warmUpAccounts,
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        ];
    }

    /**
     * @param  Collection<int, InstagramConnection>  $igConnections
     * @return array<int, array<string, mixed>>
     */
    private function buildWarmUpSummary(Collection $igConnections): array
    {
        if ($igConnections->isEmpty() || ! IgAutomationRule::tableReady()) {
            return [];
        }

        $connIds = $igConnections->pluck('id')->all();

        $rules = IgAutomationRule::query()
            ->whereIn('instagram_connection_id', $connIds)
            ->where('type', IgAutomationRule::TYPE_SCROLL_LIKE)
            ->get()
            ->keyBy('instagram_connection_id');

        $hourCounts = collect();
        $dayCounts = collect();
        if (IgAutomationLog::tableReady()) {
            $hourCounts = IgAutomationLog::query()
                ->whereIn('instagram_connection_id', $connIds)
                ->where('event_type', 'scroll.like')
                ->where('status', 'sent')
                ->where('executed_at', '>=', now()->subHour())
                ->selectRaw('instagram_connection_id, COUNT(*) as cnt')
                ->groupBy('instagram_connection_id')
                ->pluck('cnt', 'instagram_connection_id');

            $dayStartUtc = $this->wibStartOfDayUtc();
            $dayCounts = IgAutomationLog::query()
                ->whereIn('instagram_connection_id', $connIds)
                ->where('event_type', 'scroll.like')
                ->where('status', 'sent')
                ->where('executed_at', '>=', $dayStartUtc)
                ->selectRaw('instagram_connection_id, COUNT(*) as cnt')
                ->groupBy('instagram_connection_id')
                ->pluck('cnt', 'instagram_connection_id');
        }

        $sourceLabels = [
            'feed' => 'Beranda (Feed)',
            'explore' => 'Explore',
            'reels' => 'Reels',
            'hashtag' => 'Hashtag',
        ];

        return $igConnections->map(function (InstagramConnection $conn) use ($rules, $hourCounts, $dayCounts, $sourceLabels): array {
            /** @var IgAutomationRule|null $rule */
            $rule = $rules->get($conn->id);
            $sourceKey = (string) ($rule?->scroll_source ?: 'feed');
            $sourceLabel = $sourceLabels[$sourceKey] ?? ucfirst($sourceKey);
            if ($sourceKey === 'hashtag' && trim((string) ($rule?->scroll_hashtag ?? '')) !== '') {
                $sourceLabel .= ' #'.ltrim(trim((string) $rule->scroll_hashtag), '#');
            }

            return [
                'connection_id' => (int) $conn->id,
                'handle' => '@'.($conn->username ?: $conn->session_name),
                'is_enabled' => $rule ? (bool) $rule->is_enabled : false,
                'source_label' => $sourceLabel,
                'likes_hour' => (int) ($hourCounts[$conn->id] ?? 0),
                'max_hour' => (int) ($rule?->max_likes_per_hour ?? 10),
                'likes_day' => (int) ($dayCounts[$conn->id] ?? 0),
                'max_day' => (int) ($rule?->max_likes_per_day ?? 60),
                'active_hours' => ($rule && $rule->active_hours_enabled)
                    ? ($rule->active_start_time ?: '08:00').'–'.($rule->active_end_time ?: '21:00').' WIB'
                    : '24 Jam',
                'next_run_wib' => $rule?->next_run_at?->setTimezone('Asia/Jakarta')->format('d M H:i').($rule?->next_run_at ? ' WIB' : ''),
                'last_triggered_wib' => $rule?->last_triggered_at?->setTimezone('Asia/Jakarta')->format('d M H:i').($rule?->last_triggered_at ? ' WIB' : ''),
                'last_error' => (string) ($rule?->last_error ?? ''),
            ];
        })->sortByDesc(fn (array $a) => [$a['is_enabled'] ? 1 : 0, $a['likes_day']])->values()->all();
    }

    /**
     * @return array<string, int>
     */
    private function buildTodayKpis(?User $user, string $workspaceId): array
    {
        $dayStartUtc = $this->wibStartOfDayUtc();

        $scrollLikeSuccess = 0;
        $scrollLikeFailed = 0;
        $autoDmSuccess = 0;
        $autoFailed = 0;

        if (IgAutomationLog::tableReady()) {
            $base = IgAutomationLog::query()->accessibleBy($user, $workspaceId)->where('executed_at', '>=', $dayStartUtc);
            $scrollLikeSuccess = (clone $base)->where('event_type', 'scroll.like')->where('status', 'sent')->count();
            $scrollLikeFailed = (clone $base)->where('event_type', 'scroll.like')->where('status', 'failed')->count();
            $autoDmSuccess = (clone $base)->whereIn('event_type', ['follower.new', 'dm.message'])->where('status', 'sent')->count();
            $autoFailed = (clone $base)->where('status', 'failed')->count();
        }

        $campaignDmSuccess = 0;
        $campaignDmFailed = 0;
        if (IgDmTarget::tableReady()) {
            $dmBase = IgDmTarget::query()->where('updated_at', '>=', $dayStartUtc);
            $this->scopeByWorkspace($dmBase, $user, $workspaceId);
            $campaignDmSuccess = (clone $dmBase)->whereIn('status', ['sent', 'sent_manual'])->count();
            $campaignDmFailed = (clone $dmBase)->where('status', 'failed')->count();
        }

        $agentSuccess = 0;
        $agentFailed = 0;
        if (Schema::hasTable('agent_runs')) {
            $agBase = AgentRun::query()->where('created_at', '>=', $dayStartUtc);
            $this->scopeByWorkspace($agBase, $user, $workspaceId);
            $agentSuccess = (clone $agBase)->where('status', 'replied')->count();
            $agentFailed = (clone $agBase)->where('status', 'error')->count();
        }

        return [
            'scroll_like_success' => $scrollLikeSuccess,
            'scroll_like_failed' => $scrollLikeFailed,
            'auto_dm_success' => $autoDmSuccess,
            'campaign_dm_success' => $campaignDmSuccess,
            'agent_success' => $agentSuccess,
            'total_failed' => $autoFailed + $campaignDmFailed + $agentFailed,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeAutomationLog(IgAutomationLog $log): array
    {
        $conn = $log->connection;
        $accountHandle = $conn ? '@'.($conn->username ?: $conn->session_name) : ('Akun #'.$log->instagram_connection_id);
        $actorHandle = $log->actor_username ? '@'.ltrim((string) $log->actor_username, '@') : ((string) ($log->actor_ig_user_id ?: '-'));

        $ts = $log->executed_at ?? $log->created_at ?? now();
        $isScroll = $log->event_type === 'scroll.like';
        $isFollower = $log->event_type === 'follower.new';
        $isSessionIssue = $log->event_type === 'session.issue';

        $targetUrl = null;
        if ($isScroll && preg_match('#https://www\.instagram\.com/p/[A-Za-z0-9_-]+/?#', (string) $log->reply_text, $m)) {
            $targetUrl = $m[0];
        } elseif ($log->actor_username) {
            $targetUrl = 'https://www.instagram.com/'.ltrim((string) $log->actor_username, '@').'/';
        }

        $statusNorm = match ($log->status) {
            'sent' => 'success',
            'failed' => 'failed',
            default => 'skipped',
        };

        $statusLabel = match ($log->status) {
            'sent' => $isScroll ? 'Berhasil Like' : 'Terkirim',
            'failed' => $isSessionIssue ? 'Perlu Tindakan' : 'Gagal',
            'skipped' => 'Dilewati',
            default => ucfirst((string) $log->status),
        };

        return [
            'id' => 'auto-'.$log->id,
            'category' => $isScroll ? 'scroll_like' : 'ig_automation',
            'category_label' => $isScroll ? 'Engagement & Warm-Up' : ($isSessionIssue ? 'Alert Sesi IG' : ($isFollower ? 'Auto DM Follower' : 'Auto Respon DM')),
            'action_label' => $isScroll ? 'Scroll & Auto-Like' : ($isSessionIssue ? 'Deteksi Sesi Bermasalah' : ($isFollower ? 'Sambut Follower Baru' : 'Balas DM Masuk')),
            'account_id' => (int) $log->instagram_connection_id,
            'account_handle' => $accountHandle,
            'target_label' => $actorHandle,
            'target_url' => $targetUrl,
            'context_text' => (string) ($log->incoming_text ?? ''),
            'detail_text' => (string) ($log->reply_text ?? ''),
            'error_text' => (string) ($log->error_message ?? ''),
            'status_norm' => $statusNorm,
            'status_label' => $statusLabel,
            'timestamp_ts' => $ts->getTimestamp(),
            'timestamp_wib' => $ts->copy()->setTimezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeDmTarget(IgDmTarget $target): array
    {
        $conn = $target->senderConnection;
        $accountHandle = $conn ? '@'.($conn->username ?: $conn->session_name) : ($target->sender_connection_id ? 'Akun #'.$target->sender_connection_id : '-');
        $username = ltrim((string) $target->username, '@');
        $ts = $target->sent_at ?? $target->followed_at ?? $target->liked_at ?? $target->updated_at ?? now();

        $extras = [];
        if ($target->campaign?->name) {
            $extras[] = 'Campaign: '.$target->campaign->name;
        }
        if ($target->follow_status === 'followed') {
            $extras[] = 'Follow OK';
        }
        if ((int) $target->liked_count > 0) {
            $extras[] = 'Like '.$target->liked_count.' post';
        }

        $statusNorm = match ($target->status) {
            'sent', 'sent_manual' => 'success',
            'failed' => 'failed',
            default => 'skipped',
        };

        $statusLabel = match ($target->status) {
            'sent' => 'DM Terkirim',
            'sent_manual' => 'DM Manual',
            'failed' => 'Gagal',
            'skipped' => 'Dilewati',
            default => ucfirst((string) $target->status),
        };

        return [
            'id' => 'dm-'.$target->id,
            'category' => 'dm_campaign',
            'category_label' => 'Campaign DM IG',
            'action_label' => $target->status === 'sent_manual' ? 'Tandai DM Manual' : 'Kirim DM Target',
            'account_id' => (int) ($target->sender_connection_id ?? 0),
            'account_handle' => $accountHandle,
            'target_label' => $username !== '' ? '@'.$username : '-',
            'target_url' => $username !== '' ? 'https://www.instagram.com/'.$username.'/' : null,
            'context_text' => implode(' • ', $extras),
            'detail_text' => (string) ($target->rendered_message ?? ''),
            'error_text' => (string) ($target->error_message ?? ''),
            'status_norm' => $statusNorm,
            'status_label' => $statusLabel,
            'timestamp_ts' => $ts->getTimestamp(),
            'timestamp_wib' => $ts->copy()->setTimezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeAgentRun(AgentRun $run): array
    {
        $ts = $run->created_at ?? now();

        $statusNorm = match ($run->status) {
            'replied' => 'success',
            'error' => 'failed',
            default => 'skipped',
        };

        $statusLabel = match ($run->status) {
            'replied' => 'Dijawab AI',
            'error' => 'Error AI',
            'handed_off' => 'Handoff Admin',
            default => ucfirst((string) $run->status),
        };

        return [
            'id' => 'agent-'.$run->id,
            'category' => 'agent_run',
            'category_label' => 'AI Agent',
            'action_label' => 'Respon AI ('.($run->source === 'whatsapp' ? 'WhatsApp' : 'Uji Playground').')',
            'account_id' => 0,
            'account_handle' => (string) ($run->agent?->name ?: 'Agent #'.$run->agent_id),
            'target_label' => (string) ($run->customer_name ?: 'Pengguna'),
            'target_url' => null,
            'context_text' => (string) ($run->user_message ?? ''),
            'detail_text' => (string) ($run->agent_reply ?? ''),
            'error_text' => (string) ($run->handoff_reason ?? ''),
            'status_norm' => $statusNorm,
            'status_label' => $statusLabel,
            'timestamp_ts' => $ts->getTimestamp(),
            'timestamp_wib' => $ts->copy()->setTimezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeRecurringRun(RecurringPostRun $run): array
    {
        $ts = $run->executed_at ?? $run->created_at ?? now();
        $sched = $run->schedule;
        $intervalLabel = $sched ? $sched->intervalHumanLabel() : 'Jadwal Berulang';

        $results = is_array($run->results) ? $run->results : [];
        $accounts = [];
        foreach ((array) ($results['gowa_results'] ?? []) as $gr) {
            if (! empty($gr['name'])) {
                $accounts[] = (string) $gr['name'];
            }
        }
        foreach ((array) ($results['aiograpi_results'] ?? []) as $ar) {
            if (! empty($ar['username'])) {
                $accounts[] = (string) $ar['username'];
            }
        }
        if (! empty($results['tebar_dispatched'])) {
            $accounts[] = 'Tebar API';
        }

        $statusNorm = match ($run->status) {
            'success' => 'success',
            'failed' => 'failed',
            default => 'skipped',
        };
        $statusLabel = match ($run->status) {
            'success' => 'Terbit',
            'partial' => 'Sebagian',
            'failed' => 'Gagal',
            default => ucfirst((string) $run->status),
        };

        return [
            'id' => 'rec-'.$run->id,
            'category' => 'recurring_post',
            'category_label' => 'Jadwal Berulang',
            'action_label' => $intervalLabel,
            'account_id' => 0,
            'account_handle' => $accounts !== [] ? implode(', ', array_unique($accounts)) : 'Jadwal #'.$run->schedule_id,
            'target_label' => (string) ($sched?->title ?: 'Post Berulang #'.$run->schedule_id),
            'target_url' => null,
            'context_text' => $sched ? ('Eksekusi ke-'.$sched->runs_count.($sched->max_runs ? '/'.$sched->max_runs : '')) : '',
            'detail_text' => (string) ($run->summary ?? ''),
            'error_text' => (string) ($run->error_message ?? ''),
            'status_norm' => $statusNorm,
            'status_label' => $statusLabel,
            'timestamp_ts' => $ts->getTimestamp(),
            'timestamp_wib' => $ts->copy()->setTimezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB',
        ];
    }

    /**
     * @param  mixed  $raw
     * @param  array<int, string>  $allowed
     * @return array<int, string>
     */
    private function parseMultiString(mixed $raw, array $allowed): array
    {
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $out = [];
        foreach ($parts as $p) {
            $val = trim((string) $p);
            if ($val !== '' && $val !== 'all' && in_array($val, $allowed, true)) {
                $out[] = $val;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  mixed  $raw
     * @return array<int, int>
     */
    private function parseMultiInt(mixed $raw): array
    {
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $out = [];
        foreach ($parts as $p) {
            $num = (int) trim((string) $p);
            if ($num > 0) {
                $out[] = $num;
            }
        }

        return array_values(array_unique($out));
    }

    private function scopeByWorkspace(Builder $query, ?User $user, string $workspaceId): void
    {
        $ws = trim($workspaceId);
        if ($ws !== '') {
            if ($user && ! $user->isAdmin() && ! $user->canAccessWorkspaceId($ws)) {
                $query->whereRaw('1 = 0');

                return;
            }
            $query->where('workspace_id', $ws);

            return;
        }

        if ($user && ! $user->isAdmin()) {
            $accessibleWsIds = Schema::hasTable('workspaces')
                ? $user->accessibleWorkspacesQuery()->pluck('workspaces.id')->map(fn ($id) => (string) $id)->all()
                : [];

            if ($accessibleWsIds !== []) {
                $query->whereIn('workspace_id', $accessibleWsIds);
            } else {
                $query->whereRaw('1 = 0');
            }
        }
    }

    private function resolveSinceUtc(string $dateRange): ?Carbon
    {
        return match ($dateRange) {
            'today' => $this->wibStartOfDayUtc(),
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            default => null,
        };
    }

    private function wibStartOfDayUtc(): Carbon
    {
        return now()
            ->setTimezone('Asia/Jakarta')
            ->startOfDay()
            ->setTimezone(config('app.timezone', 'UTC'));
    }

    private function activeWorkspaceId(Request $request): string
    {
        $user = $request->user();
        $resolved = $this->workspaceResolver->activeWorkspaceId($request, $user);

        if ($resolved !== '') {
            $request->session()->put('tebar_profile_id', $resolved);
        }

        return $resolved;
    }

    /**
     * @return array<string, mixed>
     */
    private function accountsPayload(Request $request): array
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');

        return $this->accountService->listAccounts(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
            false
        );
    }
}
