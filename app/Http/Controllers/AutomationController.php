<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\IgAutomationLog;
use App\Models\IgAutomationRule;
use App\Models\InstagramConnection;
use App\Models\WaTemplate;
use App\Models\WhatsappConnection;
use App\Services\IgAutomationService;
use App\Services\IgDmAutomationService;
use App\Services\TebarAccountService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class AutomationController extends Controller
{
    public function __construct(
        private readonly IgAutomationService $igAutomationService,
        private readonly IgDmAutomationService $dmService,
        private readonly TebarAccountService $accountService,
        private readonly WorkspaceContextResolver $workspaceResolver,
    ) {}

    /**
     * Halaman Automation di bawah menu Interaksi (dikelompokkan per platform: Instagram, WhatsApp, dll.).
     */
    public function index(Request $request): View
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();

        $igConnections = InstagramConnection::tableReady()
            ? InstagramConnection::query()
                ->accessibleBy($user, $workspaceId)
                ->orderByDesc('connected_at')
                ->orderByDesc('id')
                ->get()
            : collect();

        $igRules = IgAutomationRule::tableReady()
            ? IgAutomationRule::query()
                ->whereIn('instagram_connection_id', $igConnections->pluck('id')->all() ?: [0])
                ->get()
            : collect();

        $rulesMap = [];
        foreach ($igRules as $r) {
            $rulesMap[$r->instagram_connection_id.':'.$r->type] = $r;
        }

        $remoteStatus = $this->igAutomationService->fetchRemoteWebhookStatusMap($igConnections);

        $waConnections = WhatsappConnection::tableReady()
            ? WhatsappConnection::query()
                ->accessibleBy($user, $workspaceId)
                ->orderByDesc('connected_at')
                ->orderByDesc('id')
                ->get()
            : collect();

        $agents = Agent::tableReady()
            ? Agent::query()
                ->accessibleBy($user, $workspaceId)
                ->orderBy('name')
                ->get()
            : collect();

        $templates = WaTemplate::tableReady()
            ? WaTemplate::query()
                ->accessibleBy($user, $workspaceId)
                ->where('is_active', true)
                ->orderByDesc('id')
                ->get()
            : collect();

        $logs = IgAutomationLog::tableReady()
            ? IgAutomationLog::query()
                ->accessibleBy($user, $workspaceId)
                ->with('connection:id,username,session_name')
                ->orderByDesc('executed_at')
                ->orderByDesc('id')
                ->limit(60)
                ->get()
            : collect();

        $scrollLikeStats = [];
        if (IgAutomationLog::tableReady() && $igConnections->isNotEmpty()) {
            $connIds = $igConnections->pluck('id')->all();
            $hourCounts = IgAutomationLog::query()
                ->whereIn('instagram_connection_id', $connIds)
                ->where('event_type', 'scroll.like')
                ->where('status', 'sent')
                ->where('executed_at', '>=', now()->subHour())
                ->selectRaw('instagram_connection_id, COUNT(*) as cnt')
                ->groupBy('instagram_connection_id')
                ->pluck('cnt', 'instagram_connection_id');

            $dayStartUtc = now()->setTimezone('Asia/Jakarta')->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
            $dayCounts = IgAutomationLog::query()
                ->whereIn('instagram_connection_id', $connIds)
                ->where('event_type', 'scroll.like')
                ->where('status', 'sent')
                ->where('executed_at', '>=', $dayStartUtc)
                ->selectRaw('instagram_connection_id, COUNT(*) as cnt')
                ->groupBy('instagram_connection_id')
                ->pluck('cnt', 'instagram_connection_id');

            foreach ($connIds as $cid) {
                $scrollLikeStats[(int) $cid] = [
                    'hour' => (int) ($hourCounts[$cid] ?? 0),
                    'day' => (int) ($dayCounts[$cid] ?? 0),
                ];
            }
        }

        $dmStatsData = $this->dmService->getWorkspaceStats($user, $workspaceId);
        $dmTargetGroups = $this->dmService->listTargetGroups($user, $workspaceId);
        $dmSendersCount = $this->dmService->listEligibleAiograpiSenders($user, $workspaceId)->count();

        return view('automations.index', [
            'activeNav' => 'automations',
            'payload' => $this->accountsPayload($request),
            'activePlatform' => (string) $request->query('platform', 'instagram'),
            'igConnections' => $igConnections,
            'rulesMap' => $rulesMap,
            'remoteStatus' => $remoteStatus,
            'waConnections' => $waConnections,
            'agents' => $agents,
            'templates' => $templates,
            'logs' => $logs,
            'scrollLikeStats' => $scrollLikeStats,
            'webhookUrl' => route('webhooks.aiograpi'),
            'dmStatsData' => $dmStatsData,
            'dmTargetGroups' => $dmTargetGroups,
            'dmSendersCount' => $dmSendersCount,
        ]);
    }

    /**
     * Refresh live webhook status from Aiograpi (`GET /api/webhook/status`) and recent logs.
     */
    public function status(Request $request): JsonResponse
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();

        $igConnections = InstagramConnection::tableReady()
            ? InstagramConnection::query()->accessibleBy($user, $workspaceId)->get()
            : collect();

        $remoteStatus = $this->igAutomationService->fetchRemoteWebhookStatusMap($igConnections);

        $rules = IgAutomationRule::tableReady()
            ? IgAutomationRule::query()
                ->whereIn('instagram_connection_id', $igConnections->pluck('id')->all() ?: [0])
                ->get()
                ->map(fn (IgAutomationRule $r) => [
                    'id' => $r->id,
                    'connection_id' => $r->instagram_connection_id,
                    'type' => $r->type,
                    'is_enabled' => (bool) $r->is_enabled,
                    'last_triggered_wib' => $r->last_triggered_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB',
                    'last_error' => $r->last_error,
                ])
                ->values()
                ->all()
            : [];

        $logs = IgAutomationLog::tableReady()
            ? IgAutomationLog::query()
                ->accessibleBy($user, $workspaceId)
                ->with('connection:id,username,session_name')
                ->orderByDesc('executed_at')
                ->orderByDesc('id')
                ->limit(40)
                ->get()
                ->map(fn (IgAutomationLog $l) => [
                    'id' => $l->id,
                    'event_type' => $l->event_type,
                    'account' => $l->connection ? '@'.($l->connection->username ?: $l->connection->session_name) : '-',
                    'actor_username' => $l->actor_username ? '@'.ltrim($l->actor_username, '@') : ($l->actor_ig_user_id ?: '-'),
                    'incoming_text' => $l->incoming_text,
                    'reply_text' => $l->reply_text,
                    'status' => $l->status,
                    'error_message' => $l->error_message,
                    'executed_wib' => $l->executed_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB',
                ])
                ->values()
                ->all()
            : [];

        return response()->json([
            'ok' => true,
            'remote_status' => $remoteStatus,
            'rules' => $rules,
            'logs' => $logs,
        ]);
    }

    /**
     * Save and opt-in start/stop an Instagram Aiograpi automation rule (New Follower DM, Auto-Reply DM, or Scroll & Auto-Like).
     */
    public function saveInstagramRule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'instagram_connection_id' => ['required', 'integer', 'min:1'],
            'type' => ['required', 'string', 'in:new_follower,auto_reply_dm,scroll_like'],
            'is_enabled' => ['required', 'boolean'],
            'reply_mode' => ['nullable', 'string', 'in:template,agent'],
            'agent_id' => ['nullable', 'integer', 'min:1'],
            'wa_template_id' => ['nullable', 'integer', 'min:1'],
            'message_variants' => ['nullable', 'array'],
            'message_variants.*' => ['nullable', 'string', 'max:2000'],
            'keyword_filters' => ['nullable', 'array'],
            'keyword_filters.*' => ['nullable', 'string', 'max:100'],
            'interval_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'fetch_amount' => ['nullable', 'integer', 'min:10', 'max:200'],
            'seed_existing' => ['nullable', 'boolean'],
            'ignore_self' => ['nullable', 'boolean'],
            'skip_already_dmed' => ['nullable', 'boolean'],
            'cooldown_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'scroll_source' => ['nullable', 'string', 'in:feed,explore,reels,hashtag'],
            'scroll_hashtag' => ['nullable', 'string', 'max:120'],
            'max_likes_per_hour' => ['nullable', 'integer', 'min:1', 'max:60'],
            'max_likes_per_day' => ['nullable', 'integer', 'min:1', 'max:500'],
            'delay_min_seconds' => ['nullable', 'integer', 'min:30', 'max:3600'],
            'delay_max_seconds' => ['nullable', 'integer', 'min:30', 'max:7200'],
            'active_hours_enabled' => ['nullable', 'boolean'],
            'active_start_time' => ['nullable', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
            'active_end_time' => ['nullable', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
        ]);

        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();

        $conn = InstagramConnection::query()
            ->accessibleBy($user, $workspaceId)
            ->whereKey((int) $validated['instagram_connection_id'])
            ->first();

        if (! $conn) {
            return response()->json(['ok' => false, 'message' => 'Akun Instagram Aiograpi tidak ditemukan.'], 404);
        }

        if (! empty($validated['agent_id'])) {
            $agentOk = Agent::query()->accessibleBy($user, $workspaceId)->whereKey((int) $validated['agent_id'])->exists();
            if (! $agentOk) {
                return response()->json(['ok' => false, 'message' => 'Agent AI yang dipilih tidak dapat diakses di workspace ini.'], 422);
            }
        }

        if (! empty($validated['wa_template_id'])) {
            $tplOk = WaTemplate::query()->accessibleBy($user, $workspaceId)->whereKey((int) $validated['wa_template_id'])->exists();
            if (! $tplOk) {
                return response()->json(['ok' => false, 'message' => 'Template yang dipilih tidak dapat diakses di workspace ini.'], 422);
            }
        }

        try {
            $rule = $this->igAutomationService->saveAndSyncRule(
                $conn,
                (string) $validated['type'],
                $validated,
                route('webhooks.aiograpi'),
                $user
            );

            $label = match ($rule->type) {
                IgAutomationRule::TYPE_NEW_FOLLOWER => 'Auto DM Follower Baru',
                IgAutomationRule::TYPE_SCROLL_LIKE => 'Scroll & Auto-Like',
                default => 'Auto Respon DM',
            };
            $suffix = $rule->type === IgAutomationRule::TYPE_SCROLL_LIKE
                ? ' (berjalan acak sesuai jam aktif).'
                : ' & tersambung ke Aiograpi.';

            return response()->json([
                'ok' => true,
                'message' => $rule->is_enabled
                    ? "{$label} untuk @".($conn->username ?: $conn->session_name).' diaktifkan'.$suffix
                    : "{$label} untuk @".($conn->username ?: $conn->session_name).' dimatikan.',
                'rule' => [
                    'id' => $rule->id,
                    'is_enabled' => $rule->is_enabled,
                    'type' => $rule->type,
                    'last_error' => $rule->last_error,
                ],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Quick stop endpoint for a specific connection + rule type.
     */
    public function stopInstagramRule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'instagram_connection_id' => ['required', 'integer', 'min:1'],
            'type' => ['required', 'string', 'in:new_follower,auto_reply_dm,scroll_like'],
        ]);

        $conn = InstagramConnection::query()
            ->accessibleBy($request->user(), $this->activeWorkspaceId($request))
            ->whereKey((int) $validated['instagram_connection_id'])
            ->first();

        if (! $conn) {
            return response()->json(['ok' => false, 'message' => 'Akun Instagram tidak ditemukan.'], 404);
        }

        $rule = $this->igAutomationService->saveAndSyncRule(
            $conn,
            (string) $validated['type'],
            ['is_enabled' => false],
            route('webhooks.aiograpi'),
            $request->user()
        );

        return response()->json([
            'ok' => true,
            'message' => 'Webhook dihentikan.',
            'rule' => [
                'id' => $rule->id,
                'is_enabled' => $rule->is_enabled,
            ],
        ]);
    }

    /**
     * Public webhook receiver called by Aiograpi (`dm.message` and `follower.new`).
     */
    public function webhook(Request $request): JsonResponse
    {
        $result = $this->igAutomationService->handleWebhook(
            $request->all(),
            $request->header('X-Webhook-Signature'),
            $request->header('X-Webhook-Event'),
            $request->getContent()
        );

        $statusCode = (int) ($result['status_code'] ?? 200);
        unset($result['status_code']);

        return response()->json($result, $statusCode);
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

    private function activeWorkspaceId(Request $request): ?string
    {
        $resolved = $this->workspaceResolver->activeWorkspaceId($request, $request->user());

        return $resolved !== '' ? $resolved : null;
    }
}
