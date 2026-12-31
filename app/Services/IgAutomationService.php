<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\IgAutomationLog;
use App\Models\IgAutomationRule;
use App\Models\IgDmCampaign;
use App\Models\IgDmOptout;
use App\Models\IgDmTarget;
use App\Models\IgDmTargetGroup;
use App\Models\IgDmTargetGroupItem;
use App\Models\InstagramConnection;
use App\Models\Setting;
use App\Models\User;
use App\Models\WaTemplate;
use App\Models\WorkspaceBusinessProfile;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class IgAutomationService
{
    public function __construct(
        private readonly AiograpiService $aiograpi,
        private readonly AgentRunnerService $agentRunner,
        private readonly WorkspaceGrowthAdvisorService $growthAdvisor,
        private readonly IgDmAutomationService $dmService,
    ) {}

    /**
     * Fetch live webhook config/runtime map from Aiograpi (`GET /api/webhook/status`) keyed by session_name.
     * Supports both single-session and multi-session Aiograpi response shapes.
     *
     * @param  Collection<int, InstagramConnection>  $connections
     * @return array{ok: bool, message: string, by_session: array<string, array{realtime: array<string, mixed>, followers: array<string, mixed>}>}
     */
    public function fetchRemoteWebhookStatusMap(Collection $connections): array
    {
        if ($connections->isEmpty()) {
            return ['ok' => true, 'message' => 'Belum ada akun Aiograpi.', 'by_session' => []];
        }

        $bySession = [];
        $global = $this->aiograpi->getWebhookStatus(null);

        if ($global['ok'] && is_array($global['data'])) {
            $d = $global['data'];
            $sessionsMap = $d['sessions'] ?? $d['configs'] ?? null;
            if (is_array($sessionsMap)) {
                foreach ($sessionsMap as $sessKey => $entry) {
                    if (! is_array($entry)) {
                        continue;
                    }
                    $sName = is_string($sessKey) && $sessKey !== ''
                        ? $sessKey
                        : (string) ($entry['session_name'] ?? '');
                    if ($sName !== '') {
                        $bySession[$sName] = $this->normalizeRemoteSessionStatus($entry);
                    }
                }
            } elseif (isset($d['session_name']) && is_string($d['session_name'])) {
                $bySession[$d['session_name']] = $this->normalizeRemoteSessionStatus($d);
            } elseif (isset($d['config']) && is_array($d['config']) && $connections->count() === 1) {
                $bySession[$connections->first()->session_name] = $this->normalizeRemoteSessionStatus($d);
            }
        }

        // Fill any missing sessions by explicit `?session_name=...` query (up to 8 accounts so page load stays snappy)
        foreach ($connections->take(8) as $conn) {
            if (isset($bySession[$conn->session_name])) {
                continue;
            }
            $per = $this->aiograpi->getWebhookStatus($conn->session_name);
            if ($per['ok'] && is_array($per['data'])) {
                $bySession[$conn->session_name] = $this->normalizeRemoteSessionStatus($per['data']);
            }
        }

        return [
            'ok' => $global['ok'] || $bySession !== [],
            'message' => $global['message'],
            'by_session' => $bySession,
        ];
    }

    /**
     * Save rule configuration and opt-in start/stop corresponding Aiograpi webhook.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveAndSyncRule(
        InstagramConnection $conn,
        string $type,
        array $data,
        string $webhookUrl,
        ?User $actor = null
    ): IgAutomationRule {
        if (! in_array($type, [
            IgAutomationRule::TYPE_NEW_FOLLOWER,
            IgAutomationRule::TYPE_AUTO_REPLY_DM,
            IgAutomationRule::TYPE_SCROLL_LIKE,
            IgAutomationRule::TYPE_AUTO_GROWTH,
        ], true)) {
            throw new RuntimeException('Tipe automation Instagram tidak valid.');
        }

        $enable = (bool) ($data['is_enabled'] ?? false);
        if ($type === IgAutomationRule::TYPE_SCROLL_LIKE) {
            return $this->saveScrollLikeRule($conn, $data, $enable, $actor);
        }
        if ($type === IgAutomationRule::TYPE_AUTO_GROWTH) {
            return $this->saveAutoGrowthRule($conn, $data, $enable, $actor);
        }

        $replyMode = ($data['reply_mode'] ?? 'template') === 'agent' && $type === IgAutomationRule::TYPE_AUTO_REPLY_DM
            ? 'agent'
            : 'template';

        $variants = array_values(array_filter(
            array_map(fn ($v) => trim((string) $v), (array) ($data['message_variants'] ?? [])),
            fn (string $v) => $v !== ''
        ));
        $tplId = ! empty($data['wa_template_id']) ? (int) $data['wa_template_id'] : null;
        $agentId = ! empty($data['agent_id']) ? (int) $data['agent_id'] : null;

        if ($enable) {
            if ($conn->status !== 'active') {
                throw new RuntimeException('Akun Instagram Aiograpi @'.($conn->username ?: $conn->session_name).' tidak aktif atau sedang dikarantina. Perbaiki di halaman Akun terlebih dahulu.');
            }
            if ($replyMode === 'agent' && $agentId === null) {
                throw new RuntimeException('Pilih Agent AI yang akan digunakan untuk Auto Respon DM.');
            }
            if ($replyMode === 'template' && $tplId === null && $variants === []) {
                throw new RuntimeException('Isi minimal 1 varian pesan balasan atau pilih Template.');
            }
        }

        $keywords = array_values(array_filter(
            array_map('trim', (array) ($data['keyword_filters'] ?? [])),
            fn (string $k) => $k !== ''
        ));

        /** @var IgAutomationRule $rule */
        $rule = IgAutomationRule::query()->firstOrNew([
            'instagram_connection_id' => $conn->id,
            'type' => $type,
        ]);

        if (! $rule->exists || trim((string) $rule->webhook_secret) === '') {
            $rule->webhook_secret = 'whsec_'.Str::random(36);
        }

        $rule->fill([
            'workspace_id' => $conn->workspace_id,
            'user_id' => $rule->user_id ?: $actor?->id,
            'reply_mode' => $replyMode,
            'agent_id' => $replyMode === 'agent' ? $agentId : null,
            'wa_template_id' => $replyMode === 'template' ? $tplId : null,
            'message_variants' => $variants !== [] ? $variants : null,
            'keyword_filters' => $keywords !== [] ? $keywords : null,
            'interval_minutes' => max(5, min(1440, (int) ($data['interval_minutes'] ?? 60))),
            'fetch_amount' => max(10, min(200, (int) ($data['fetch_amount'] ?? 50))),
            'seed_existing' => array_key_exists('seed_existing', $data) ? (bool) $data['seed_existing'] : true,
            'ignore_self' => array_key_exists('ignore_self', $data) ? (bool) $data['ignore_self'] : true,
            'skip_already_dmed' => array_key_exists('skip_already_dmed', $data) ? (bool) $data['skip_already_dmed'] : true,
            'cooldown_minutes' => max(0, min(10080, (int) ($data['cooldown_minutes'] ?? ($replyMode === 'agent' ? 0 : 1440)))),
        ]);
        $rule->save();

        // Sync opt-in webhook state on Aiograpi server
        if ($enable) {
            $syncRes = $type === IgAutomationRule::TYPE_NEW_FOLLOWER
                ? $this->aiograpi->startFollowersWebhook(
                    $conn,
                    $webhookUrl,
                    $rule->webhook_secret,
                    (int) $rule->interval_minutes,
                    (int) $rule->fetch_amount,
                    (bool) $rule->seed_existing
                )
                : $this->aiograpi->startRealtimeWebhook(
                    $conn,
                    $webhookUrl,
                    $rule->webhook_secret,
                    (bool) $rule->ignore_self
                );

            if (! $syncRes['ok']) {
                $rule->update([
                    'is_enabled' => false,
                    'last_error' => $syncRes['message'],
                ]);

                throw new RuntimeException('Gagal mengaktifkan webhook di Aiograpi: '.$syncRes['message']);
            }

            $rule->update([
                'is_enabled' => true,
                'last_error' => null,
            ]);
        } else {
            $stopRes = $type === IgAutomationRule::TYPE_NEW_FOLLOWER
                ? $this->aiograpi->stopFollowersWebhook($conn)
                : $this->aiograpi->stopRealtimeWebhook($conn);

            $rule->update([
                'is_enabled' => false,
                'last_error' => $stopRes['ok'] ? null : ('Catatan stop server: '.$stopRes['message']),
            ]);
        }

        return $rule->fresh();
    }

    /**
     * Handle incoming Aiograpi webhook (`dm.message` or `follower.new`).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function handleWebhook(
        array $payload,
        ?string $signatureHeader = null,
        ?string $eventHeader = null,
        string $rawBody = ''
    ): array {
        $event = strtolower(trim((string) ($payload['event'] ?? $eventHeader ?? '')));
        $sessionName = trim((string) ($payload['session_name'] ?? ''));

        if ($event === 'session.issue' && $sessionName !== '') {
            return $this->handleSessionIssueWebhook($payload, $sessionName, $signatureHeader, $rawBody);
        }

        if (! IgAutomationRule::tableReady() || ! IgAutomationLog::tableReady()) {
            return ['ok' => true, 'ignored' => 'tables_not_ready'];
        }

        if ($sessionName === '' || ! in_array($event, ['follower.new', 'dm.message'], true)) {
            return ['ok' => true, 'ignored' => 'unsupported_event_or_session'];
        }

        $conn = InstagramConnection::query()->where('session_name', $sessionName)->first();
        if (! $conn) {
            return ['ok' => true, 'ignored' => 'unknown_session'];
        }

        $ruleType = $event === 'follower.new'
            ? IgAutomationRule::TYPE_NEW_FOLLOWER
            : IgAutomationRule::TYPE_AUTO_REPLY_DM;

        /** @var IgAutomationRule|null $rule */
        $rule = IgAutomationRule::query()
            ->where('instagram_connection_id', $conn->id)
            ->where('type', $ruleType)
            ->first();

        if (! $rule || ! $rule->is_enabled) {
            return ['ok' => true, 'ignored' => 'rule_disabled'];
        }

        if (! $this->verifyWebhookSignature($rule, $signatureHeader, $rawBody)) {
            return ['ok' => false, 'error' => 'invalid_signature', 'status_code' => 401];
        }

        if ($conn->status !== 'active' || ($conn->cooldown_until && $conn->cooldown_until->isFuture())) {
            $msg = 'Akun @'.($conn->username ?: $conn->session_name).' tidak aktif atau dalam masa karantina.';
            $rule->update(['last_error' => $msg]);

            return ['ok' => true, 'ignored' => 'connection_unavailable', 'message' => $msg];
        }

        return $event === 'follower.new'
            ? $this->processNewFollowerEvent($conn, $rule, $payload)
            : $this->processIncomingDmEvent($conn, $rule, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function processNewFollowerEvent(InstagramConnection $conn, IgAutomationRule $rule, array $payload): array
    {
        $f = is_array($payload['follower'] ?? null) ? $payload['follower'] : [];
        $igUserId = trim((string) ($f['pk'] ?? $f['id'] ?? $f['user_id'] ?? ''));
        $username = ltrim(trim((string) ($f['username'] ?? '')), '@');
        $fullName = trim((string) ($f['full_name'] ?? '')) ?: $username;

        if ($igUserId === '' && $username === '') {
            return ['ok' => true, 'ignored' => 'missing_follower_identity'];
        }

        if ($conn->ig_user_id && $igUserId === (string) $conn->ig_user_id) {
            return ['ok' => true, 'ignored' => 'self_follower'];
        }

        if ($this->isOptedOut($conn->workspace_id, $igUserId, $username)) {
            $this->logExecution($rule, $conn, 'follower.new', null, $igUserId, $username, null, null, null, 'skipped', 'Masuk daftar abaikan (opt-out).');

            return ['ok' => true, 'status' => 'skipped', 'reason' => 'opted_out'];
        }

        if ($rule->skip_already_dmed && $this->wasAlreadyContacted($conn, $igUserId, $username)) {
            $this->logExecution($rule, $conn, 'follower.new', null, $igUserId, $username, null, null, null, 'skipped', 'Sudah pernah di-DM oleh akun/sesi ini sebelumnya.');

            return ['ok' => true, 'status' => 'skipped', 'reason' => 'already_dmed'];
        }

        $replyText = $this->renderRuleTemplateText($rule, $conn, $fullName, $username);
        if ($replyText === '') {
            $this->logExecution($rule, $conn, 'follower.new', null, $igUserId, $username, null, null, null, 'skipped', 'Teks sambutan kosong.');

            return ['ok' => true, 'status' => 'skipped', 'reason' => 'empty_reply'];
        }

        $kwargs = ['text' => $replyText];
        if (ctype_digit($igUserId)) {
            $kwargs['user_ids'] = [(int) $igUserId];
        } else {
            return ['ok' => true, 'ignored' => 'non_numeric_follower_id'];
        }

        $sendRes = $this->aiograpi->callMethod('direct_send', $conn->session_name, [], $kwargs, true, $conn->proxy);
        if ($sendRes['ok'] ?? false) {
            $rule->update(['last_triggered_at' => now(), 'last_error' => null]);
            $this->logExecution($rule, $conn, 'follower.new', null, $igUserId, $username, null, '@'.$username.' follow akun ini', $replyText, 'sent');

            return ['ok' => true, 'status' => 'sent', 'reply' => $replyText];
        }

        $errMsg = (string) ($sendRes['message'] ?? 'Gagal mengirim welcome DM ke follower baru.');
        $finalErr = $this->handleWebhookSendFailure($conn, $rule, $errMsg);
        $this->logExecution($rule, $conn, 'follower.new', null, $igUserId, $username, null, '@'.$username.' follow akun ini', $replyText, 'failed', $finalErr);

        return ['ok' => false, 'status' => 'failed', 'error' => $finalErr];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function processIncomingDmEvent(InstagramConnection $conn, IgAutomationRule $rule, array $payload): array
    {
        $p = is_array($payload['payload'] ?? null) ? $payload['payload'] : $payload;
        $senderId = trim((string) (
            $p['user_id']
            ?? $p['sender_id']
            ?? $p['from_user_id']
            ?? data_get($p, 'sender.pk')
            ?? data_get($p, 'user.pk')
            ?? ''
        ));
        $threadId = trim((string) ($p['thread_id'] ?? $p['thread_pk'] ?? ''));
        $username = ltrim(trim((string) ($p['username'] ?? $p['sender_username'] ?? data_get($p, 'sender.username') ?? data_get($p, 'user.username') ?? '')), '@');
        $fullName = trim((string) ($p['full_name'] ?? $p['sender_name'] ?? data_get($p, 'sender.full_name') ?? '')) ?: ($username !== '' ? $username : 'Kak');
        $itemId = trim((string) ($p['item_id'] ?? $p['id'] ?? $p['message_id'] ?? ''));
        $isSelf = (bool) ($p['is_sent_by_viewer'] ?? $p['from_me'] ?? false)
            || ($rule->ignore_self && $conn->ig_user_id && $senderId !== '' && $senderId === (string) $conn->ig_user_id);

        if ($isSelf) {
            return ['ok' => true, 'ignored' => 'self_message'];
        }

        $text = trim((string) ($p['text'] ?? $p['message'] ?? $p['body'] ?? data_get($p, 'item.text') ?? ''));
        if ($text === '') {
            return ['ok' => true, 'ignored' => 'empty_text_dm'];
        }

        if ($itemId !== '' && IgAutomationLog::query()->where('instagram_connection_id', $conn->id)->where('external_item_id', $itemId)->exists()) {
            return ['ok' => true, 'duplicate' => true];
        }

        if ($this->isOptedOut($conn->workspace_id, $senderId, $username)) {
            $this->logExecution($rule, $conn, 'dm.message', $itemId ?: null, $senderId ?: null, $username ?: null, $threadId ?: null, $text, null, 'skipped', 'Pengirim berada di daftar abaikan (opt-out).');

            return ['ok' => true, 'status' => 'skipped', 'reason' => 'opted_out'];
        }

        // Optional keyword filter: if set, incoming DM must contain at least one keyword
        $keywords = is_array($rule->keyword_filters) ? array_values(array_filter(array_map('trim', $rule->keyword_filters))) : [];
        if ($keywords !== []) {
            $matched = false;
            foreach ($keywords as $kw) {
                if (mb_stripos($text, $kw) !== false) {
                    $matched = true;
                    break;
                }
            }
            if (! $matched) {
                $this->logExecution($rule, $conn, 'dm.message', $itemId ?: null, $senderId ?: null, $username ?: null, $threadId ?: null, $text, null, 'skipped', 'Tidak cocok dengan filter keyword.');

                return ['ok' => true, 'status' => 'skipped', 'reason' => 'keyword_mismatch'];
            }
        }

        // Cooldown guard per sender/thread so automated responses don't rapid-fire loop
        if ($rule->cooldown_minutes > 0 && ($senderId !== '' || $threadId !== '')) {
            $recentSent = IgAutomationLog::query()
                ->where('rule_id', $rule->id)
                ->where('status', 'sent')
                ->where('executed_at', '>=', now()->subMinutes((int) $rule->cooldown_minutes))
                ->where(function ($q) use ($senderId, $threadId): void {
                    if ($senderId !== '') {
                        $q->orWhere('actor_ig_user_id', $senderId);
                    }
                    if ($threadId !== '') {
                        $q->orWhere('thread_id', $threadId);
                    }
                })
                ->exists();
            if ($recentSent) {
                $this->logExecution($rule, $conn, 'dm.message', $itemId ?: null, $senderId ?: null, $username ?: null, $threadId ?: null, $text, null, 'skipped', "Menunggu jeda cooldown {$rule->cooldown_minutes} menit untuk pengirim ini.");

                return ['ok' => true, 'status' => 'skipped', 'reason' => 'cooldown'];
            }
        }

        // Build reply via Agent AI or Template
        $replyText = '';
        if ($rule->reply_mode === 'agent' && $rule->agent_id && Agent::tableReady()) {
            $agent = Agent::query()->find($rule->agent_id);
            if (! $agent || ! $agent->is_active) {
                $this->logExecution($rule, $conn, 'dm.message', $itemId ?: null, $senderId ?: null, $username ?: null, $threadId ?: null, $text, null, 'skipped', 'Agent AI tidak ditemukan atau sedang nonaktif.');

                return ['ok' => true, 'status' => 'skipped', 'reason' => 'agent_inactive'];
            }

            $history = $this->buildDmHistoryForAgent($conn->id, $senderId, $threadId);
            $aiRes = $this->agentRunner->handleMessage(
                $agent,
                $text,
                'instagram_dm',
                $fullName,
                null,
                $history
            );

            if ($aiRes['status'] === 'handed_off') {
                $this->logExecution($rule, $conn, 'dm.message', $itemId ?: null, $senderId ?: null, $username ?: null, $threadId ?: null, $text, null, 'handed_off', (string) ($aiRes['handoff_reason'] ?? 'Diserahkan ke admin.'));

                return ['ok' => true, 'status' => 'handed_off', 'reason' => $aiRes['handoff_reason']];
            }
            if ($aiRes['status'] !== 'replied' || trim((string) ($aiRes['reply'] ?? '')) === '') {
                $err = (string) ($aiRes['reply'] ?: 'Agent AI gagal membuat balasan.');
                $this->logExecution($rule, $conn, 'dm.message', $itemId ?: null, $senderId ?: null, $username ?: null, $threadId ?: null, $text, null, 'failed', $err);

                return ['ok' => false, 'status' => 'failed', 'error' => $err];
            }

            $replyText = trim((string) $aiRes['reply']);
        } else {
            $replyText = $this->renderRuleTemplateText($rule, $conn, $fullName, $username);
        }

        if ($replyText === '') {
            $this->logExecution($rule, $conn, 'dm.message', $itemId ?: null, $senderId ?: null, $username ?: null, $threadId ?: null, $text, null, 'skipped', 'Teks balasan kosong.');

            return ['ok' => true, 'status' => 'skipped', 'reason' => 'empty_reply'];
        }

        $kwargs = ['text' => $replyText];
        if (ctype_digit($senderId)) {
            $kwargs['user_ids'] = [(int) $senderId];
        } elseif ($threadId !== '') {
            $kwargs['thread_ids'] = [$threadId];
        } else {
            $this->logExecution($rule, $conn, 'dm.message', $itemId ?: null, $senderId ?: null, $username ?: null, $threadId ?: null, $text, null, 'failed', 'Payload DM tidak menyertakan user_id maupun thread_id.');

            return ['ok' => false, 'status' => 'failed', 'error' => 'missing_recipient'];
        }

        $sendRes = $this->aiograpi->callMethod('direct_send', $conn->session_name, [], $kwargs, true, $conn->proxy);
        if ($sendRes['ok'] ?? false) {
            $rule->update(['last_triggered_at' => now(), 'last_error' => null]);
            $this->logExecution($rule, $conn, 'dm.message', $itemId ?: null, $senderId ?: null, $username ?: null, $threadId ?: null, $text, $replyText, 'sent');

            return ['ok' => true, 'status' => 'sent', 'reply' => $replyText];
        }

        $errMsg = (string) ($sendRes['message'] ?? 'Gagal membalas DM via Aiograpi.');
        $finalErr = $this->handleWebhookSendFailure($conn, $rule, $errMsg);
        $this->logExecution($rule, $conn, 'dm.message', $itemId ?: null, $senderId ?: null, $username ?: null, $threadId ?: null, $text, $replyText, 'failed', $finalErr);

        return ['ok' => false, 'status' => 'failed', 'error' => $finalErr];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{realtime: array<string, mixed>, followers: array<string, mixed>}
     */
    private function normalizeRemoteSessionStatus(array $entry): array
    {
        $cfg = is_array($entry['config'] ?? null) ? $entry['config'] : $entry;
        $rt = is_array($cfg['realtime'] ?? null) ? $cfg['realtime'] : [];
        $fl = is_array($cfg['followers'] ?? null) ? $cfg['followers'] : [];

        return [
            'realtime' => $rt,
            'followers' => $fl,
        ];
    }

    private function verifyWebhookSignature(IgAutomationRule $rule, ?string $signatureHeader, string $rawBody): bool
    {
        $secret = trim((string) $rule->webhook_secret);
        $sig = trim((string) ($signatureHeader ?? ''));

        if ($secret === '' || $sig === '') {
            // Allow if test/caller omitted signature header ONLY when secret is empty; enforce HMAC whenever header is provided or rule has secret
            return $secret === '';
        }

        $expected = 'sha256='.hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, strtolower($sig));
    }

    /**
     * Handle `event: "session.issue"` pushed by Aiograpi Alerts Webhook.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function handleSessionIssueWebhook(
        array $payload,
        string $sessionName,
        ?string $signatureHeader,
        string $rawBody
    ): array {
        $alertSecret = Schema::hasTable('settings')
            ? trim((string) Setting::getValue('instagram.aiograpi.alerts_secret', '', 0))
            : '';
        $sig = trim((string) ($signatureHeader ?? ''));

        if ($alertSecret !== '') {
            $expected = 'sha256='.hash_hmac('sha256', $rawBody, $alertSecret);
            if ($sig === '' || ! hash_equals($expected, strtolower($sig))) {
                return ['ok' => false, 'error' => 'invalid_signature', 'status_code' => 401];
            }
        }

        $issue = $this->aiograpi->extractStructuredIssue($payload);
        if ($issue === null) {
            $issue = [
                'error_type' => trim((string) ($payload['issue_type'] ?? 'SessionIssue')),
                'detail' => trim((string) ($payload['detail'] ?? 'Sesi akun Instagram bermasalah.')),
                'relogin_required' => ! empty($payload['relogin_required']),
                'challenge_required' => ! empty($payload['challenge_required']),
                'suspended' => ! empty($payload['suspended']),
            ];
        }

        $source = trim((string) ($payload['source'] ?? 'webhook:alerts'));
        $conn = $this->aiograpi->handleDetectedSessionIssue($sessionName, $issue, $source);

        if ($conn instanceof InstagramConnection) {
            $this->aiograpi->stopRealtimeWebhook($conn);
            $this->aiograpi->stopFollowersWebhook($conn);
        }

        return [
            'ok' => true,
            'event' => 'session.issue',
            'handled' => $conn !== null,
            'session_name' => $sessionName,
            'status' => $conn?->status,
        ];
    }

    private function renderRuleTemplateText(
        IgAutomationRule $rule,
        InstagramConnection $conn,
        string $fullName,
        string $username
    ): string {
        $rawTemplate = null;

        if ($rule->wa_template_id && WaTemplate::tableReady()) {
            $tpl = WaTemplate::query()->find($rule->wa_template_id);
            if ($tpl instanceof WaTemplate) {
                $rolled = $tpl->rollNext();
                if ($rolled !== null) {
                    $rawTemplate = $rolled['text'];
                }
            }
        }

        if ($rawTemplate === null) {
            $variants = array_values(array_filter(
                is_array($rule->message_variants) ? $rule->message_variants : [],
                fn ($v) => is_string($v) && trim($v) !== ''
            ));
            if ($variants === []) {
                return '';
            }
            $idx = ((int) $rule->last_variant_index + 1) % count($variants);
            $rawTemplate = $variants[$idx];
            $rule->update(['last_variant_index' => $idx]);
        }

        $cleanHandle = ltrim($username, '@');
        $displayName = trim($fullName) !== '' ? trim($fullName) : ($cleanHandle !== '' ? $cleanHandle : 'Kak');
        $normalizedTpl = str_ireplace(['@{{username}}', '@{{ username }}'], '{{username}}', $rawTemplate);

        return trim(WaTemplate::renderText($normalizedTpl, [
            'nama' => $displayName,
            'name' => $displayName,
            'full_name' => $displayName,
            'username' => $cleanHandle !== '' ? '@'.$cleanHandle : $displayName,
            'handle' => $cleanHandle,
            'akun' => '@'.($conn->username ?: $conn->session_name),
        ]));
    }

    /**
     * @return array<int, array{role: string, content: string}>
     */
    private function buildDmHistoryForAgent(int $connId, string $senderId, string $threadId): array
    {
        if ($senderId === '' && $threadId === '') {
            return [];
        }

        $recent = IgAutomationLog::query()
            ->where('instagram_connection_id', $connId)
            ->where('event_type', 'dm.message')
            ->where('status', 'sent')
            ->where(function ($q) use ($senderId, $threadId): void {
                if ($senderId !== '') {
                    $q->orWhere('actor_ig_user_id', $senderId);
                }
                if ($threadId !== '') {
                    $q->orWhere('thread_id', $threadId);
                }
            })
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->reverse()
            ->values();

        $turns = [];
        foreach ($recent as $row) {
            if (trim((string) $row->incoming_text) !== '') {
                $turns[] = ['role' => 'user', 'content' => trim((string) $row->incoming_text)];
            }
            if (trim((string) $row->reply_text) !== '') {
                $turns[] = ['role' => 'assistant', 'content' => trim((string) $row->reply_text)];
            }
        }

        return $turns;
    }

    private function isOptedOut(?string $workspaceId, string $igUserId, string $username): bool
    {
        if (! IgDmOptout::tableReady()) {
            return false;
        }
        $cleanUser = strtolower(ltrim(trim($username), '@'));

        return IgDmOptout::query()
            ->when($workspaceId !== null && $workspaceId !== '', fn ($q) => $q->where('workspace_id', $workspaceId))
            ->where(function ($q) use ($igUserId, $cleanUser): void {
                if ($igUserId !== '') {
                    $q->orWhere('ig_user_id', $igUserId);
                }
                if ($cleanUser !== '') {
                    $q->orWhereRaw('LOWER(username) = ?', [$cleanUser]);
                }
            })
            ->exists();
    }

    private function wasAlreadyContacted(InstagramConnection $conn, string $igUserId, string $username): bool
    {
        $cleanUser = strtolower(ltrim(trim($username), '@'));
        $workspaceId = $conn->workspace_id;

        if (IgAutomationLog::tableReady()) {
            $logged = IgAutomationLog::query()
                ->where('instagram_connection_id', $conn->id)
                ->when($workspaceId !== null && $workspaceId !== '', fn ($q) => $q->where('workspace_id', $workspaceId))
                ->where('status', 'sent')
                ->where(function ($q) use ($igUserId, $cleanUser): void {
                    if ($igUserId !== '') {
                        $q->orWhere('actor_ig_user_id', $igUserId);
                    }
                    if ($cleanUser !== '') {
                        $q->orWhereRaw('LOWER(actor_username) = ?', [$cleanUser]);
                    }
                })
                ->exists();
            if ($logged) {
                return true;
            }
        }

        if (IgDmTarget::tableReady()) {
            return IgDmTarget::query()
                ->where('sender_connection_id', $conn->id)
                ->when($workspaceId !== null && $workspaceId !== '', fn ($q) => $q->where('workspace_id', $workspaceId))
                ->where('status', 'sent')
                ->where(function ($q) use ($igUserId, $cleanUser): void {
                    if ($igUserId !== '') {
                        $q->orWhere('ig_user_id', $igUserId);
                    }
                    if ($cleanUser !== '') {
                        $q->orWhereRaw('LOWER(username) = ?', [$cleanUser]);
                    }
                })
                ->exists();
        }

        return false;
    }

    private function handleWebhookSendFailure(InstagramConnection $conn, IgAutomationRule $rule, string $errMsg): string
    {
        $classified = AiograpiService::classifyRestriction($errMsg);
        if (! $classified) {
            $rule->update(['last_error' => $errMsg]);

            return $errMsg;
        }

        $friendly = "[{$classified['short']}] {$errMsg} — {$classified['guide']}";
        $isHardLock = in_array($classified['type'], ['suspended', 'challenge', 'login'], true);

        $connUpdate = ['last_error' => $friendly];
        if ($isHardLock) {
            $connUpdate['status'] = $classified['type'] === 'suspended' ? 'suspended' : 'expired';
        }
        if (Schema::hasColumn('instagram_connections', 'suspended_reason')) {
            $connUpdate['suspended_reason'] = $errMsg;
        }
        if (Schema::hasColumn('instagram_connections', 'cooldown_until')) {
            $connUpdate['cooldown_until'] = now()->addHours($isHardLock ? 24 : 6);
        }
        $conn->update($connUpdate);
        Cache::flush();

        // Immediately stop Aiograpi webhooks & running DM campaigns for this connection
        $this->aiograpi->stopRealtimeWebhook($conn);
        $this->aiograpi->stopFollowersWebhook($conn);

        IgAutomationRule::query()
            ->where('instagram_connection_id', $conn->id)
            ->update([
                'is_enabled' => false,
                'last_error' => 'Auto-stop demi keamanan akun: '.$friendly,
            ]);

        if (IgDmCampaign::tableReady()) {
            IgDmCampaign::query()
                ->where('sender_connection_id', $conn->id)
                ->where('status', 'running')
                ->update([
                    'status' => 'error_paused',
                    'pause_reason' => 'Auto-pause demi keamanan akun: '.$friendly,
                    'next_run_at' => null,
                ]);
        }

        return $friendly;
    }

    private function logExecution(
        IgAutomationRule $rule,
        InstagramConnection $conn,
        string $eventType,
        ?string $externalItemId,
        ?string $actorIgId,
        ?string $actorUsername,
        ?string $threadId,
        ?string $incomingText,
        ?string $replyText,
        string $status,
        ?string $errorMessage = null
    ): void {
        IgAutomationLog::query()->create([
            'rule_id' => $rule->id,
            'instagram_connection_id' => $conn->id,
            'workspace_id' => $conn->workspace_id,
            'event_type' => $eventType,
            'external_item_id' => $externalItemId,
            'actor_ig_user_id' => $actorIgId,
            'actor_username' => $actorUsername,
            'thread_id' => $threadId,
            'incoming_text' => $incomingText,
            'reply_text' => $replyText,
            'status' => $status,
            'error_message' => $errorMessage,
            'executed_at' => now(),
        ]);
    }

    /**
     * Save or toggle an Instagram Scroll & Auto-Like rule (rate-limited + active hours + random delay).
     *
     * @param  array<string, mixed>  $data
     */
    private function saveScrollLikeRule(
        InstagramConnection $conn,
        array $data,
        bool $enable,
        ?User $actor = null
    ): IgAutomationRule {
        if ($enable && $conn->status !== 'active') {
            throw new RuntimeException('Akun Instagram Aiograpi @'.($conn->username ?: $conn->session_name).' tidak aktif atau sedang dikarantina.');
        }

        if ($enable && Schema::hasColumn('instagram_connections', 'cooldown_until') && $conn->cooldown_until && $conn->cooldown_until->isFuture()) {
            $untilWib = $conn->cooldown_until->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';
            throw new RuntimeException("Akun sedang dalam masa jeda keamanan hingga {$untilWib}.");
        }

        $source = strtolower(trim((string) ($data['scroll_source'] ?? 'feed')));
        if (! in_array($source, ['feed', 'explore', 'reels', 'hashtag'], true)) {
            $source = 'feed';
        }
        $hashtag = ltrim(trim((string) ($data['scroll_hashtag'] ?? '')), '#');
        if ($enable && $source === 'hashtag' && $hashtag === '') {
            throw new RuntimeException('Masukkan nama #hashtag untuk sumber scroll Hashtag.');
        }

        $maxHour = max(1, min(60, (int) ($data['max_likes_per_hour'] ?? 10)));
        $minHour = array_key_exists('min_likes_per_hour', $data) && $data['min_likes_per_hour'] !== null && $data['min_likes_per_hour'] !== ''
            ? max(1, min($maxHour, (int) $data['min_likes_per_hour']))
            : $maxHour;
        $maxDay = max(1, min(500, (int) ($data['max_likes_per_day'] ?? 60)));
        $minDay = array_key_exists('min_likes_per_day', $data) && $data['min_likes_per_day'] !== null && $data['min_likes_per_day'] !== ''
            ? max(1, min($maxDay, (int) $data['min_likes_per_day']))
            : $maxDay;
        $minDelay = max(30, min(3600, (int) ($data['delay_min_seconds'] ?? 180)));
        $maxDelay = max($minDelay, min(7200, (int) ($data['delay_max_seconds'] ?? 480)));

        $activeHoursEnabled = array_key_exists('active_hours_enabled', $data) ? (bool) $data['active_hours_enabled'] : true;
        $startTime = $this->normalizeTimeHhMm((string) ($data['active_start_time'] ?? '08:00'), '08:00');
        $endTime = $this->normalizeTimeHhMm((string) ($data['active_end_time'] ?? '21:00'), '21:00');
        $aiFilterEnabled = ! empty($data['ai_filter_enabled']);
        $aiFilterPrompt = trim((string) ($data['ai_filter_prompt'] ?? ''));
        $aiMinScore = max(1, min(100, (int) ($data['ai_min_score'] ?? 70)));
        $blacklist = array_values(array_filter(array_map(
            fn ($v) => mb_strtolower(trim((string) $v)),
            (array) ($data['blacklist_keywords'] ?? [])
        )));

        /** @var IgAutomationRule $rule */
        $rule = IgAutomationRule::query()->firstOrNew([
            'instagram_connection_id' => $conn->id,
            'type' => IgAutomationRule::TYPE_SCROLL_LIKE,
        ]);

        if (! $rule->exists || trim((string) $rule->webhook_secret) === '') {
            $rule->webhook_secret = 'whsec_'.Str::random(36);
        }

        $fill = [
            'workspace_id' => $conn->workspace_id,
            'user_id' => $rule->user_id ?: $actor?->id,
            'reply_mode' => 'template',
            'agent_id' => null,
            'wa_template_id' => null,
            'is_enabled' => $enable,
            'last_error' => null,
            'scroll_source' => $source,
            'scroll_hashtag' => $source === 'hashtag' ? $hashtag : null,
            'max_likes_per_hour' => $maxHour,
            'max_likes_per_day' => $maxDay,
            'delay_min_seconds' => $minDelay,
            'delay_max_seconds' => $maxDelay,
            'active_hours_enabled' => $activeHoursEnabled,
            'active_start_time' => $startTime,
            'active_end_time' => $endTime,
            'ai_filter_enabled' => $aiFilterEnabled,
            'ai_filter_prompt' => $aiFilterPrompt !== '' ? $aiFilterPrompt : null,
            'ai_min_score' => $aiMinScore,
            'blacklist_keywords' => $blacklist !== [] ? $blacklist : null,
            'skip_private_accounts' => array_key_exists('skip_private_accounts', $data) ? (bool) $data['skip_private_accounts'] : true,
            'scroll_cursor' => $rule->scroll_source === $source ? $rule->scroll_cursor : null,
            'next_run_at' => $enable ? now() : null,
        ];
        if (Schema::hasColumn('ig_automation_rules', 'min_likes_per_hour')) {
            $fill['min_likes_per_hour'] = $minHour;
            $fill['min_likes_per_day'] = $minDay;
            $fill['daily_rate_state'] = null;
        }
        $rule->fill($fill);
        $rule->save();

        return $rule->fresh();
    }

    /**
     * Save or toggle an AI-filtered Auto-Follow & Auto-Like rule with automated Target Group management.
     *
     * @param  array<string, mixed>  $data
     */
    private function saveAutoGrowthRule(
        InstagramConnection $conn,
        array $data,
        bool $enable,
        ?User $actor = null
    ): IgAutomationRule {
        if ($enable && $conn->status !== 'active') {
            throw new RuntimeException('Akun Instagram Aiograpi @'.($conn->username ?: $conn->session_name).' tidak aktif atau sedang dikarantina.');
        }

        if ($enable && Schema::hasColumn('instagram_connections', 'cooldown_until') && $conn->cooldown_until && $conn->cooldown_until->isFuture()) {
            $untilWib = $conn->cooldown_until->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';
            throw new RuntimeException("Akun sedang dalam masa jeda keamanan hingga {$untilWib}.");
        }

        $rawActions = is_array($data['growth_actions'] ?? null) ? $data['growth_actions'] : [];
        $doFollow = array_key_exists('follow', $rawActions) ? (bool) $rawActions['follow'] : true;
        $doLike = array_key_exists('like', $rawActions) ? (bool) $rawActions['like'] : true;
        if ($enable && ! $doFollow && ! $doLike) {
            throw new RuntimeException('Pilih minimal 1 aksi (Auto Follow dan/atau Auto Like).');
        }

        $allowedSources = array_keys(IgDmAutomationService::TARGET_SEARCH_SOURCES);
        $rawSources = is_array($data['discovery_sources'] ?? null) ? $data['discovery_sources'] : [];
        $cleanSources = [];
        foreach ($rawSources as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $kw = ltrim(trim((string) ($entry['keyword'] ?? '')), '# ');
            $src = trim((string) ($entry['source'] ?? 'hashtag_recent'));
            if (! in_array($src, $allowedSources, true)) {
                $src = 'hashtag_recent';
            }
            if ($kw !== '') {
                $cleanSources[] = ['keyword' => Str::limit($kw, 120, ''), 'source' => $src];
            }
        }

        $profile = $this->growthAdvisor->getProfile($conn->workspace_id);
        if ($cleanSources === [] && $profile && is_array($profile->suggested_keywords)) {
            foreach ($profile->suggested_keywords as $sug) {
                if (! is_array($sug)) {
                    continue;
                }
                $kw = ltrim(trim((string) ($sug['keyword'] ?? '')), '# ');
                $src = trim((string) ($sug['source'] ?? 'hashtag_recent'));
                if ($kw !== '') {
                    $cleanSources[] = [
                        'keyword' => Str::limit($kw, 120, ''),
                        'source' => in_array($src, $allowedSources, true) ? $src : 'hashtag_recent',
                    ];
                }
            }
        }

        $targetGroupId = ! empty($data['target_group_id']) ? (int) $data['target_group_id'] : null;
        if ($targetGroupId !== null && IgDmTargetGroup::tableReady()) {
            $groupExists = IgDmTargetGroup::query()
                ->accessibleBy($actor, $conn->workspace_id)
                ->whereKey($targetGroupId)
                ->exists();
            if (! $groupExists) {
                throw new RuntimeException('Grup Target yang dipilih tidak dapat diakses di workspace ini.');
            }
        }

        if ($enable && $cleanSources === [] && $targetGroupId === null) {
            throw new RuntimeException('Masukkan minimal 1 kata kunci target atau pilih Grup Target yang sudah ada.');
        }

        $aiEnabled = array_key_exists('ai_filter_enabled', $data) ? (bool) $data['ai_filter_enabled'] : true;
        $aiPrompt = trim((string) ($data['ai_filter_prompt'] ?? ''));
        if ($aiPrompt === '' && $profile) {
            $aiPrompt = $profile->buildDefaultRelevancePrompt();
        }
        $aiMinScore = max(1, min(100, (int) ($data['ai_min_score'] ?? 70)));
        $blacklist = array_values(array_filter(array_map(
            fn ($v) => mb_strtolower(trim((string) $v)),
            (array) ($data['blacklist_keywords'] ?? [])
        )));

        $maxFollowHour = max(1, min(30, (int) ($data['max_follows_per_hour'] ?? 5)));
        $maxFollowDay = max(1, min(150, (int) ($data['max_follows_per_day'] ?? 25)));
        $maxLikeHour = max(1, min(60, (int) ($data['max_likes_per_hour'] ?? 10)));
        $minLikeHour = array_key_exists('min_likes_per_hour', $data) && $data['min_likes_per_hour'] !== null && $data['min_likes_per_hour'] !== ''
            ? max(1, min($maxLikeHour, (int) $data['min_likes_per_hour']))
            : $maxLikeHour;
        $maxLikeDay = max(1, min(500, (int) ($data['max_likes_per_day'] ?? 60)));
        $minLikeDay = array_key_exists('min_likes_per_day', $data) && $data['min_likes_per_day'] !== null && $data['min_likes_per_day'] !== ''
            ? max(1, min($maxLikeDay, (int) $data['min_likes_per_day']))
            : $maxLikeDay;
        $likesPerTarget = max(1, min(3, (int) ($data['likes_per_target'] ?? 2)));
        $minDelay = max(45, min(3600, (int) ($data['delay_min_seconds'] ?? 180)));
        $maxDelay = max($minDelay, min(7200, (int) ($data['delay_max_seconds'] ?? 420)));
        $activeHoursEnabled = array_key_exists('active_hours_enabled', $data) ? (bool) $data['active_hours_enabled'] : true;
        $startTime = $this->normalizeTimeHhMm((string) ($data['active_start_time'] ?? '08:00'), '08:00');
        $endTime = $this->normalizeTimeHhMm((string) ($data['active_end_time'] ?? '21:00'), '21:00');
        $autoCreateGroup = array_key_exists('auto_create_group', $data) ? (bool) $data['auto_create_group'] : true;

        /** @var IgAutomationRule $rule */
        $rule = IgAutomationRule::query()->firstOrNew([
            'instagram_connection_id' => $conn->id,
            'type' => IgAutomationRule::TYPE_AUTO_GROWTH,
        ]);

        if (! $rule->exists || trim((string) $rule->webhook_secret) === '') {
            $rule->webhook_secret = 'whsec_'.Str::random(36);
        }

        $fill = [
            'workspace_id' => $conn->workspace_id,
            'user_id' => $rule->user_id ?: $actor?->id,
            'reply_mode' => 'template',
            'agent_id' => null,
            'wa_template_id' => null,
            'is_enabled' => $enable,
            'last_error' => null,
            'growth_actions' => ['follow' => $doFollow, 'like' => $doLike],
            'discovery_sources' => $cleanSources !== [] ? $cleanSources : null,
            'target_group_id' => $targetGroupId,
            'auto_create_group' => $autoCreateGroup,
            'ai_filter_enabled' => $aiEnabled,
            'ai_filter_prompt' => $aiPrompt !== '' ? $aiPrompt : null,
            'ai_min_score' => $aiMinScore,
            'blacklist_keywords' => $blacklist !== [] ? $blacklist : null,
            'min_followers' => isset($data['min_followers']) && $data['min_followers'] !== '' && $data['min_followers'] !== null
                ? max(0, (int) $data['min_followers'])
                : null,
            'max_followers' => isset($data['max_followers']) && $data['max_followers'] !== '' && $data['max_followers'] !== null
                ? max(0, (int) $data['max_followers'])
                : null,
            'skip_private_accounts' => array_key_exists('skip_private_accounts', $data) ? (bool) $data['skip_private_accounts'] : true,
            'max_follows_per_hour' => $maxFollowHour,
            'max_follows_per_day' => $maxFollowDay,
            'max_likes_per_hour' => $maxLikeHour,
            'max_likes_per_day' => $maxLikeDay,
            'likes_per_target' => $likesPerTarget,
            'delay_min_seconds' => $minDelay,
            'delay_max_seconds' => $maxDelay,
            'active_hours_enabled' => $activeHoursEnabled,
            'active_start_time' => $startTime,
            'active_end_time' => $endTime,
            'next_run_at' => $enable ? now() : null,
        ];
        if (Schema::hasColumn('ig_automation_rules', 'min_likes_per_hour')) {
            $fill['min_likes_per_hour'] = $minLikeHour;
            $fill['min_likes_per_day'] = $minLikeDay;
            $fill['daily_rate_state'] = null;
        }
        $rule->fill($fill);
        $rule->save();

        if ($rule->target_group_id === null && $autoCreateGroup && IgDmTargetGroup::tableReady()) {
            $group = $this->ensureGrowthTargetGroup($rule, $conn);
            if ($group) {
                $rule->target_group_id = $group->id;
                $rule->save();
            }
        }

        return $rule->fresh();
    }

    /**
     * Execute due Scroll & Auto-Like rules obeying active hours (WIB), hourly/daily caps, and randomized delays.
     *
     * @return array{processed: int, liked: int, skipped: int, failed: int}
     */
    public function processDueScrollLikeRules(?CarbonInterface $now = null): array
    {
        if (! IgAutomationRule::tableReady() || ! InstagramConnection::tableReady()) {
            return ['processed' => 0, 'liked' => 0, 'skipped' => 0, 'failed' => 0];
        }

        $appTz = (string) config('app.timezone', 'UTC');
        $now = ($now ? Carbon::instance($now) : now())->copy()->setTimezone($appTz);
        $summary = ['processed' => 0, 'liked' => 0, 'skipped' => 0, 'failed' => 0];

        $rules = IgAutomationRule::query()
            ->where('type', IgAutomationRule::TYPE_SCROLL_LIKE)
            ->where('is_enabled', true)
            ->where(function ($q) use ($now): void {
                $q->whereNull('next_run_at')->orWhere('next_run_at', '<=', $now);
            })
            ->with('connection')
            ->orderBy('next_run_at')
            ->get();

        foreach ($rules as $rule) {
            $summary['processed']++;
            $conn = $rule->connection;

            if (! $conn || $conn->status !== 'active') {
                $rule->update([
                    'is_enabled' => false,
                    'next_run_at' => null,
                    'last_error' => 'Akun Instagram tidak aktif.',
                ]);
                $summary['skipped']++;
                continue;
            }

            if (Schema::hasColumn('instagram_connections', 'cooldown_until') && $conn->cooldown_until && $conn->cooldown_until->isFuture()) {
                $rule->update(['next_run_at' => $conn->cooldown_until->copy()->addMinutes(5)]);
                $summary['skipped']++;
                continue;
            }

            if ($rule->active_hours_enabled && ! $this->isWithinActiveHours($rule, $now)) {
                $rule->update([
                    'next_run_at' => $this->nextActiveWindowStart($rule, $now)->addSeconds(random_int(15, 90)),
                ]);
                $summary['skipped']++;
                continue;
            }

            $likeCaps = $this->resolveEffectiveLikeCaps($rule, $now);

            $hourlyCount = $this->countScrollLikesSince($conn->id, $now->copy()->subHour());
            $maxHour = $likeCaps['hour_cap'];
            if ($hourlyCount >= $maxHour) {
                $oldest = IgAutomationLog::query()
                    ->where('instagram_connection_id', $conn->id)
                    ->where('event_type', 'scroll.like')
                    ->where('status', 'sent')
                    ->where('executed_at', '>=', $now->copy()->subHour())
                    ->orderBy('executed_at')
                    ->value('executed_at');

                $resumeAt = $oldest
                    ? Carbon::parse($oldest)->addHour()->addSeconds(random_int(30, 120))
                    : $now->copy()->addMinutes(10);

                $rule->update(['next_run_at' => $resumeAt]);
                $summary['skipped']++;
                continue;
            }

            $dayStartUtc = $now->copy()->setTimezone('Asia/Jakarta')->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
            $dailyCount = $this->countScrollLikesSince($conn->id, $dayStartUtc);
            $maxDay = $likeCaps['day_cap'];
            if ($dailyCount >= $maxDay) {
                $tomorrowWib = $now->copy()->setTimezone('Asia/Jakarta')->addDay()->startOfDay();
                $resumeWib = $this->parseTimeOnDateWib((string) ($rule->active_start_time ?: '08:00'), $tomorrowWib);
                $rule->update([
                    'next_run_at' => $resumeWib->setTimezone(config('app.timezone', 'UTC'))->addSeconds(random_int(30, 120)),
                ]);
                $summary['skipped']++;
                continue;
            }

            $picked = $this->scrollAndPickUnlikedMedia($conn, $rule);
            if (! $picked['ok']) {
                $err = (string) ($picked['error'] ?? 'Gagal melakukan scroll feed Instagram.');
                $this->logExecution($rule, $conn, 'scroll.like', null, null, null, null, 'Scroll '.($rule->scroll_source ?: 'feed'), null, 'failed', $err);
                $this->handleWebhookSendFailure($conn, $rule, $err);
                $summary['failed']++;
                continue;
            }

            if (array_key_exists('next_cursor', $picked)) {
                $rule->scroll_cursor = $picked['next_cursor'];
            }

            $minDelay = max(30, (int) $rule->delay_min_seconds);
            $maxDelay = max($minDelay, (int) $rule->delay_max_seconds);
            $nextDelay = random_int($minDelay, $maxDelay);

            $candidate = $picked['candidate'] ?? null;
            if (! is_array($candidate)) {
                $rule->last_triggered_at = $now;
                $rule->last_error = null;
                $rule->next_run_at = $now->copy()->addSeconds(min($nextDelay, 300));
                $rule->save();
                $summary['skipped']++;
                continue;
            }

            $likeRes = $this->aiograpi->callMethod(
                'media_like',
                $conn->session_name,
                [],
                ['media_id' => $candidate['media_id']],
                true,
                $conn->proxy
            );

            if (! $likeRes['ok']) {
                $err = (string) ($likeRes['message'] ?? 'Gagal melakukan media_like.');
                $this->logExecution(
                    $rule,
                    $conn,
                    'scroll.like',
                    $candidate['media_id'],
                    $candidate['author_pk'],
                    $candidate['author_username'],
                    null,
                    $candidate['context_label'],
                    null,
                    'failed',
                    $err
                );
                $this->handleWebhookSendFailure($conn, $rule, $err);
                $summary['failed']++;
                continue;
            }

            $postUrl = $candidate['code'] ? 'https://www.instagram.com/p/'.$candidate['code'].'/' : $candidate['media_id'];
            $this->logExecution(
                $rule,
                $conn,
                'scroll.like',
                $candidate['media_id'],
                $candidate['author_pk'],
                $candidate['author_username'],
                null,
                $candidate['context_label'],
                'Like otomatis -> '.$postUrl,
                'sent'
            );

            $rule->last_triggered_at = $now;
            $rule->last_error = null;
            $rule->next_run_at = $now->copy()->addSeconds($nextDelay);
            $rule->save();

            $summary['liked']++;
        }

        return $summary;
    }

    public function isWithinActiveHours(IgAutomationRule $rule, ?CarbonInterface $now = null): bool
    {
        if (! $rule->active_hours_enabled) {
            return true;
        }

        $wib = ($now ? Carbon::instance($now) : now())->setTimezone('Asia/Jakarta');
        $cur = ((int) $wib->format('H')) * 60 + (int) $wib->format('i');
        $start = $this->minutesFromHhMm((string) ($rule->active_start_time ?: '08:00'));
        $end = $this->minutesFromHhMm((string) ($rule->active_end_time ?: '21:00'));

        if ($start === $end) {
            return true;
        }

        if ($start < $end) {
            return $cur >= $start && $cur <= $end;
        }

        // Overnight window e.g. 22:00 -> 05:00
        return $cur >= $start || $cur <= $end;
    }

    private function nextActiveWindowStart(IgAutomationRule $rule, Carbon $now): Carbon
    {
        $wibNow = $now->copy()->setTimezone('Asia/Jakarta');
        $startStr = (string) ($rule->active_start_time ?: '08:00');
        $candidate = $this->parseTimeOnDateWib($startStr, $wibNow);
        if ($candidate->lessThanOrEqualTo($wibNow)) {
            $candidate->addDay();
        }

        return $candidate->setTimezone(config('app.timezone', 'UTC'));
    }

    private function parseTimeOnDateWib(string $hhmm, Carbon $wibDate): Carbon
    {
        [$h, $m] = array_pad(array_map('intval', explode(':', $this->normalizeTimeHhMm($hhmm, '08:00'))), 2, 0);

        return $wibDate->copy()->setTimezone('Asia/Jakarta')->setTime($h, $m, 0);
    }

    private function minutesFromHhMm(string $hhmm): int
    {
        [$h, $m] = array_pad(array_map('intval', explode(':', $this->normalizeTimeHhMm($hhmm, '08:00'))), 2, 0);

        return ($h * 60) + $m;
    }

    private function normalizeTimeHhMm(string $val, string $fallback): string
    {
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($val), $m)) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }

        return $fallback;
    }

    private function countScrollLikesSince(int $connectionId, CarbonInterface $since): int
    {
        return IgAutomationLog::query()
            ->where('instagram_connection_id', $connectionId)
            ->where('event_type', 'scroll.like')
            ->where('status', 'sent')
            ->where('executed_at', '>=', $since)
            ->count();
    }

    /**
     * Call Aiograpi timeline/explore/reels/hashtag scroll endpoint and pick one unliked post.
     *
     * @return array{ok: bool, candidate?: array<string, mixed>|null, next_cursor?: string|null, error?: string}
     */
    private function scrollAndPickUnlikedMedia(InstagramConnection $conn, IgAutomationRule $rule): array
    {
        $source = (string) ($rule->scroll_source ?: 'feed');
        $cursor = trim((string) ($rule->scroll_cursor ?? ''));
        $method = 'get_timeline_feed';
        $kwargs = [];

        if ($source === 'reels') {
            $method = 'reels';
            $kwargs = ['amount' => 12, 'last_media_pk' => $cursor !== '' ? $cursor : 0];
        } elseif ($source === 'explore') {
            $method = 'explore_reels';
            $kwargs = ['amount' => 12, 'last_media_pk' => $cursor !== '' ? $cursor : 0];
        } elseif ($source === 'hashtag') {
            $tag = ltrim(trim((string) ($rule->scroll_hashtag ?? '')), '#');
            $method = 'hashtag_medias_recent';
            $kwargs = ['name' => $tag, 'amount' => 18];
        } else {
            $kwargs = $cursor !== ''
                ? ['reason' => 'paginating', 'max_id' => $cursor]
                : ['reason' => 'pull_to_refresh'];
        }

        $res = $this->aiograpi->callMethod($method, $conn->session_name, [], $kwargs, true, $conn->proxy);
        if (! $res['ok']) {
            return ['ok' => false, 'error' => $res['message'] ?? 'Scroll gagal.'];
        }

        $result = $res['result'];
        $nextCursor = null;
        if (is_array($result)) {
            $rawNext = $result['next_max_id'] ?? $result['last_media_pk'] ?? null;
            if (is_scalar($rawNext) && (string) $rawNext !== '' && (string) $rawNext !== '0') {
                $nextCursor = (string) $rawNext;
            }
        }

        $rawMedias = $this->extractMediaCandidatesFromScrollResult($result);
        if ($rawMedias === []) {
            $sessionIssueErr = $this->detectSessionIssueOnEmpty($conn, 'scroll:'.$method);
            if ($sessionIssueErr !== null) {
                return ['ok' => false, 'error' => $sessionIssueErr];
            }
            if ($cursor !== '') {
                // Reset pagination cursor for next scroll cycle when reaching end of page
                return ['ok' => true, 'candidate' => null, 'next_cursor' => null];
            }
        }

        $alreadyLikedIds = IgAutomationLog::query()
            ->where('instagram_connection_id', $conn->id)
            ->where('event_type', 'scroll.like')
            ->whereNotNull('external_item_id')
            ->latest('id')
            ->limit(300)
            ->pluck('external_item_id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $selfPk = trim((string) ($conn->ig_user_id ?? ''));
        $sourceLabel = match ($source) {
            'explore' => 'Explore',
            'reels' => 'Reels',
            'hashtag' => '#'.ltrim((string) $rule->scroll_hashtag, '#'),
            default => 'Beranda',
        };

        $eligible = [];
        foreach ($rawMedias as $m) {
            if (! is_array($m)) {
                continue;
            }
            if (! empty($m['ad_id']) || ! empty($m['is_ad']) || ! empty($m['injected'])) {
                continue;
            }
            if (! empty($m['has_liked'])) {
                continue;
            }

            $mediaId = trim((string) ($m['id'] ?? $m['pk'] ?? ''));
            if ($mediaId === '' || in_array($mediaId, $alreadyLikedIds, true)) {
                continue;
            }

            $userObj = is_array($m['user'] ?? null) ? $m['user'] : [];
            $authorPk = trim((string) ($userObj['pk'] ?? $m['user_id'] ?? ''));
            if ($selfPk !== '' && $authorPk === $selfPk) {
                continue;
            }

            $authorUsername = ltrim(trim((string) ($userObj['username'] ?? '')), '@');
            $code = trim((string) ($m['code'] ?? ''));
            $caption = '';
            if (is_string($m['caption_text'] ?? null)) {
                $caption = trim($m['caption_text']);
            } elseif (is_array($m['caption'] ?? null) && is_string($m['caption']['text'] ?? null)) {
                $caption = trim($m['caption']['text']);
            }

            $eligible[] = [
                'id' => $mediaId,
                'media_id' => $mediaId,
                'ig_user_id' => $authorPk !== '' ? $authorPk : $mediaId,
                'username' => $authorUsername !== '' ? $authorUsername : 'user_'.$authorPk,
                'full_name' => (string) ($userObj['full_name'] ?? $authorUsername),
                'biography' => (string) ($userObj['biography'] ?? ''),
                'caption' => $caption,
                'code' => $code,
                'author_pk' => $authorPk !== '' ? $authorPk : null,
                'author_username' => $authorUsername !== '' ? $authorUsername : null,
                'context_label' => 'Scroll '.$sourceLabel.($caption !== '' ? ': '.Str::limit($caption, 90) : ''),
            ];
        }

        if ($eligible === []) {
            return ['ok' => true, 'candidate' => null, 'next_cursor' => $nextCursor];
        }

        if ($rule->ai_filter_enabled || ! empty($rule->blacklist_keywords)) {
            $criteria = trim((string) ($rule->ai_filter_prompt ?? ''));
            if ($criteria === '') {
                $criteria = $this->growthAdvisor->getProfile($conn->workspace_id)?->buildDefaultRelevancePrompt() ?? '';
            }
            $evaluated = $this->growthAdvisor->evaluateCandidates($eligible, $criteria, $rule->user_id, [
                'blacklist_keywords' => $rule->blacklist_keywords ?? [],
                'skip_private' => false,
                'min_score' => (int) ($rule->ai_min_score ?? 70),
                'ai_enabled' => (bool) $rule->ai_filter_enabled && $criteria !== '',
                'strict_ai' => false,
            ]);
            $eligible = array_values(array_filter($evaluated, fn (array $item) => ! empty($item['ai_relevant'])));
            if ($eligible === []) {
                return ['ok' => true, 'candidate' => null, 'next_cursor' => $nextCursor];
            }
        }

        // Pick one candidate randomly from eligible posts so the order feels natural
        $chosen = $eligible[random_int(0, count($eligible) - 1)];
        if ($nextCursor === null && in_array($source, ['explore', 'reels'], true)) {
            $nextCursor = $chosen['media_id'];
        }

        return [
            'ok' => true,
            'candidate' => $chosen,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * Normalize media lists returned by `get_timeline_feed`, `explore_reels`, `reels`, or `hashtag_medias_recent`.
     *
     * @return array<int, array<string, mixed>>
     */
    private function extractMediaCandidatesFromScrollResult(mixed $result): array
    {
        if (! is_array($result)) {
            return [];
        }

        // Case 1: flat list of media objects (e.g. reels / explore_reels / hashtag_medias_recent)
        if (array_is_list($result)) {
            return array_values(array_filter($result, fn ($item) => is_array($item)));
        }

        $out = [];
        // Case 2: get_timeline_feed -> feed_items[].media_or_ad
        if (is_array($result['feed_items'] ?? null)) {
            foreach ($result['feed_items'] as $entry) {
                if (! is_array($entry)) {
                    continue;
                }
                $media = $entry['media_or_ad'] ?? $entry['media'] ?? $entry;
                if (is_array($media) && (isset($media['id']) || isset($media['pk']))) {
                    $out[] = $media;
                }
            }
        }

        // Case 3: items[] / medias[] / reels[]
        foreach (['items', 'medias', 'reels'] as $k) {
            if (is_array($result[$k] ?? null)) {
                foreach ($result[$k] as $entry) {
                    if (is_array($entry)) {
                        $media = $entry['media'] ?? $entry;
                        if (is_array($media) && (isset($media['id']) || isset($media['pk']))) {
                            $out[] = $media;
                        }
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Execute due Auto-Growth rules (Auto-Discovery -> AI Relevance Filter -> Auto Target Group -> Staged Follow & Like).
     *
     * @return array{processed: int, followed: int, liked: int, discovered: int, skipped: int, failed: int}
     */
    public function processDueAutoGrowthRules(?CarbonInterface $now = null): array
    {
        if (! IgAutomationRule::tableReady() || ! InstagramConnection::tableReady()) {
            return ['processed' => 0, 'followed' => 0, 'liked' => 0, 'discovered' => 0, 'skipped' => 0, 'failed' => 0];
        }

        $appTz = (string) config('app.timezone', 'UTC');
        $now = ($now ? Carbon::instance($now) : now())->copy()->setTimezone($appTz);
        $summary = ['processed' => 0, 'followed' => 0, 'liked' => 0, 'discovered' => 0, 'skipped' => 0, 'failed' => 0];

        $rules = IgAutomationRule::query()
            ->where('type', IgAutomationRule::TYPE_AUTO_GROWTH)
            ->where('is_enabled', true)
            ->where(function ($q) use ($now): void {
                $q->whereNull('next_run_at')->orWhere('next_run_at', '<=', $now);
            })
            ->with(['connection', 'user', 'targetGroup'])
            ->orderBy('next_run_at')
            ->get();

        foreach ($rules as $rule) {
            $summary['processed']++;
            $conn = $rule->connection;

            if (! $conn || $conn->status !== 'active') {
                $rule->update([
                    'is_enabled' => false,
                    'next_run_at' => null,
                    'last_error' => 'Akun Instagram tidak aktif.',
                ]);
                $summary['skipped']++;
                continue;
            }

            if (Schema::hasColumn('instagram_connections', 'cooldown_until') && $conn->cooldown_until && $conn->cooldown_until->isFuture()) {
                $rule->update(['next_run_at' => $conn->cooldown_until->copy()->addMinutes(5)]);
                $summary['skipped']++;
                continue;
            }

            if ($rule->active_hours_enabled && ! $this->isWithinActiveHours($rule, $now)) {
                $rule->update([
                    'next_run_at' => $this->nextActiveWindowStart($rule, $now)->addSeconds(random_int(20, 90)),
                ]);
                $summary['skipped']++;
                continue;
            }

            $actions = is_array($rule->growth_actions) ? $rule->growth_actions : ['follow' => true, 'like' => true];
            $wantFollow = ! empty($actions['follow']);
            $wantLike = ! empty($actions['like']);

            $dayStartUtc = $now->copy()->setTimezone('Asia/Jakarta')->startOfDay()->setTimezone($appTz);
            $canFollow = $wantFollow
                && $this->countGrowthEventsSince($conn->id, 'growth.follow', $now->copy()->subHour()) < max(1, (int) ($rule->max_follows_per_hour ?? 5))
                && $this->countGrowthEventsSince($conn->id, 'growth.follow', $dayStartUtc) < max(1, (int) ($rule->max_follows_per_day ?? 25));

            $likeCaps = $this->resolveEffectiveLikeCaps($rule, $now);
            $likeHourCount = $this->countGrowthEventsSince($conn->id, 'growth.like', $now->copy()->subHour());
            $likeDayCount = $this->countGrowthEventsSince($conn->id, 'growth.like', $dayStartUtc);
            $likeBudgetNow = min(
                max(0, $likeCaps['hour_cap'] - $likeHourCount),
                max(0, $likeCaps['day_cap'] - $likeDayCount)
            );
            $canLike = $wantLike && $likeBudgetNow > 0;

            if (! $canFollow && ! $canLike) {
                $rule->update(['next_run_at' => $now->copy()->addMinutes(12)->addSeconds(random_int(10, 60))]);
                $summary['skipped']++;
                continue;
            }

            $group = $this->ensureGrowthTargetGroup($rule, $conn);
            if (! $group) {
                $rule->update([
                    'last_error' => 'Grup Target belum tersedia dan auto-create grup dinonaktifkan.',
                    'next_run_at' => $now->copy()->addMinutes(15),
                ]);
                $summary['skipped']++;
                continue;
            }

            // Refill group automatically when ready unengaged candidates drop below 3
            $readyCount = $group->items()
                ->where('is_selected', true)
                ->whereNull('engaged_at')
                ->count();

            if ($readyCount < 3 && is_array($rule->discovery_sources) && $rule->discovery_sources !== []) {
                $refill = $this->replenishGrowthTargetGroup($rule, $conn, $group);
                $summary['discovered'] += $refill['saved'];
                if (! $refill['ok'] && $readyCount === 0) {
                    $rule->update([
                        'last_error' => $refill['error'] ?? 'Pencarian & filter AI sementara gagal.',
                        'next_run_at' => $now->copy()->addMinutes(10),
                    ]);
                    if (! empty($refill['fatal_error'])) {
                        $this->handleWebhookSendFailure($conn, $rule, (string) $refill['fatal_error']);
                        $summary['failed']++;
                    } else {
                        $summary['skipped']++;
                    }
                    continue;
                }
            }

            /** @var IgDmTargetGroupItem|null $item */
            $item = $group->items()
                ->where('is_selected', true)
                ->whereNull('engaged_at')
                ->orderBy('id')
                ->first();

            $minDelay = max(45, (int) ($rule->delay_min_seconds ?? 180));
            $maxDelay = max($minDelay, (int) ($rule->delay_max_seconds ?? 420));

            if (! $item) {
                $rule->update([
                    'last_triggered_at' => $now,
                    'last_error' => null,
                    'next_run_at' => $now->copy()->addSeconds(min($maxDelay, 600)),
                ]);
                $summary['skipped']++;
                continue;
            }

            $targetUserId = trim((string) $item->ig_user_id);
            if ($targetUserId === '' || str_starts_with($targetUserId, 'pending:') || ! ctype_digit($targetUserId)) {
                $infoRes = $this->aiograpi->callMethod(
                    'user_info_by_username',
                    $conn->session_name,
                    [],
                    ['username' => ltrim((string) $item->username, '@')],
                    true,
                    $conn->proxy
                );
                $resolvedPk = trim((string) data_get($infoRes, 'result.pk', data_get($infoRes, 'result.id', '')));
                if (! ($infoRes['ok'] ?? false) || $resolvedPk === '' || ! ctype_digit($resolvedPk)) {
                    $err = (string) ($infoRes['message'] ?? 'Gagal resolve ID target IG.');
                    $item->update(['engagement_status' => 'failed', 'engaged_at' => now()]);
                    $this->handleWebhookSendFailure($conn, $rule, $err);
                    $summary['failed']++;
                    continue;
                }
                $targetUserId = $resolvedPk;
                $item->update(['ig_user_id' => $targetUserId]);
            }

            $doneFollow = false;
            $doneLike = false;

            if ($canLike) {
                $mediasRes = $this->aiograpi->callMethod(
                    'user_medias',
                    $conn->session_name,
                    [],
                    ['user_id' => $targetUserId, 'amount' => 5],
                    true,
                    $conn->proxy
                );

                if ($mediasRes['ok'] ?? false) {
                    $medias = $this->extractMediaCandidatesFromScrollResult($mediasRes['result'] ?? []);
                    $unliked = array_values(array_filter($medias, fn (array $m) => empty($m['has_liked']) && ! empty($m['id'] ?? $m['pk'] ?? null)));
                    $maxPosts = max(1, min(3, (int) ($rule->likes_per_target ?? 2), $likeBudgetNow));
                    $pickedMedias = array_slice($unliked, 0, $maxPosts);

                    foreach ($pickedMedias as $pm) {
                        $mid = (string) ($pm['id'] ?? $pm['pk']);
                        $likeRes = $this->aiograpi->callMethod(
                            'media_like',
                            $conn->session_name,
                            [],
                            ['media_id' => $mid],
                            true,
                            $conn->proxy
                        );
                        if ($likeRes['ok'] ?? false) {
                            $doneLike = true;
                            $summary['liked']++;
                            $this->logExecution(
                                $rule,
                                $conn,
                                'growth.like',
                                $mid,
                                $targetUserId,
                                $item->username,
                                null,
                                'AI Skor '.($item->ai_score ?? 100).': '.($item->ai_reason ?: 'Relevan'),
                                'Auto-Like postingan @'.$item->username,
                                'sent'
                            );
                        } else {
                            $err = (string) ($likeRes['message'] ?? 'Gagal media_like.');
                            $this->logExecution($rule, $conn, 'growth.like', $mid, $targetUserId, $item->username, null, $item->ai_reason, null, 'failed', $err);
                            $this->handleWebhookSendFailure($conn, $rule, $err);
                            if (! $rule->fresh()?->is_enabled) {
                                $summary['failed']++;
                                break 2;
                            }
                        }
                    }
                } elseif (AiograpiService::classifyRestriction((string) ($mediasRes['message'] ?? ''))) {
                    $err = (string) $mediasRes['message'];
                    $this->handleWebhookSendFailure($conn, $rule, $err);
                    $summary['failed']++;
                    continue;
                }
            }

            if ($canFollow) {
                $followRes = $this->aiograpi->callMethod(
                    'user_follow',
                    $conn->session_name,
                    [],
                    ['user_id' => $targetUserId],
                    true,
                    $conn->proxy
                );
                if ($followRes['ok'] ?? false) {
                    $doneFollow = true;
                    $summary['followed']++;
                    $this->logExecution(
                        $rule,
                        $conn,
                        'growth.follow',
                        null,
                        $targetUserId,
                        $item->username,
                        null,
                        'AI Skor '.($item->ai_score ?? 100).': '.($item->ai_reason ?: 'Relevan'),
                        'Auto-Follow @'.$item->username.' (masuk grup: '.$group->name.')',
                        'sent'
                    );
                } else {
                    $err = (string) ($followRes['message'] ?? 'Gagal user_follow.');
                    $this->logExecution($rule, $conn, 'growth.follow', null, $targetUserId, $item->username, null, $item->ai_reason, null, 'failed', $err);
                    $this->handleWebhookSendFailure($conn, $rule, $err);
                    $summary['failed']++;
                    continue;
                }
            }

            $item->update([
                'engagement_status' => match (true) {
                    $doneFollow && $doneLike => 'followed_liked',
                    $doneFollow => 'followed',
                    $doneLike => 'liked',
                    default => 'processed',
                },
                'engaged_at' => now(),
                'engaged_connection_id' => $conn->id,
            ]);

            $rule->update([
                'last_triggered_at' => $now,
                'last_error' => null,
                'next_run_at' => $now->copy()->addSeconds(random_int($minDelay, $maxDelay)),
            ]);
        }

        return $summary;
    }

    /**
     * Resolve organic per-hour and per-day like limits within [min..max] so hourly and daily totals vary naturally.
     *
     * @return array{hour_cap: int, day_cap: int}
     */
    public function resolveEffectiveLikeCaps(IgAutomationRule $rule, Carbon $now): array
    {
        $maxHour = max(1, min(60, (int) ($rule->max_likes_per_hour ?? 10)));
        $minHour = max(1, min($maxHour, (int) ($rule->min_likes_per_hour ?? $maxHour)));
        $maxDay = max(1, min(500, (int) ($rule->max_likes_per_day ?? 60)));
        $minDay = max(1, min($maxDay, (int) ($rule->min_likes_per_day ?? $maxDay)));

        $wib = $now->copy()->setTimezone('Asia/Jakarta');
        $wibDay = $wib->format('Y-m-d');
        $wibHour = $wib->format('Y-m-d H');

        $state = is_array($rule->daily_rate_state) ? $rule->daily_rate_state : [];
        $dirty = false;

        $dayCap = isset($state['day_cap']) ? (int) $state['day_cap'] : null;
        if (($state['day'] ?? '') !== $wibDay || $dayCap === null || $dayCap < $minDay || $dayCap > $maxDay) {
            $dayCap = $maxDay > $minDay ? random_int($minDay, $maxDay) : $maxDay;
            $state['day'] = $wibDay;
            $state['day_cap'] = $dayCap;
            $dirty = true;
        }

        $hourCap = isset($state['hour_cap']) ? (int) $state['hour_cap'] : null;
        if (($state['hour'] ?? '') !== $wibHour || $hourCap === null || $hourCap < $minHour || $hourCap > $maxHour) {
            $hourCap = $maxHour > $minHour ? random_int($minHour, $maxHour) : $maxHour;
            $state['hour'] = $wibHour;
            $state['hour_cap'] = $hourCap;
            $dirty = true;
        }

        if ($dirty && $rule->exists && Schema::hasColumn('ig_automation_rules', 'daily_rate_state')) {
            $rule->daily_rate_state = $state;
            $rule->save();
        }

        return [
            'hour_cap' => $hourCap,
            'day_cap' => $dayCap,
        ];
    }

    private function countGrowthEventsSince(int $connectionId, string $eventType, CarbonInterface $since): int
    {
        return IgAutomationLog::query()
            ->where('instagram_connection_id', $connectionId)
            ->where('event_type', $eventType)
            ->where('status', 'sent')
            ->where('executed_at', '>=', $since)
            ->count();
    }

    private function ensureGrowthTargetGroup(IgAutomationRule $rule, InstagramConnection $conn): ?IgDmTargetGroup
    {
        if (! IgDmTargetGroup::tableReady()) {
            return null;
        }

        if ($rule->target_group_id) {
            $existing = IgDmTargetGroup::query()->find($rule->target_group_id);
            if ($existing) {
                return $existing;
            }
        }

        if (! $rule->auto_create_group) {
            return null;
        }

        $firstKw = is_array($rule->discovery_sources) && ! empty($rule->discovery_sources[0]['keyword'])
            ? (string) $rule->discovery_sources[0]['keyword']
            : null;
        $firstSrc = is_array($rule->discovery_sources) && ! empty($rule->discovery_sources[0]['source'])
            ? (string) $rule->discovery_sources[0]['source']
            : 'hashtag_recent';

        $label = '@'.($conn->username ?: $conn->session_name);
        $group = IgDmTargetGroup::query()->create([
            'workspace_id' => $conn->workspace_id,
            'user_id' => $rule->user_id ?: $conn->user_id,
            'search_connection_id' => $conn->id,
            'name' => 'Auto Growth — '.$label.($firstKw ? ' ('.Str::limit($firstKw, 40, '').')' : ''),
            'keyword' => $firstKw,
            'search_source' => Str::limit($firstSrc, 40, ''),
        ]);

        $rule->update(['target_group_id' => $group->id]);

        return $group;
    }

    /**
     * Search the next discovery keyword and save only AI-approved relevant targets into the target group.
     *
     * @return array{ok: bool, saved: int, rejected: int, error?: string, fatal_error?: string}
     */
    private function replenishGrowthTargetGroup(IgAutomationRule $rule, InstagramConnection $conn, IgDmTargetGroup $group): array
    {
        $sources = array_values(array_filter(
            is_array($rule->discovery_sources) ? $rule->discovery_sources : [],
            fn ($s) => is_array($s) && trim((string) ($s['keyword'] ?? '')) !== ''
        ));

        if ($sources === []) {
            return ['ok' => false, 'saved' => 0, 'rejected' => 0, 'error' => 'Belum ada keyword discovery.'];
        }

        $idx = ((int) ($rule->discovery_cursor_index ?? 0)) % count($sources);
        $pick = $sources[$idx];
        $kw = trim((string) $pick['keyword']);
        $src = trim((string) ($pick['source'] ?? 'hashtag_recent'));

        $rule->update(['discovery_cursor_index' => ($idx + 1) % count($sources)]);

        try {
            $searchRes = $this->dmService->searchCandidatesWithMeta($conn, $kw, $src, 20, $conn->workspace_id);
        } catch (RuntimeException $e) {
            $msg = $e->getMessage();

            return [
                'ok' => false,
                'saved' => 0,
                'rejected' => 0,
                'error' => $msg,
                'fatal_error' => AiograpiService::classifyRestriction($msg) ? $msg : null,
            ];
        }

        $candidates = (array) ($searchRes['candidates'] ?? []);
        if ($candidates === []) {
            $sessionIssueErr = $this->detectSessionIssueOnEmpty($conn, 'growth:'.$src);
            if ($sessionIssueErr !== null) {
                return ['ok' => false, 'saved' => 0, 'rejected' => 0, 'error' => $sessionIssueErr, 'fatal_error' => $sessionIssueErr];
            }

            return ['ok' => true, 'saved' => 0, 'rejected' => 0];
        }

        $existingIds = $group->items()->pluck('ig_user_id')->map(fn ($id) => (string) $id)->all();
        $fresh = [];
        foreach ($candidates as $c) {
            $id = (string) ($c['ig_user_id'] ?? '');
            if ($id === '' || in_array($id, $existingIds, true)) {
                continue;
            }
            $fresh[] = $c;
        }

        if ($fresh === []) {
            return ['ok' => true, 'saved' => 0, 'rejected' => 0];
        }

        $criteria = trim((string) ($rule->ai_filter_prompt ?? ''));
        if ($criteria === '') {
            $criteria = $this->growthAdvisor->getProfile($conn->workspace_id)?->buildDefaultRelevancePrompt() ?? '';
        }

        try {
            $evaluated = $this->growthAdvisor->evaluateCandidates($fresh, $criteria, $rule->user_id, [
                'blacklist_keywords' => $rule->blacklist_keywords ?? [],
                'skip_private' => (bool) ($rule->skip_private_accounts ?? true),
                'min_followers' => $rule->min_followers,
                'max_followers' => $rule->max_followers,
                'min_score' => (int) ($rule->ai_min_score ?? 70),
                'ai_enabled' => (bool) ($rule->ai_filter_enabled ?? true) && $criteria !== '',
                'strict_ai' => (bool) ($rule->ai_filter_enabled ?? true) && $criteria !== '',
            ]);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'saved' => 0, 'rejected' => 0, 'error' => 'Filter AI gagal: '.$e->getMessage()];
        }

        $saved = 0;
        $rejected = 0;
        foreach ($evaluated as $item) {
            if (empty($item['ai_relevant'])) {
                $rejected++;
                continue;
            }

            IgDmTargetGroupItem::query()->updateOrCreate(
                ['group_id' => $group->id, 'ig_user_id' => (string) $item['ig_user_id']],
                [
                    'workspace_id' => $conn->workspace_id,
                    'username' => ltrim((string) ($item['username'] ?? ''), '@'),
                    'full_name' => (string) ($item['full_name'] ?? $item['username'] ?? ''),
                    'avatar_url' => $item['avatar_url'] ?? null,
                    'biography' => $item['biography'] ?? null,
                    'follower_count' => $item['follower_count'] ?? null,
                    'is_private' => (bool) ($item['is_private'] ?? false),
                    'is_verified' => (bool) ($item['is_verified'] ?? false),
                    'source_label' => ($item['source_label'] ?? $src).' · #'.$kw,
                    'is_selected' => true,
                    'ai_score' => (int) ($item['ai_score'] ?? 100),
                    'ai_reason' => Str::limit((string) ($item['ai_reason'] ?? ''), 250, ''),
                    'ai_relevant' => true,
                    'engagement_status' => 'pending',
                ]
            );
            $saved++;
        }

        $this->logExecution(
            $rule,
            $conn,
            'growth.discovery',
            (string) $group->id,
            null,
            null,
            null,
            "Keyword: {$kw} ({$src})",
            "Masuk grup \"{$group->name}\": {$saved} relevan, {$rejected} ditolak filter",
            'sent'
        );

        return ['ok' => true, 'saved' => $saved, 'rejected' => $rejected];
    }

    /**
     * When Aiograpi returns an empty feed/explore/search list with HTTP 200 (common on silently restricted accounts),
     * verify live session health via `/api/session/check` so suspensions/checkpoints are caught immediately.
     */
    private function detectSessionIssueOnEmpty(InstagramConnection $conn, string $source): ?string
    {
        $health = $this->aiograpi->checkSessionHealth($conn->session_name);
        if (! $health['relogin_required'] && ! $health['challenge_required'] && ! $health['suspended']) {
            return null;
        }

        $detail = (string) ($health['detail'] ?: ($health['error_type'] ?: 'Sesi Instagram terkena pembatasan atau butuh login ulang.'));
        $issue = [
            'error_type' => (string) ($health['error_type'] ?: ($health['suspended'] ? 'AccountSuspended' : ($health['challenge_required'] ? 'ChallengeRequired' : 'LoginRequired'))),
            'detail' => $detail,
            'relogin_required' => $health['relogin_required'],
            'challenge_required' => $health['challenge_required'],
            'suspended' => $health['suspended'],
        ];
        $this->aiograpi->handleDetectedSessionIssue($conn->session_name, $issue, $source);

        return $detail;
    }
}
