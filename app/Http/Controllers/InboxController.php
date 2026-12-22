<?php

namespace App\Http\Controllers;

use App\Models\WhatsappConnection;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Services\GowaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class InboxController extends Controller
{
    public function __construct(
        private GowaService $gowaService,
    ) {}

    public function index(Request $request): View
    {
        return view('inbox', [
            'activeNav' => 'inbox',
            'payload' => ['source' => 'local'],
        ]);
    }

    public function conversations(Request $request): JsonResponse
    {
        if (! WhatsappConversation::tableReady()) {
            return response()->json([
                'ok' => true,
                'conversations' => [],
                'counts' => [
                    'open' => 0,
                    'needs_human' => 0,
                    'resolved' => 0,
                    'all' => 0,
                ],
            ]);
        }

        $user = $request->user();
        $workspaceId = $this->activeWorkspaceId($request);
        $status = (string) $request->query('status', WhatsappConversation::STATUS_OPEN);
        $search = trim((string) $request->query('q', ''));
        $connectionId = $request->integer('connection_id') ?: null;

        if ($request->boolean('refresh')) {
            $this->syncWorkspaceChatsFromGowa($workspaceId);
        }

        $baseQuery = WhatsappConversation::query()
            ->accessibleBy($user, $workspaceId)
            ->where('contact_jid', 'not like', '%@newsletter')
            ->where('contact_jid', 'not like', '%status@broadcast%');

        $counts = [
            'open' => (clone $baseQuery)->where('status', WhatsappConversation::STATUS_OPEN)->count(),
            'needs_human' => (clone $baseQuery)->where('status', WhatsappConversation::STATUS_NEEDS_HUMAN)->count(),
            'resolved' => (clone $baseQuery)->where('status', WhatsappConversation::STATUS_RESOLVED)->count(),
            'all' => (clone $baseQuery)->count(),
        ];

        $listQuery = (clone $baseQuery)->with('connection:id,device_id,display_name,phone');

        if ($connectionId !== null) {
            $listQuery->where('whatsapp_connection_id', $connectionId);
        }

        if ($status === 'group') {
            $listQuery->where('contact_jid', 'like', '%@g.us');
        } elseif (in_array($status, [
            WhatsappConversation::STATUS_OPEN,
            WhatsappConversation::STATUS_NEEDS_HUMAN,
            WhatsappConversation::STATUS_RESOLVED,
        ], true)) {
            $listQuery->where('status', $status);
        }

        if ($search !== '') {
            $listQuery->where(function ($q) use ($search): void {
                $q->where('contact_name', 'like', '%'.$search.'%')
                    ->orWhere('contact_phone', 'like', '%'.$search.'%')
                    ->orWhere('contact_jid', 'like', '%'.$search.'%')
                    ->orWhere('last_message_preview', 'like', '%'.$search.'%');
            });
        }

        $conversations = $listQuery
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->map(fn (WhatsappConversation $conv): array => $this->serializeConversation($conv))
            ->values();

        $connections = WhatsappConnection::query()
            ->where('status', 'active')
            ->when($workspaceId !== null, fn ($q) => $q->where('workspace_id', $workspaceId))
            ->orderBy('display_name')
            ->get(['id', 'display_name', 'phone'])
            ->map(fn (WhatsappConnection $c): array => [
                'id' => $c->id,
                'label' => $c->display_name ?: ($c->phone ? '+'.$c->phone : 'WhatsApp'),
            ])
            ->values();

        return response()->json([
            'ok' => true,
            'conversations' => $conversations,
            'counts' => $counts,
            'connections' => $connections,
        ]);
    }

    public function show(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        $this->authorizeConversation($request, $conversation);

        if ($conversation->unread_count > 0) {
            $conversation->update(['unread_count' => 0]);
        }

        $conversation->load('connection:id,device_id,display_name,phone');
        $messages = $conversation->messages()
            ->orderBy('sent_at')
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->map(fn (WhatsappMessage $msg): array => $this->serializeMessage($msg))
            ->values();

        return response()->json([
            'ok' => true,
            'conversation' => $this->serializeConversation($conversation),
            'messages' => $messages,
        ]);
    }

    public function reply(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        $this->authorizeConversation($request, $conversation);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4096'],
        ]);

        $text = trim((string) $validated['message']);
        if ($text === '') {
            return response()->json(['ok' => false, 'message' => 'Pesan tidak boleh kosong.'], 422);
        }

        $connection = $conversation->connection;
        if (! $connection) {
            return response()->json(['ok' => false, 'message' => 'Koneksi WhatsApp untuk percakapan ini tidak ditemukan.'], 404);
        }

        $recipient = $conversation->contact_phone ?: $conversation->contact_jid;

        try {
            $result = $this->gowaService->sendTextMessage($connection, $recipient, $text);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 502);
        }

        $now = now();
        $msg = WhatsappMessage::query()->create([
            'whatsapp_conversation_id' => $conversation->id,
            'external_id' => $result['message_id'],
            'direction' => 'outgoing',
            'sender_name' => $request->user()?->name ?: 'Admin',
            'body' => $text,
            'message_type' => 'text',
            'status' => 'sent',
            'sent_at' => $now,
        ]);

        $conversation->update([
            'last_message_preview' => Str::limit($text, 180),
            'last_message_at' => $now,
            'unread_count' => 0,
        ]);

        return response()->json([
            'ok' => true,
            'message' => $this->serializeMessage($msg),
            'conversation' => $this->serializeConversation($conversation->fresh('connection:id,device_id,display_name,phone')),
        ]);
    }

    public function updateStatus(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        $this->authorizeConversation($request, $conversation);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:open,needs_human,resolved'],
        ]);

        $conversation->update([
            'status' => $validated['status'],
        ]);

        return response()->json([
            'ok' => true,
            'conversation' => $this->serializeConversation($conversation->fresh('connection:id,device_id,display_name,phone')),
        ]);
    }

    /**
     * Public webhook endpoint for GOWA incoming/outgoing WhatsApp events.
     */
    public function gowaWebhook(Request $request): JsonResponse
    {
        if (! WhatsappConversation::tableReady() || ! WhatsappMessage::tableReady()) {
            return response()->json(['ok' => true, 'ignored' => 'tables_not_ready']);
        }

        $payload = $request->all();
        $event = strtolower((string) ($payload['event'] ?? $payload['type'] ?? 'message'));

        if ($event !== '' && ! str_contains($event, 'message')) {
            return response()->json(['ok' => true, 'ignored' => 'non_message_event']);
        }

        $deviceId = trim((string) (
            $payload['device_id']
            ?? data_get($payload, 'payload.device_id')
            ?? $request->header('X-Device-Id')
            ?? ''
        ));

        if ($deviceId === '') {
            return response()->json(['ok' => true, 'ignored' => 'missing_device_id']);
        }

        $connection = WhatsappConnection::query()
            ->where('device_id', $deviceId)
            ->first();

        if (! $connection) {
            return response()->json(['ok' => true, 'ignored' => 'unknown_device']);
        }

        $msgData = is_array($payload['payload'] ?? null) ? $payload['payload'] : $payload;
        $from = trim((string) ($msgData['from'] ?? $msgData['chat_id'] ?? $msgData['sender'] ?? ''));
        if ($from === '' || str_ends_with($from, '@newsletter') || str_contains($from, 'status@broadcast')) {
            return response()->json(['ok' => true, 'ignored' => 'unsupported_chat']);
        }

        $fromMe = (bool) ($msgData['from_me'] ?? $msgData['is_from_me'] ?? false);
        $direction = $fromMe ? 'outgoing' : 'incoming';

        $externalId = trim((string) ($msgData['id'] ?? $msgData['message_id'] ?? ''));
        $body = trim((string) (
            $msgData['body']
            ?? $msgData['text']
            ?? data_get($msgData, 'message.conversation')
            ?? data_get($msgData, 'message.extendedTextMessage.text')
            ?? ''
        ));

        $messageType = strtolower((string) ($msgData['type'] ?? 'text'));
        if ($body === '') {
            $body = $messageType !== 'text' && $messageType !== '' ? '['.ucfirst($messageType).']' : '';
        }
        if ($body === '') {
            return response()->json(['ok' => true, 'ignored' => 'empty_body']);
        }

        $phone = preg_replace('/\D+/', '', strtok($from, '@') ?: $from) ?: '';
        $pushName = trim((string) ($msgData['pushname'] ?? $msgData['sender_name'] ?? $msgData['name'] ?? ''));
        $sentAtRaw = $msgData['timestamp'] ?? $msgData['created_at'] ?? null;
        $sentAt = is_numeric($sentAtRaw)
            ? Carbon::createFromTimestamp((int) $sentAtRaw)
            : ($sentAtRaw ? Carbon::parse((string) $sentAtRaw) : now());

        $conversation = WhatsappConversation::query()->firstOrCreate(
            [
                'whatsapp_connection_id' => $connection->id,
                'contact_jid' => $from,
            ],
            [
                'workspace_id' => $connection->workspace_id,
                'contact_phone' => $phone !== '' ? $phone : null,
                'contact_name' => $pushName !== '' ? $pushName : ($phone !== '' ? '+'.$phone : $from),
                'status' => WhatsappConversation::STATUS_OPEN,
                'unread_count' => 0,
            ]
        );

        if ($externalId !== '') {
            $exists = WhatsappMessage::query()
                ->where('whatsapp_conversation_id', $conversation->id)
                ->where('external_id', $externalId)
                ->exists();
            if ($exists) {
                return response()->json(['ok' => true, 'duplicate' => true]);
            }
        }

        WhatsappMessage::query()->create([
            'whatsapp_conversation_id' => $conversation->id,
            'external_id' => $externalId !== '' ? $externalId : null,
            'direction' => $direction,
            'sender_name' => $pushName !== '' ? $pushName : null,
            'body' => $body,
            'message_type' => $messageType !== '' ? $messageType : 'text',
            'status' => $fromMe ? 'sent' : 'received',
            'sent_at' => $sentAt,
        ]);

        $convUpdates = [
            'last_message_preview' => Str::limit($body, 180),
            'last_message_at' => $sentAt,
        ];
        if (! $fromMe) {
            $convUpdates['unread_count'] = $conversation->unread_count + 1;
            if ($conversation->status === WhatsappConversation::STATUS_RESOLVED) {
                $convUpdates['status'] = WhatsappConversation::STATUS_OPEN;
            }
            if ($pushName !== '' && ($conversation->contact_name === null || str_starts_with((string) $conversation->contact_name, '+'))) {
                $convUpdates['contact_name'] = $pushName;
            }
        }

        $conversation->update($convUpdates);

        if (! $fromMe && ! str_ends_with($from, '@g.us') && \App\Models\Agent::tableReady() && $conversation->status !== WhatsappConversation::STATUS_NEEDS_HUMAN) {
            $activeAgent = \App\Models\Agent::query()
                ->where('is_active', true)
                ->when($connection->workspace_id, fn ($q) => $q->where('workspace_id', $connection->workspace_id))
                ->get()
                ->first(fn (\App\Models\Agent $a) => in_array((int) $connection->id, array_map('intval', $a->wa_connection_ids ?? []), true));

            if ($activeAgent) {
                $aiRes = app(\App\Services\AgentRunnerService::class)->handleMessage(
                    $activeAgent,
                    $body,
                    'whatsapp',
                    $conversation->contact_name,
                    $conversation->id
                );

                if ($aiRes['status'] === 'handed_off') {
                    $conversation->update(['status' => WhatsappConversation::STATUS_NEEDS_HUMAN]);
                } elseif ($aiRes['status'] === 'replied' && is_string($aiRes['reply']) && $aiRes['reply'] !== '') {
                    try {
                        $recipient = $conversation->contact_phone ?: $conversation->contact_jid;
                        $sendRes = $this->gowaService->sendTextMessage($connection, $recipient, $aiRes['reply']);
                        $replyTime = now();
                        WhatsappMessage::query()->create([
                            'whatsapp_conversation_id' => $conversation->id,
                            'external_id' => $sendRes['message_id'],
                            'direction' => 'outgoing',
                            'sender_name' => $activeAgent->name,
                            'body' => $aiRes['reply'],
                            'message_type' => 'text',
                            'status' => 'sent',
                            'sent_at' => $replyTime,
                        ]);
                        $conversation->update([
                            'last_message_preview' => Str::limit($aiRes['reply'], 180),
                            'last_message_at' => $replyTime,
                        ]);
                    } catch (Throwable) {
                        // Keep incoming message recorded even if GOWA send fails
                    }
                }
            }
        }

        return response()->json(['ok' => true]);
    }

    private function authorizeConversation(Request $request, WhatsappConversation $conversation): void
    {
        $user = $request->user();
        $workspaceId = $this->activeWorkspaceId($request);
        $allowed = WhatsappConversation::query()
            ->whereKey($conversation->id)
            ->accessibleBy($user, $workspaceId)
            ->exists();

        if (! $allowed) {
            abort(403, 'Anda tidak memiliki akses ke percakapan ini.');
        }
    }

    private function activeWorkspaceId(Request $request): ?string
    {
        $ws = $request->session()->get('tebar_profile_id')
            ?? $request->session()->get('active_workspace_id')
            ?? $request->user()?->tebar_workspace_id;

        return is_string($ws) && trim($ws) !== '' ? trim($ws) : null;
    }

    private function syncWorkspaceChatsFromGowa(?string $workspaceId): void
    {
        $query = WhatsappConnection::query()->where('status', 'active');
        if ($workspaceId !== null) {
            $query->where('workspace_id', $workspaceId);
        }

        foreach ($query->get() as $connection) {
            try {
                $chats = $this->gowaService->listChats($connection, 20);
            } catch (Throwable) {
                continue;
            }

            foreach ($chats as $chat) {
                if (! is_array($chat)) {
                    continue;
                }
                $jid = trim((string) ($chat['jid'] ?? $chat['id'] ?? ''));
                if ($jid === '' || str_ends_with($jid, '@newsletter') || str_contains($jid, 'status@broadcast')) {
                    continue;
                }
                $phone = preg_replace('/\D+/', '', strtok($jid, '@') ?: $jid) ?: '';
                $name = trim((string) ($chat['name'] ?? $chat['push_name'] ?? ''));
                $lastTimeRaw = $chat['last_message_time'] ?? $chat['updated_at'] ?? null;
                $lastAt = is_numeric($lastTimeRaw)
                    ? Carbon::createFromTimestamp((int) $lastTimeRaw)
                    : ($lastTimeRaw ? Carbon::parse((string) $lastTimeRaw) : now());

                $conv = WhatsappConversation::query()->firstOrCreate(
                    [
                        'whatsapp_connection_id' => $connection->id,
                        'contact_jid' => $jid,
                    ],
                    [
                        'workspace_id' => $connection->workspace_id,
                        'contact_phone' => $phone !== '' ? $phone : null,
                        'contact_name' => $name !== '' ? $name : ($phone !== '' ? '+'.$phone : $jid),
                        'status' => WhatsappConversation::STATUS_OPEN,
                        'unread_count' => 0,
                        'last_message_at' => $lastAt,
                    ]
                );

                try {
                    $msgs = $this->gowaService->listChatMessages($connection, $jid, 20);
                } catch (Throwable) {
                    $msgs = [];
                }

                foreach ($msgs as $m) {
                    if (! is_array($m)) {
                        continue;
                    }
                    $extId = trim((string) ($m['id'] ?? $m['message_id'] ?? ''));
                    $body = trim((string) ($m['content'] ?? $m['body'] ?? $m['text'] ?? ''));
                    if ($body === '') {
                        continue;
                    }
                    if ($extId !== '' && WhatsappMessage::query()->where('whatsapp_conversation_id', $conv->id)->where('external_id', $extId)->exists()) {
                        continue;
                    }
                    $fromMe = (bool) ($m['is_from_me'] ?? $m['from_me'] ?? false);
                    $tsRaw = $m['timestamp'] ?? $m['created_at'] ?? null;
                    $sentAt = is_numeric($tsRaw)
                        ? Carbon::createFromTimestamp((int) $tsRaw)
                        : ($tsRaw ? Carbon::parse((string) $tsRaw) : $lastAt);

                    WhatsappMessage::query()->create([
                        'whatsapp_conversation_id' => $conv->id,
                        'external_id' => $extId !== '' ? $extId : null,
                        'direction' => $fromMe ? 'outgoing' : 'incoming',
                        'sender_name' => $name !== '' ? $name : null,
                        'body' => $body,
                        'message_type' => (string) ($m['media_type'] ?? $m['type'] ?? 'text') ?: 'text',
                        'status' => $fromMe ? 'sent' : 'received',
                        'sent_at' => $sentAt,
                    ]);

                    if ($conv->last_message_at === null || $sentAt->greaterThanOrEqualTo($conv->last_message_at)) {
                        $conv->update([
                            'last_message_preview' => Str::limit($body, 180),
                            'last_message_at' => $sentAt,
                        ]);
                    }
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeConversation(WhatsappConversation $conv): array
    {
        $connection = $conv->connection;
        $deviceLabel = $connection?->display_name ?: ($connection?->phone ? '+'.$connection->phone : 'WhatsApp');

        return [
            'id' => $conv->id,
            'workspace_id' => $conv->workspace_id,
            'contact_jid' => $conv->contact_jid,
            'contact_phone' => $conv->contact_phone,
            'contact_name' => $conv->contact_name ?: ($conv->contact_phone ? '+'.$conv->contact_phone : $conv->contact_jid),
            'status' => $conv->status,
            'unread_count' => (int) $conv->unread_count,
            'last_message_preview' => (string) ($conv->last_message_preview ?? ''),
            'last_message_at' => $conv->last_message_at?->toIso8601String(),
            'last_message_human' => $conv->last_message_at?->diffForHumans(short: true) ?? '',
            'device_label' => $deviceLabel,
            'device_phone' => $connection?->phone ? '+'.$connection->phone : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMessage(WhatsappMessage $msg): array
    {
        return [
            'id' => $msg->id,
            'direction' => $msg->direction,
            'sender_name' => $msg->sender_name,
            'body' => $msg->body,
            'message_type' => $msg->message_type,
            'status' => $msg->status,
            'sent_at' => $msg->sent_at?->toIso8601String(),
            'time_label' => $msg->sent_at?->timezone('Asia/Jakarta')->format('H.i') ?? '',
        ];
    }
}
