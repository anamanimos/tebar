<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\IgAutomationLog;
use App\Models\IgAutomationRule;
use App\Models\IgDmCampaign;
use App\Models\IgDmOptout;
use App\Models\IgDmTarget;
use App\Models\InstagramConnection;
use App\Models\User;
use App\Models\WaTemplate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class IgAutomationService
{
    public function __construct(
        private readonly AiograpiService $aiograpi,
        private readonly AgentRunnerService $agentRunner,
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
        if (! in_array($type, [IgAutomationRule::TYPE_NEW_FOLLOWER, IgAutomationRule::TYPE_AUTO_REPLY_DM], true)) {
            throw new RuntimeException('Tipe automation Instagram tidak valid.');
        }

        $enable = (bool) ($data['is_enabled'] ?? false);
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
        if (! IgAutomationRule::tableReady() || ! IgAutomationLog::tableReady()) {
            return ['ok' => true, 'ignored' => 'tables_not_ready'];
        }

        $event = strtolower(trim((string) ($payload['event'] ?? $eventHeader ?? '')));
        $sessionName = trim((string) ($payload['session_name'] ?? ''));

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

        if ($rule->skip_already_dmed && $this->wasAlreadyContacted($conn->workspace_id, $igUserId, $username)) {
            $this->logExecution($rule, $conn, 'follower.new', null, $igUserId, $username, null, null, null, 'skipped', 'Sudah pernah di-DM sebelumnya.');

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

    private function wasAlreadyContacted(?string $workspaceId, string $igUserId, string $username): bool
    {
        $cleanUser = strtolower(ltrim(trim($username), '@'));

        if (IgAutomationLog::tableReady()) {
            $logged = IgAutomationLog::query()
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
            $connUpdate['status'] = 'expired';
        }
        if (Schema::hasColumn('instagram_connections', 'suspended_reason')) {
            $connUpdate['suspended_reason'] = $errMsg;
        }
        if (Schema::hasColumn('instagram_connections', 'cooldown_until')) {
            $connUpdate['cooldown_until'] = now()->addHours($isHardLock ? 24 : 6);
        }
        $conn->update($connUpdate);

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
}
