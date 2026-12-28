<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AgentKnowledgeItem;
use App\Models\AgentRun;
use App\Models\User;
use App\Models\WhatsappConnection;
use App\Services\AgentRunnerService;
use App\Services\BulkAiService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;
use ZipArchive;

class AgentController extends Controller
{
    public function __construct(
        private AgentRunnerService $runner,
        private BulkAiService $aiService,
        private WorkspaceContextResolver $workspaceResolver,
    ) {}

    public function index(Request $request): View
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();

        $agents = Agent::tableReady()
            ? Agent::query()
                ->accessibleBy($user, $workspaceId)
                ->withCount(['runs as today_runs_count' => fn ($q) => $q->whereDate('created_at', today())])
                ->orderByDesc('id')
                ->get()
            : collect();

        $waMap = WhatsappConnection::tableReady()
            ? $this->workspaceWaConnectionsQuery($user, $workspaceId)
                ->get()
                ->keyBy('id')
            : collect();

        return view('agents.index', [
            'activeNav' => 'agents',
            'payload' => ['source' => 'local'],
            'agents' => $agents,
            'waMap' => $waMap,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $workspaceId = $this->activeWorkspaceId($request);
        $agent = Agent::query()->create([
            'workspace_id' => $workspaceId,
            'user_id' => $request->user()?->id,
            'name' => trim((string) $validated['name']),
            'is_active' => false,
            'instructions' => '',
            'handoff_keywords' => Agent::DEFAULT_HANDOFF_KEYWORDS,
            'handoff_on_angry' => true,
            'handoff_on_missing_knowledge' => true,
            'ai_notice_enabled' => false,
            'max_steps' => 5,
            'wa_connection_ids' => [],
            'knowledge_item_ids' => [],
        ]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'agent' => $agent, 'redirect' => route('agents.show', $agent)], 201);
        }

