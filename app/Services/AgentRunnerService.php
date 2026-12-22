<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentKnowledgeItem;
use App\Models\AgentRun;
use Illuminate\Support\Str;
use Throwable;

class AgentRunnerService
{
    public function __construct(
        private BulkAiService $aiService,
    ) {}

    /**
     * Run an agent against an incoming customer message (test chat or WhatsApp webhook).
     *
     * @return array{status: string, reply: ?string, handoff_reason: ?string, model: ?string, run: AgentRun}
     */
    public function handleMessage(
        Agent $agent,
        string $customerMessage,
        string $source = 'test',
        ?string $customerName = null,
        ?int $conversationId = null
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

        $systemPrompt = "Kamu adalah Agent AI bernama \"{$agent->name}\".\n"
            ."INSTRUKSI UTAMA:\n".(trim((string) $agent->instructions) !== '' ? trim((string) $agent->instructions) : 'Jawab pertanyaan pelanggan dengan ramah, singkat, jelas, dan profesional dalam Bahasa Indonesia.')."\n\n"
            .($knowledgeText !== '' ? "KNOWLEDGE BASE:\n{$knowledgeText}\n\n" : "Belum ada Knowledge terpasang.\n\n")
            .($rules !== [] ? "ATURAN HANDOFF:\n- ".implode("\n- ", $rules)."\n" : '');

        try {
            $res = $this->aiService->generateChatReply($systemPrompt, $text, $agent->model, $agent->user_id ? (int) $agent->user_id : null);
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
}
