<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentKnowledgeItem;
use App\Models\AgentRun;
use App\Models\WhatsappMessage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class AgentRunnerService
{
    public function __construct(
        private BulkAiService $aiService,
    ) {}

    /**
     * Run an agent against an incoming customer message (test chat or WhatsApp webhook) with conversation history.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array{status: string, reply: ?string, handoff_reason: ?string, model: ?string, run: AgentRun}
     */
    public function handleMessage(
        Agent $agent,
        string $customerMessage,
        string $source = 'test',
        ?string $customerName = null,
        ?int $conversationId = null,
        array $history = []
    ): array {
        $text = trim($customerMessage);
        $keywords = is_array($agent->handoff_keywords) ? $agent->handoff_keywords : [];

        // Check explicit handoff keywords first
        $lower = mb_strtolower($text);
        foreach ($keywords as $kw) {
            $kwClean = mb_strtolower(trim((string) $kw));
            if ($kwClean !== '' && preg_match('/\b'.preg_quote($kwClean, '/').'\b/u', $lower)) {
                $reason = 'Kata kunci serahkan ke admin: '.$kwClean;
                $run = AgentRun::query()->create([
                    'agent_id' => $agent->id,
                    'workspace_id' => $agent->workspace_id,
                    'whatsapp_conversation_id' => $conversationId,
                    'source' => $source,
                    'customer_name' => $customerName,
                    'user_message' => $text,
                    'agent_reply' => null,
                    'status' => 'handed_off',
                    'handoff_reason' => $reason,
                    'model_used' => $agent->model ?: 'default',
                    'steps_used' => 1,
                ]);

                return [
                    'status' => 'handed_off',
                    'reply' => null,
                    'handoff_reason' => $reason,
                    'model' => $run->model_used,
                    'run' => $run,
                ];
            }
        }

        $effectiveHistory = $this->resolveConversationHistory($history, $conversationId, $text);
        $hasPriorAssistantReply = collect($effectiveHistory)->contains(
            fn (array $t) => ($t['role'] ?? '') === 'assistant'
        );

        $knowledgeIds = is_array($agent->knowledge_item_ids) ? array_map('intval', $agent->knowledge_item_ids) : [];
        $knowledgeItems = ($knowledgeIds !== [] && AgentKnowledgeItem::tableReady())
            ? AgentKnowledgeItem::query()->whereIn('id', $knowledgeIds)->get()
            : collect();

        $knowledgeText = $knowledgeItems->map(function (AgentKnowledgeItem $item): string {
            return "### {$item->title} ({$item->type})\n".Str::limit((string) $item->content, 3500);
        })->implode("\n\n");

        $rules = [];
        if ($agent->handoff_on_angry) {
            $rules[] = 'Jika pelanggan terdengar sangat kesal, marah, atau mengajukan komplain berat, awali jawaban persis dengan `[HANDOFF: Pelanggan marah/kesal]` dan jangan menjawab asal.';
        }
        if ($agent->handoff_on_missing_knowledge && $knowledgeText !== '') {
            $rules[] = 'Gunakan Knowledge di bawah sebagai acuan utama. Jika pertanyaan pelanggan menanyakan informasi faktual (harga/stok/kebijakan) yang sama sekali tidak ada di Knowledge, awali jawaban persis dengan `[HANDOFF: Informasi tidak ada di Knowledge]`.';
        }

        $continuityRules = [
            'Perhatikan seluruh riwayat percakapan sebelum menjawab.',
            'Jika pelanggan bertanya lanjutan (misal "harga berapa?"), langsung merujuk produk/topik yang sudah dibahas sebelumnya.',
        ];
        if ($hasPriorAssistantReply) {
            $continuityRules[] = 'PENTING: Ini adalah pesan lanjutan. DILARANG mengulang salam pembuka (Halo/Pagi/Siang/Assalamualaikum), DILARANG memperkenalkan diri lagi, dan DILARANG menanyakan ulang pertanyaan yang sudah pernah kamu tanyakan (misal menanyakan nama pelanggan lagi). Langsung jawab inti pertanyaan!';
        }

        $systemPrompt = "Kamu adalah Agent AI bernama \"{$agent->name}\".\n"
            ."INSTRUKSI UTAMA:\n".(trim((string) $agent->instructions) !== '' ? trim((string) $agent->instructions) : 'Jawab pertanyaan pelanggan dengan ramah, singkat, jelas, dan profesional dalam Bahasa Indonesia.')."\n\n"
            ."ATURAN KONTEKS & ANTI-PENGULANGAN:\n- ".implode("\n- ", $continuityRules)."\n\n"
            .($knowledgeText !== '' ? "KNOWLEDGE BASE:\n{$knowledgeText}\n\n" : "Belum ada Knowledge terpasang.\n\n")
            .($rules !== [] ? "ATURAN HANDOFF:\n- ".implode("\n- ", $rules)."\n" : '');

        try {
            $res = $this->aiService->generateChatReply(
                $systemPrompt,
                $text,
                $agent->model,
                $agent->user_id ? (int) $agent->user_id : null,
                $effectiveHistory,
                ['role' => 'agent']
            );
            $reply = trim((string) $res['reply']);
            $modelUsed = $res['model'];

            if (preg_match('/^\[HANDOFF:\s*([^\]]+)\]/i', $reply, $m)) {
                $reason = trim($m[1]);
                $run = AgentRun::query()->create([
                    'agent_id' => $agent->id,
                    'workspace_id' => $agent->workspace_id,
                    'whatsapp_conversation_id' => $conversationId,
                    'source' => $source,
                    'customer_name' => $customerName,
                    'user_message' => $text,
                    'agent_reply' => null,
                    'status' => 'handed_off',
                    'handoff_reason' => $reason,
                    'model_used' => $modelUsed,
                    'steps_used' => 1,
                ]);

                return [
                    'status' => 'handed_off',
                    'reply' => null,
                    'handoff_reason' => $reason,
                    'model' => $modelUsed,
                    'run' => $run,
                ];
            }

            if ($hasPriorAssistantReply && $reply !== '') {
                $reply = $this->stripRepeatedPhrases($reply, $effectiveHistory);
            }

            if ($agent->ai_notice_enabled && $reply !== '') {
                $reply = "🤖 Dibalas otomatis oleh AI.\n\n".$reply;
            }

            $run = AgentRun::query()->create([
                'agent_id' => $agent->id,
                'workspace_id' => $agent->workspace_id,
                'whatsapp_conversation_id' => $conversationId,
                'source' => $source,
                'customer_name' => $customerName,
                'user_message' => $text,
                'agent_reply' => $reply,
                'status' => 'replied',
                'handoff_reason' => null,
                'model_used' => $modelUsed,
                'steps_used' => 1,
            ]);

            return [
                'status' => 'replied',
                'reply' => $reply,
                'handoff_reason' => null,
                'model' => $modelUsed,
                'run' => $run,
            ];
        } catch (Throwable $e) {
            $run = AgentRun::query()->create([
                'agent_id' => $agent->id,
                'workspace_id' => $agent->workspace_id,
                'whatsapp_conversation_id' => $conversationId,
                'source' => $source,
                'customer_name' => $customerName,
                'user_message' => $text,
                'agent_reply' => $e->getMessage(),
                'status' => 'error',
                'handoff_reason' => null,
                'model_used' => $agent->model ?: 'default',
                'steps_used' => 1,
            ]);

            return [
                'status' => 'error',
                'reply' => $e->getMessage(),
                'handoff_reason' => null,
                'model' => $run->model_used,
                'run' => $run,
            ];
        }
    }

    /**
     * Resolve recent chat turns from explicit test history or stored WhatsApp conversation messages.
     *
     * @param  array<int, array{role?: string, content?: string}>  $explicitHistory
     * @return array<int, array{role: string, content: string}>
     */
    private function resolveConversationHistory(array $explicitHistory, ?int $conversationId, string $currentMessage): array
    {
        $turns = [];

        if ($explicitHistory !== []) {
            foreach (array_slice($explicitHistory, -20) as $turn) {
                if (! is_array($turn)) {
                    continue;
                }
                $role = strtolower(trim((string) ($turn['role'] ?? '')));
                $content = trim((string) ($turn['content'] ?? ''));
                if (in_array($role, ['user', 'assistant'], true) && $content !== '') {
                    $turns[] = ['role' => $role, 'content' => $content];
                }
            }

            return $turns;
        }

        if ($conversationId !== null && Schema::hasTable('whatsapp_messages')) {
            $recent = WhatsappMessage::query()
                ->where('whatsapp_conversation_id', $conversationId)
                ->orderByDesc('id')
                ->limit(16)
                ->get()
                ->reverse()
                ->values();

            foreach ($recent as $msg) {
                $body = trim((string) $msg->body);
                if ($body === '') {
                    continue;
                }
                $turns[] = [
                    'role' => $msg->direction === 'outgoing' ? 'assistant' : 'user',
                    'content' => $body,
                ];
            }

            // Avoid duplicating the current incoming message if the webhook already persisted it
            $last = end($turns);
            if ($last && $last['role'] === 'user' && $last['content'] === $currentMessage) {
                array_pop($turns);
            }
        }

        return $turns;
    }

    /**
     * Deterministic app-level guard: strip repeated greeting/self-intro or already-asked questions in follow-up turns.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     */
    private function stripRepeatedPhrases(string $reply, array $history): string
    {
        $priorAssistantTexts = array_values(array_map(
            fn (array $t) => mb_strtolower($t['content']),
            array_filter($history, fn (array $t) => $t['role'] === 'assistant')
        ));
        $priorJoined = implode("\n", $priorAssistantTexts);
        $cleaned = trim($reply);

        // 1. Strip repeated opening greeting / self-introduction sentence on follow-up turns
        $strippedGreeting = preg_replace(
            '/^(?:(?:halo|hai|selamat\s+(?:pagi|siang|sore|malam)|pagi|siang|sore|malam|assalamu\s*\'?alaikum(?:\s+wr\.?\s*wb\.?)?)(?:\s*,?\s*(?:kak|kakak|bapak|ibu|mas|mbak|sis|gan|bro|min))?[!.,:\s]*)(?:(?:saya|aku|dengan)\s+[^\n.!?]{1,70}[.!?]\s*)?/iu',
            '',
            $cleaned
        );
        if (is_string($strippedGreeting) && trim($strippedGreeting) !== '' && mb_strlen(trim($strippedGreeting)) >= 12) {
            $cleaned = trim($strippedGreeting);
        }

        // Also strip standalone repeated self-introduction like "Saya Titi dari Seragam Malang."
        $strippedIntro = preg_replace(
            '/^(?:saya|dengan|perkenalkan\s+saya)\s+[a-z0-9\s._-]{1,40}\s+dari\s+[^\n.!?]{1,50}[.!?]\s*/iu',
            '',
            $cleaned
        );
        if (is_string($strippedIntro) && trim($strippedIntro) !== '' && mb_strlen(trim($strippedIntro)) >= 12) {
            $cleaned = trim($strippedIntro);
        }

        // 2. Strip repeated "siapa nama / dengan siapa saya berbicara" question if already asked earlier
        $alreadyAskedName = (bool) preg_match('/dengan\s+(?:kak\s+)?siapa|siapa\s+nama|nama\s+(?:kak|kakak|anda)/iu', $priorJoined);
        if ($alreadyAskedName) {
            $withoutRepeatedNameQ = preg_replace(
                '/(?:\s*(?:kalau\s+boleh\s+tahu,?\s*)?(?:dengan\s+(?:kak\s+)?siapa\s+saya\s+berbicara|boleh\s+tahu\s+nama\s+(?:kakak|kak|anda)|nama\s+(?:kakak|kak|anda)\s+siapa)\s*\??\s*)$/iu',
                '',
                $cleaned
            );
            if (is_string($withoutRepeatedNameQ) && trim($withoutRepeatedNameQ) !== '') {
                $cleaned = trim($withoutRepeatedNameQ);
            }
        }

        // Capitalize first letter cleanly if a prefix was trimmed
        if ($cleaned !== '' && preg_match('/^[a-z]/u', $cleaned)) {
            $cleaned = mb_strtoupper(mb_substr($cleaned, 0, 1)).mb_substr($cleaned, 1);
        }

        return $cleaned !== '' ? $cleaned : trim($reply);
    }
}