        return redirect()->route('agents.show', $agent);
    }

    public function show(Request $request, Agent $agent): View
    {
        $this->authorizeAgent($request, $agent);

        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();
        $targetWorkspaceId = trim((string) ($agent->workspace_id ?? '')) !== ''
            ? trim((string) $agent->workspace_id)
            : $workspaceId;

        $allKnowledge = AgentKnowledgeItem::tableReady()
            ? AgentKnowledgeItem::query()->accessibleBy($user, $targetWorkspaceId)->orderByDesc('id')->get()
            : collect();

        $attachedIds = array_map('intval', is_array($agent->knowledge_item_ids) ? $agent->knowledge_item_ids : []);
        $attachedKnowledge = $allKnowledge->whereIn('id', $attachedIds)->values();

        $waConnections = WhatsappConnection::tableReady()
            ? $this->workspaceWaConnectionsQuery($user, $targetWorkspaceId)
                ->orderBy('display_name')
                ->get()
            : collect();

        $runs = Schema::hasTable('agent_runs')
            ? $agent->runs()->orderByDesc('id')->limit(50)->get()
            : collect();

        $aiConfig = $this->aiService->resolveConfig();
        $defaultModel = $aiConfig['provider'] === 'cloudflare'
            ? ($aiConfig['cloudflare']['text_model'] ?? '@cf/meta/llama-3.3-70b-instruct-fp8-fast')
            : ($aiConfig['openai']['text_model'] ?? 'gpt-4o-mini');

        return view('agents.show', [
            'activeNav' => 'agents',
            'payload' => ['source' => 'local'],
            'agent' => $agent,
            'allKnowledge' => $allKnowledge,
            'attachedKnowledge' => $attachedKnowledge,
            'waConnections' => $waConnections,
            'runs' => $runs,
            'defaultModel' => $defaultModel,
        ]);
    }

    public function update(Request $request, Agent $agent): JsonResponse|RedirectResponse
    {
        $this->authorizeAgent($request, $agent);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:8000'],
            'model' => ['sometimes', 'nullable', 'string', 'max:120'],
            'handoff_keywords' => ['sometimes', 'array'],
            'handoff_keywords.*' => ['string', 'max:60'],
            'handoff_on_angry' => ['sometimes', 'boolean'],
            'handoff_on_missing_knowledge' => ['sometimes', 'boolean'],
            'ai_notice_enabled' => ['sometimes', 'boolean'],
            'max_steps' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'wa_connection_ids' => ['sometimes', 'array'],
            'wa_connection_ids.*' => ['integer'],
            'knowledge_item_ids' => ['sometimes', 'array'],
            'knowledge_item_ids.*' => ['integer'],
        ]);

        if (array_key_exists('wa_connection_ids', $validated)) {
            $requestedIds = array_values(array_unique(array_map('intval', $validated['wa_connection_ids'])));
            if (WhatsappConnection::tableReady()) {
                $targetWorkspaceId = trim((string) ($agent->workspace_id ?? '')) !== ''
                    ? trim((string) $agent->workspace_id)
                    : $this->activeWorkspaceId($request);
                $allowedIds = $this->workspaceWaConnectionsQuery($request->user(), $targetWorkspaceId)
                    ->whereIn('id', $requestedIds)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $validated['wa_connection_ids'] = array_values(array_intersect($requestedIds, $allowedIds));
            } else {
                $validated['wa_connection_ids'] = [];
            }
        }
        if (array_key_exists('knowledge_item_ids', $validated)) {
            $validated['knowledge_item_ids'] = array_values(array_unique(array_map('intval', $validated['knowledge_item_ids'])));
        }
        if (array_key_exists('handoff_keywords', $validated)) {
            $validated['handoff_keywords'] = array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), $validated['handoff_keywords']))));
        }

        $agent->update($validated);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'agent' => $agent->fresh()]);
        }

        return back()->with('status', 'Pengaturan agent disimpan.');
    }

    public function destroy(Request $request, Agent $agent): RedirectResponse|JsonResponse
    {
        $this->authorizeAgent($request, $agent);
        $agent->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'redirect' => route('agents.index')]);
        }

        return redirect()->route('agents.index')->with('status', 'Agent berhasil dihapus.');
    }

    public function testChat(Request $request, Agent $agent): JsonResponse
    {
        $this->authorizeAgent($request, $agent);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'history' => ['sometimes', 'array', 'max:30'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:4000'],
        ]);

        $res = $this->runner->handleMessage(
            $agent,
            (string) $validated['message'],
            'test',
            'Uji coba',
            null,
            is_array($validated['history'] ?? null) ? $validated['history'] : []
        );

        return response()->json([
            'ok' => $res['status'] !== 'error',
            'status' => $res['status'],
            'reply' => $res['reply'],
            'handoff_reason' => $res['handoff_reason'],
            'model' => $res['model'],
            'message' => $res['status'] === 'error' ? ($res['reply'] ?: 'Gagal menghubungi AI.') : null,
        ], $res['status'] === 'error' ? 422 : 200);
    }

    public function generateInstructions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'max:600'],
        ]);

        try {
            $res = $this->aiService->generateChatReply(
                'Kamu membantu membuat System Prompt / Instruksi untuk Agent Customer Service WhatsApp bisnis Indonesia. Buat instruksi yang ringkas, jelas, ramah, terstruktur poin-poin, maksimal 1.200 karakter dalam Bahasa Indonesia.',
                'Buat instruksi untuk agent dengan deskripsi: '.$validated['prompt'],
                null,
                $request->user()?->id,
                [],
                ['role' => 'agent']
            );

            return response()->json(['ok' => true, 'instructions' => $res['reply']]);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function knowledge(Request $request): View
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $items = AgentKnowledgeItem::tableReady()
            ? AgentKnowledgeItem::query()
                ->accessibleBy($request->user(), $workspaceId)
                ->orderByDesc('id')
                ->get()
            : collect();

        $totalChars = (int) $items->sum('char_count');

        return view('agents.knowledge', [
            'activeNav' => 'agents.knowledge',
            'payload' => ['source' => 'local'],
            'items' => $items,
            'totalChars' => $totalChars,
        ]);
    }

    public function storeKnowledge(Request $request): JsonResponse
    {
        $type = (string) $request->input('type', 'text');
        if (! in_array($type, ['text', 'link', 'file'], true)) {
            return response()->json(['ok' => false, 'message' => 'Tipe Knowledge tidak valid.'], 422);
        }

        $workspaceId = $this->activeWorkspaceId($request);
        $userId = $request->user()?->id;

        if ($type === 'text') {
            $validated = $request->validate([
                'title' => ['required', 'string', 'max:190'],
                'content' => ['required', 'string', 'max:50000'],
            ]);
            $content = trim((string) $validated['content']);
            $item = AgentKnowledgeItem::query()->create([
                'workspace_id' => $workspaceId,
                'user_id' => $userId,
                'type' => 'text',
                'title' => trim((string) $validated['title']),
                'content' => $content,
                'char_count' => mb_strlen($content),
            ]);

            return response()->json(['ok' => true, 'item' => $item], 201);
        }

        if ($type === 'link') {
            $validated = $request->validate([
                'url' => ['required', 'url', 'max:512'],
                'title' => ['nullable', 'string', 'max:190'],
            ]);
            $url = trim((string) $validated['url']);

            try {
                $res = Http::timeout(15)->withHeaders(['User-Agent' => 'TEBAR-Bot/1.0'])->get($url);
                if (! $res->successful()) {
                    return response()->json(['ok' => false, 'message' => 'Gagal mengambil isi halaman (HTTP '.$res->status().').'], 422);
                }
                $html = (string) $res->body();
                $pageTitle = '';
                if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
                    $pageTitle = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5));
                }
                $cleaned = preg_replace('/<(script|style|nav|footer|header|noscript)[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
                $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($cleaned), ENT_QUOTES | ENT_HTML5)) ?? '');
                if ($text === '') {
                    return response()->json(['ok' => false, 'message' => 'Tidak ada teks yang dapat diekstrak dari halaman ini.'], 422);
                }
                $text = Str::limit($text, 30000, '');
                $title = trim((string) ($validated['title'] ?? '')) ?: ($pageTitle !== '' ? $pageTitle : (parse_url($url, PHP_URL_HOST) ?: $url));

                $item = AgentKnowledgeItem::query()->create([
                    'workspace_id' => $workspaceId,
                    'user_id' => $userId,
                    'type' => 'link',
                    'title' => Str::limit($title, 190, ''),
                    'source_url' => $url,
                    'content' => $text,
                    'char_count' => mb_strlen($text),
                ]);

                return response()->json(['ok' => true, 'item' => $item], 201);
            } catch (Throwable $e) {
                return response()->json(['ok' => false, 'message' => 'Gagal membaca link: '.$e->getMessage()], 422);
            }
        }

        // File upload: TXT, MD, CSV, DOCX
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:txt,md,csv,docx,pdf'],
            'title' => ['nullable', 'string', 'max:190'],
        ]);
        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        $origName = $file->getClientOriginalName();
        $content = '';

        if (in_array($ext, ['txt', 'md', 'csv'], true)) {
            $content = trim((string) file_get_contents($file->getRealPath()));
        } elseif ($ext === 'docx' && class_exists(ZipArchive::class)) {
            $zip = new ZipArchive;
            if ($zip->open($file->getRealPath()) === true) {
                $xml = $zip->getFromName('word/document.xml');
                $zip->close();
                if (is_string($xml)) {
                    $content = trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace(['</w:p>', '</w:tr>'], "\n", $xml))) ?? '');
                }
            }
        } elseif ($ext === 'pdf') {
            $raw = (string) file_get_contents($file->getRealPath());
            if (preg_match_all('/\(([^()]{3,})\)/', $raw, $matches)) {
                $content = trim(implode(' ', $matches[1]));
            }
        }

        if ($content === '') {
            return response()->json(['ok' => false, 'message' => 'Teks tidak terbaca dari file. Gunakan file TXT, Markdown, CSV, atau DOCX berisi teks.'], 422);
        }

        $content = Str::limit($content, 40000, '');
        $title = trim((string) ($validated['title'] ?? '')) ?: pathinfo($origName, PATHINFO_FILENAME);

        $item = AgentKnowledgeItem::query()->create([
            'workspace_id' => $workspaceId,
            'user_id' => $userId,
            'type' => 'file',
            'title' => Str::limit($title, 190, ''),
            'original_filename' => $origName,
            'content' => $content,
            'char_count' => mb_strlen($content),
        ]);

        return response()->json(['ok' => true, 'item' => $item], 201);
    }

    public function destroyKnowledge(Request $request, AgentKnowledgeItem $item): JsonResponse|RedirectResponse
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $allowed = AgentKnowledgeItem::query()
            ->whereKey($item->id)
            ->accessibleBy($request->user(), $workspaceId)
            ->exists();

        if (! $allowed) {
            abort(403);
        }

        $item->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('status', 'Knowledge dihapus.');
    }

    private function authorizeAgent(Request $request, Agent $agent): void
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $allowed = Agent::query()
            ->whereKey($agent->id)
            ->accessibleBy($request->user(), $workspaceId)
            ->exists();

        if (! $allowed) {
            abort(403, 'Anda tidak memiliki akses ke Agent ini.');
        }
    }

    private function workspaceWaConnectionsQuery(?User $user, ?string $workspaceId)
    {
        $query = WhatsappConnection::query()->where('status', 'active');
        $ws = trim((string) $workspaceId);

        if ($ws !== '') {
            return $query->accessibleBy($user, $ws);
        }

        // Prevent cross-workspace leaks if no active workspace ID exists.
        return $query->whereNull('workspace_id')->accessibleBy($user, null);
    }

    private function activeWorkspaceId(Request $request): ?string
    {
        $ws = trim($this->workspaceResolver->activeWorkspaceId($request, $request->user()));

        return $ws !== '' ? $ws : null;
    }
}
