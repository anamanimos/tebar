<?php

namespace App\Http\Controllers;

use App\Models\DmExtensionToken;
use App\Models\IgDmCampaign;
use App\Models\IgDmOptout;
use App\Models\IgDmTarget;
use App\Models\IgDmTargetGroup;
use App\Models\IgDmTargetGroupItem;
use App\Models\WaTemplate;
use App\Services\BulkAiService;
use App\Services\IgDmAutomationService;
use App\Services\TebarAccountService;
use App\Services\WorkspaceContextResolver;
use App\Services\WorkspaceGrowthAdvisorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

class IgDmAutomationController extends Controller
{
    public function __construct(
        private readonly IgDmAutomationService $dmService,
        private readonly TebarAccountService $accountService,
        private readonly WorkspaceContextResolver $workspaceResolver,
        private readonly WorkspaceGrowthAdvisorService $growthAdvisor,
    ) {}

    /**
     * Halaman utama Automation DM: Daftar Campaign DM.
     */
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->integer('group_id') > 0) {
            return redirect()->route('dm.campaigns.create', ['group_id' => $request->integer('group_id')]);
        }

        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();

        return view('dm.index', [
            'activeNav' => 'dm-automation',
            'dmTab' => 'campaigns',
            'payload' => $this->accountsPayload($request),
            'senders' => $this->dmService->listEligibleAiograpiSenders($user, $workspaceId),
            'targetGroups' => $this->dmService->listTargetGroups($user, $workspaceId),
            'statsData' => $this->dmService->getWorkspaceStats($user, $workspaceId),
        ]);
    }

    /**
     * Halaman khusus Buat Campaign DM Instagram (memilih Grup Target tersimpan, akun Aiograpi, template & batas aman).
     */
    public function createCampaign(Request $request): View
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();

        $templates = WaTemplate::tableReady()
            ? WaTemplate::query()
                ->accessibleBy($user, $workspaceId)
                ->where('is_active', true)
                ->orderByDesc('id')
                ->get()
            : collect();

        return view('dm.campaign-create', [
            'activeNav' => 'dm-automation',
            'dmTab' => 'campaigns',
            'payload' => $this->accountsPayload($request),
            'senders' => $this->dmService->listEligibleAiograpiSenders($user, $workspaceId),
            'targetGroups' => $this->dmService->listTargetGroups($user, $workspaceId),
            'templates' => $templates,
            'preselectGroupId' => $request->integer('group_id'),
        ]);
    }

    /**
     * Halaman Riset Keyword & Daftar Grup Target Tersimpan.
     */
    public function targetsIndex(Request $request): View
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();

        return view('dm.targets', [
            'activeNav' => 'dm-automation',
            'dmTab' => 'targets',
            'payload' => $this->accountsPayload($request),
            'senders' => $this->dmService->listEligibleAiograpiSenders($user, $workspaceId),
            'targetGroups' => $this->dmService->listTargetGroups($user, $workspaceId),
        ]);
    }

    /**
     * Halaman Detail Grup Target: kelola kurasi akun dalam grup & tambah dari keyword.
     */
    public function targetsShow(Request $request, IgDmTargetGroup $group): View
    {
        if (! $this->canAccessGroup($request, $group)) {
            abort(403);
        }

        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();
        $group->load(['searchConnection', 'items' => fn ($q) => $q->orderByDesc('id')]);

        $sentMap = [];
        $igIds = $group->items->pluck('ig_user_id')->all();
        if ($igIds !== [] && IgDmTarget::tableReady()) {
            $sentRows = IgDmTarget::query()
                ->when($workspaceId !== null && $workspaceId !== '', fn ($q) => $q->where('workspace_id', $workspaceId))
                ->whereIn('ig_user_id', $igIds)
                ->where('status', 'sent')
                ->orderByDesc('sent_at')
                ->get(['ig_user_id', 'sent_at']);
            foreach ($sentRows as $r) {
                if (! isset($sentMap[$r->ig_user_id])) {
                    $sentMap[$r->ig_user_id] = optional($r->sent_at)?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';
                }
            }
        }

        return view('dm.target-show', [
            'activeNav' => 'dm-automation',
            'dmTab' => 'targets',
            'payload' => $this->accountsPayload($request),
            'group' => $group,
            'sentMap' => $sentMap,
            'businessProfile' => $this->growthAdvisor->getProfile($workspaceId),
            'senders' => $this->dmService->listEligibleAiograpiSenders($user, $workspaceId),
            'targetGroups' => $this->dmService->listTargetGroups($user, $workspaceId),
        ]);
    }

    /**
     * Halaman Detail Campaign & Live Progress.
     */
    public function campaignShow(Request $request, IgDmCampaign $campaign): View
    {
        if (! $this->canAccessCampaign($request, $campaign)) {
            abort(403);
        }

        $detail = $this->dmService->getCampaignDetail(
            $campaign,
            (string) $request->query('status', 'all'),
            (string) $request->query('q', '')
        );

        return view('dm.campaign-show', [
            'activeNav' => 'dm-automation',
            'dmTab' => 'campaigns',
            'payload' => $this->accountsPayload($request),
            'detail' => $detail,
        ]);
    }

    /**
     * JSON endpoint for polling single campaign progress.
     */
    public function campaignDetailJson(Request $request, IgDmCampaign $campaign): JsonResponse
    {
        if (! $this->canAccessCampaign($request, $campaign)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $detail = $this->dmService->getCampaignDetail(
            $campaign,
            (string) $request->query('status', 'all'),
            (string) $request->query('q', '')
        );

        return response()->json(['ok' => true] + $detail);
    }

    /**
     * Generate multiple distinct Instagram DM template variants using configured AI.
     */
    public function generateAiVariants(Request $request, BulkAiService $aiService): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'min:5', 'max:1000'],
            'count' => ['required', 'integer', 'min:1', 'max:15'],
            'keyword' => ['nullable', 'string', 'max:120'],
        ]);

        $count = (int) $validated['count'];
        $keywordHint = trim((string) ($validated['keyword'] ?? ''));

        $systemPrompt = "Kamu adalah copywriter outreach Instagram DM berbahasa Indonesia.\n"
            ."Pengguna akan menjelaskan maksud atau tujuan pesan dengan bahasa sehari-hari (termasuk kalimat seperti \"saya ingin membuat prompt untuk menanyakan...\").\n"
            ."Tugasmu BUKAN menulis ulang prompt tersebut, melainkan langsung menghasilkan tepat {$count} variasi teks pesan DM Instagram SIAP KIRIM yang menyampaikan maksud pengguna.\n"
            ."Aturan wajib:\n"
            ."1. Gaya bahasa harus sopan, ramah, ringan, dan natural seperti manusia chat di Instagram (tidak kaku seperti surat resmi dan tidak berbau spam).\n"
            ."2. Panjang ideal 1 sampai 3 kalimat singkat per varian agar enak dibaca dan mudah dibalas.\n"
            ."3. Buat setiap varian benar-benar berbeda struktur kalimat, sapaan pembuka, cara bertanya, dan penutupnya.\n"
            ."4. Boleh menyisipkan variabel dinamis {{nama}}, {{username}}, atau {{keyword}} secara natural jika cocok (misal untuk sapaan admin/akun).\n"
            ."5. Kembalikan HANYA JSON array berisi tepat {$count} string pesan DM siap kirim (contoh: [\"pesan 1\", \"pesan 2\"]), tanpa markdown code block, tanpa nomor urut, dan tanpa penjelasan tambahan.";

        $userPrompt = "Maksud / tujuan pesan DM yang diinginkan pengguna:\n{$validated['prompt']}\n"
            .($keywordHint !== '' ? "Konteks niche/keyword target: {$keywordHint}\n" : '')
            ."Buatkan tepat {$count} variasi teks pesan DM Instagram siap kirim.";

        try {
            $res = $aiService->generateChatReply(
                $systemPrompt,
                $userPrompt,
                null,
                $request->user()?->id,
                [],
                ['role' => 'text']
            );

            $variants = $this->parseAiVariantList((string) $res['reply'], $count);
            if ($variants === []) {
                return response()->json([
                    'ok' => false,
                    'message' => 'AI tidak mengembalikan variasi pesan yang valid. Coba perjelas prompt Anda.',
                ], 422);
            }

            return response()->json([
                'ok' => true,
                'variants' => $variants,
                'count' => count($variants),
                'model' => $res['model'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage() ?: 'Gagal membuat varian DM dengan AI.',
            ], 422);
        }
    }

    /**
     * @return array<int, string>
     */
    private function parseAiVariantList(string $raw, int $limit): array
    {
        $clean = trim($raw);
        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/iu', '', $clean) ?? $clean;

        $decoded = json_decode($clean, true);
        if (! is_array($decoded)) {
            $start = strpos($clean, '[');
            $end = strrpos($clean, ']');
            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($clean, $start, $end - $start + 1), true);
            }
        }

        if (is_array($decoded)) {
            $items = isset($decoded['variants']) && is_array($decoded['variants'])
                ? $decoded['variants']
                : $decoded;

            $out = [];
            foreach ($items as $item) {
                if (is_string($item) && trim($item) !== '') {
                    $out[] = trim($item);
                }
            }
            if ($out !== []) {
                return array_slice($out, 0, $limit);
            }
        }

        $lines = preg_split('/\r?\n+/', $clean) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $line = trim((string) preg_replace('/^\s*(?:\d+[\.\)]\s*|[-*]\s*)/', '', $line));
            $line = trim($line, "\"'");
            if ($line !== '') {
                $out[] = $line;
            }
        }

        return array_slice($out, 0, $limit);
    }

    /**
     * Halaman Statistik & Data Hasil DM lintas semua campaign.
     */
    public function resultsIndex(Request $request): View
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();

        $statsData = $this->dmService->getWorkspaceStats($user, $workspaceId, [
            'status' => (string) $request->query('status', 'all'),
            'campaign_id' => $request->query('campaign_id'),
            'sender_id' => $request->query('sender_id'),
            'q' => (string) $request->query('q', ''),
        ]);

        return view('dm.results', [
            'activeNav' => 'dm-automation',
            'dmTab' => 'results',
            'payload' => $this->accountsPayload($request),
            'senders' => $this->dmService->listEligibleAiograpiSenders($user, $workspaceId),
            'statsData' => $statsData,
        ]);
    }

    /**
     * Search Instagram target candidates by keyword using an active Aiograpi account.
     */
    public function search(Request $request): JsonResponse
    {
        $validSources = implode(',', array_keys(IgDmAutomationService::TARGET_SEARCH_SOURCES));
        $validated = $request->validate([
            'search_connection_id' => ['required', 'integer', 'min:1'],
            'keyword' => ['required', 'string', 'min:2', 'max:350'],
            'source' => ['required', 'string', 'in:'.$validSources],
            'limit' => ['nullable', 'integer', 'min:5', 'max:60'],
        ]);

        $workspaceId = $this->activeWorkspaceId($request);

        try {
            $conn = $this->dmService->requireEligibleSender(
                (int) $validated['search_connection_id'],
                $request->user(),
                $workspaceId
            );

            $result = $this->dmService->searchCandidatesWithMeta(
                $conn,
                $validated['keyword'],
                $validated['source'],
                (int) ($validated['limit'] ?? 30),
                $workspaceId
            );

            return response()->json([
                'ok' => true,
                'count' => count($result['candidates']),
                'candidates' => $result['candidates'],
                'resolved_note' => $result['resolved_note'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Save curated search results into a new or existing Target Group without starting a campaign yet.
     */
    public function storeTargetGroup(Request $request): JsonResponse
    {
        $validSources = implode(',', array_merge(array_keys(IgDmAutomationService::TARGET_SEARCH_SOURCES), ['manual']));
        $validated = $request->validate([
            'group_id' => ['nullable', 'integer', 'min:1'],
            'name' => ['required_without:group_id', 'nullable', 'string', 'max:180'],
            'keyword' => ['nullable', 'string', 'max:180'],
            'search_source' => ['nullable', 'string', 'in:'.$validSources],
            'search_connection_id' => ['nullable', 'integer', 'min:1'],
            'targets' => ['required', 'array', 'min:1'],
            'targets.*.ig_user_id' => ['required', 'string', 'max:64'],
            'targets.*.username' => ['required', 'string', 'max:120'],
            'targets.*.full_name' => ['nullable', 'string', 'max:180'],
            'targets.*.avatar_url' => ['nullable', 'string', 'max:1000'],
            'targets.*.biography' => ['nullable', 'string', 'max:1000'],
            'targets.*.follower_count' => ['nullable', 'integer', 'min:0'],
            'targets.*.is_private' => ['nullable', 'boolean'],
            'targets.*.is_verified' => ['nullable', 'boolean'],
            'targets.*.source_label' => ['nullable', 'string', 'max:80'],
            'targets.*.is_selected' => ['nullable', 'boolean'],
        ]);

        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();

        if (! empty($validated['group_id'])) {
            $group = IgDmTargetGroup::query()
                ->accessibleBy($user, $workspaceId)
                ->whereKey((int) $validated['group_id'])
                ->first();

            if (! $group) {
                return response()->json(['ok' => false, 'message' => 'Grup target tidak ditemukan.'], 404);
            }
        } else {
            $searchConnId = null;
            if (! empty($validated['search_connection_id'])) {
                try {
                    $conn = $this->dmService->requireEligibleSender((int) $validated['search_connection_id'], $user, $workspaceId);
                    $searchConnId = $conn->id;
                } catch (Throwable $e) {
                    return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
                }
            }

            $group = IgDmTargetGroup::query()->create([
                'workspace_id' => $workspaceId,
                'user_id' => $user?->id,
                'name' => trim((string) $validated['name']),
                'keyword' => isset($validated['keyword']) ? trim((string) $validated['keyword']) : null,
                'search_source' => $validated['search_source'] ?? 'search_users',
                'search_connection_id' => $searchConnId,
            ]);
        }

        $savedCount = 0;
        $selectedCount = 0;
        foreach ($validated['targets'] as $t) {
            $isSelected = (bool) ($t['is_selected'] ?? true);
            if (! $isSelected) {
                continue;
            }
            $selectedCount++;

            IgDmTargetGroupItem::query()->updateOrCreate(
                [
                    'group_id' => $group->id,
                    'ig_user_id' => (string) $t['ig_user_id'],
                ],
                [
                    'workspace_id' => $workspaceId,
                    'username' => ltrim(trim((string) $t['username']), '@'),
                    'full_name' => isset($t['full_name']) ? trim((string) $t['full_name']) : null,
                    'avatar_url' => $t['avatar_url'] ?? null,
                    'biography' => $t['biography'] ?? null,
                    'follower_count' => $t['follower_count'] ?? null,
                    'is_private' => (bool) ($t['is_private'] ?? false),
                    'is_verified' => (bool) ($t['is_verified'] ?? false),
                    'source_label' => $t['source_label'] ?? null,
                    'is_selected' => true,
                ]
            );
            $savedCount++;
        }

        if ($selectedCount === 0) {
            if (empty($validated['group_id'])) {
                $group->delete();
            }

            return response()->json([
                'ok' => false,
                'message' => 'Pilih minimal 1 target yang ingin disimpan ke grup.',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'group_id' => $group->id,
            'detail_url' => route('dm.targets.show', $group),
            'saved_count' => $savedCount,
            'message' => "{$savedCount} target tersimpan ke grup \"{$group->name}\".",
        ], 201);
    }

    public function updateTargetGroup(Request $request, IgDmTargetGroup $group): JsonResponse
    {
        if (! $this->canAccessGroup($request, $group)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'keyword' => ['nullable', 'string', 'max:180'],
        ]);

        $group->update([
            'name' => trim((string) $validated['name']),
            'keyword' => isset($validated['keyword']) && trim((string) $validated['keyword']) !== ''
                ? trim((string) $validated['keyword'])
                : null,
        ]);

        return response()->json([
            'ok' => true,
            'group' => [
                'id' => $group->id,
                'name' => $group->name,
                'keyword' => $group->keyword,
            ],
            'message' => "Grup \"{$group->name}\" berhasil diperbarui.",
        ]);
    }

    public function toggleTargetGroupItem(Request $request, IgDmTargetGroup $group, IgDmTargetGroupItem $item): JsonResponse
    {
        if (! $this->canAccessGroup($request, $group) || (int) $item->group_id !== (int) $group->id) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $validated = $request->validate([
            'is_selected' => ['required', 'boolean'],
        ]);

        $item->update(['is_selected' => (bool) $validated['is_selected']]);

        return response()->json(['ok' => true, 'is_selected' => $item->is_selected]);
    }

    public function destroyTargetGroupItem(Request $request, IgDmTargetGroup $group, IgDmTargetGroupItem $item): JsonResponse
    {
        if (! $this->canAccessGroup($request, $group) || (int) $item->group_id !== (int) $group->id) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $item->delete();

        return response()->json(['ok' => true, 'message' => 'Target dihapus dari grup.']);
    }

    public function destroyTargetGroup(Request $request, IgDmTargetGroup $group): JsonResponse
    {
        if (! $this->canAccessGroup($request, $group)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $group->delete();

        return response()->json(['ok' => true, 'message' => 'Grup target dihapus.']);
    }

    /**
     * Audit/filter targets in an existing group with AI relevance scoring.
     */
    public function aiFilterTargetGroup(Request $request, IgDmTargetGroup $group): JsonResponse
    {
        if (! $this->canAccessGroup($request, $group)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $validated = $request->validate([
            'criteria' => ['required', 'string', 'max:2000'],
            'min_score' => ['nullable', 'integer', 'min:1', 'max:100'],
            'blacklist_keywords' => ['nullable', 'array'],
            'blacklist_keywords.*' => ['nullable', 'string', 'max:100'],
            'skip_private' => ['nullable', 'boolean'],
            'uncheck_irrelevant' => ['nullable', 'boolean'],
        ]);

        $items = $group->items()->orderBy('id')->get();
        if ($items->isEmpty()) {
            return response()->json(['ok' => false, 'message' => 'Grup ini belum memiliki akun target untuk difilter.'], 422);
        }

        $candidates = $items->map(fn (IgDmTargetGroupItem $it) => [
            'item_id' => $it->id,
            'ig_user_id' => (string) $it->ig_user_id,
            'username' => (string) $it->username,
            'full_name' => (string) $it->full_name,
            'biography' => (string) $it->biography,
            'follower_count' => $it->follower_count,
            'is_private' => (bool) $it->is_private,
        ])->all();

        $uncheck = array_key_exists('uncheck_irrelevant', $validated) ? (bool) $validated['uncheck_irrelevant'] : true;

        try {
            $evaluated = $this->growthAdvisor->evaluateCandidates(
                $candidates,
                (string) $validated['criteria'],
                $request->user()?->id,
                [
                    'blacklist_keywords' => $validated['blacklist_keywords'] ?? [],
                    'min_score' => (int) ($validated['min_score'] ?? 70),
                    'skip_private' => array_key_exists('skip_private', $validated) ? (bool) $validated['skip_private'] : false,
                    'ai_enabled' => true,
                    'strict_ai' => true,
                ]
            );
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $byItemId = [];
        foreach ($evaluated as $row) {
            $byItemId[(int) $row['item_id']] = $row;
        }

        $relevantCount = 0;
        $rejectedCount = 0;
        foreach ($items as $item) {
            $ev = $byItemId[$item->id] ?? null;
            if (! $ev) {
                continue;
            }
            $isRel = ! empty($ev['ai_relevant']);
            $item->ai_score = (int) ($ev['ai_score'] ?? 0);
            $item->ai_reason = Str::limit((string) ($ev['ai_reason'] ?? ''), 250, '');
            $item->ai_relevant = $isRel;
            if (! $isRel && $uncheck) {
                $item->is_selected = false;
            } elseif ($isRel) {
                $item->is_selected = true;
            }
            $item->save();

            if ($isRel) {
                $relevantCount++;
            } else {
                $rejectedCount++;
            }
        }

        return response()->json([
            'ok' => true,
            'relevant_count' => $relevantCount,
            'rejected_count' => $rejectedCount,
            'message' => "Filter AI selesai: {$relevantCount} relevan, {$rejectedCount} ditolak/dilepas centangnya.",
        ]);
    }

    /**
     * Create a DM automation campaign using either a saved Target Group (`target_group_id`) or inline targets.
     */
    public function storeCampaign(Request $request): JsonResponse
    {
        $validSources = implode(',', array_merge(array_keys(IgDmAutomationService::TARGET_SEARCH_SOURCES), ['manual']));
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'target_group_id' => ['required_without:targets', 'nullable', 'integer', 'min:1'],
            'keyword' => ['nullable', 'string', 'max:180'],
            'search_source' => ['nullable', 'string', 'in:'.$validSources],
            'search_connection_id' => ['nullable', 'integer', 'min:1'],
            'sender_connection_id' => ['required', 'integer', 'min:1'],
            'wa_template_id' => ['nullable', 'integer', 'min:1'],
            'message_variants' => ['nullable', 'array'],
            'message_variants.*' => ['nullable', 'string', 'max:2000'],
            'hourly_limit' => ['required', 'integer', 'min:1', 'max:40'],
            'daily_limit' => ['required', 'integer', 'min:1', 'max:150'],
            'delay_min_seconds' => ['required', 'integer', 'min:15', 'max:3600'],
            'delay_max_seconds' => ['required', 'integer', 'min:15', 'max:3600'],
            'active_hours_start' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'active_hours_end' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'skip_already_dmed' => ['nullable', 'boolean'],
            'follow_before_dm' => ['nullable', 'boolean'],
            'follow_delay_seconds' => ['nullable', 'integer', 'min:0', 'max:30'],
            'like_before_dm' => ['nullable', 'boolean'],
            'like_posts_min' => ['nullable', 'integer', 'min:1', 'max:10'],
            'like_posts_max' => ['nullable', 'integer', 'min:1', 'max:10'],
            'like_recent_pool' => ['nullable', 'integer', 'min:2', 'max:15'],
            'start_immediately' => ['nullable', 'boolean'],
            'start_now' => ['nullable', 'boolean'],
            'targets' => ['required_without:target_group_id', 'nullable', 'array', 'min:1'],
            'targets.*.ig_user_id' => ['required', 'string', 'max:64'],
            'targets.*.username' => ['required', 'string', 'max:120'],
            'targets.*.full_name' => ['nullable', 'string', 'max:180'],
            'targets.*.avatar_url' => ['nullable', 'string', 'max:1000'],
            'targets.*.biography' => ['nullable', 'string', 'max:1000'],
            'targets.*.follower_count' => ['nullable', 'integer', 'min:0'],
            'targets.*.is_private' => ['nullable', 'boolean'],
            'targets.*.is_verified' => ['nullable', 'boolean'],
            'targets.*.source_label' => ['nullable', 'string', 'max:80'],
            'targets.*.is_selected' => ['required', 'boolean'],
        ]);

        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();

        try {
            $sender = $this->dmService->requireEligibleSender(
                (int) $validated['sender_connection_id'],
                $user,
                $workspaceId
            );
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $group = null;
        $resolvedTargets = [];
        if (! empty($validated['target_group_id'])) {
            $group = IgDmTargetGroup::query()
                ->accessibleBy($user, $workspaceId)
                ->whereKey((int) $validated['target_group_id'])
                ->first();

            if (! $group) {
                return response()->json(['ok' => false, 'message' => 'Grup target yang dipilih tidak ditemukan.'], 422);
            }

            $groupItems = $group->items()->where('is_selected', true)->orderBy('id')->get();
            foreach ($groupItems as $gi) {
                $resolvedTargets[] = [
                    'ig_user_id' => $gi->ig_user_id,
                    'username' => $gi->username,
                    'full_name' => $gi->full_name,
                    'avatar_url' => $gi->avatar_url,
                    'biography' => $gi->biography,
                    'follower_count' => $gi->follower_count,
                    'is_private' => $gi->is_private,
                    'is_verified' => $gi->is_verified,
                    'source_label' => $gi->source_label,
                    'is_selected' => true,
                ];
            }
        } else {
            $resolvedTargets = $validated['targets'] ?? [];
        }

        $searchConnId = $group?->search_connection_id;
        if (! empty($validated['search_connection_id'])) {
            try {
                $searchConn = $this->dmService->requireEligibleSender(
                    (int) $validated['search_connection_id'],
                    $user,
                    $workspaceId
                );
                $searchConnId = $searchConn->id;
            } catch (Throwable $e) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }
        }

        $templateId = ! empty($validated['wa_template_id']) ? (int) $validated['wa_template_id'] : null;
        if ($templateId !== null) {
            $tplExists = WaTemplate::query()
                ->accessibleBy($user, $workspaceId)
                ->whereKey($templateId)
                ->exists();
            if (! $tplExists) {
                return response()->json(['ok' => false, 'message' => 'Template yang dipilih tidak ditemukan.'], 422);
            }
        }

        $variants = array_values(array_filter(
            array_map(fn ($v) => trim((string) $v), (array) ($validated['message_variants'] ?? [])),
            fn (string $v) => $v !== ''
        ));

        if ($templateId === null && $variants === []) {
            return response()->json([
                'ok' => false,
                'message' => 'Pilih template atau isi minimal 1 varian teks pesan DM.',
            ], 422);
        }

        $selectedCount = count(array_filter($resolvedTargets, fn ($t) => ! empty($t['is_selected'])));
        if ($selectedCount === 0) {
            return response()->json([
                'ok' => false,
                'message' => 'Grup atau daftar target tidak memiliki akun terpilih untuk dikirim.',
            ], 422);
        }

        $minDelay = (int) $validated['delay_min_seconds'];
        $maxDelay = max($minDelay, (int) $validated['delay_max_seconds']);
        $startNow = (bool) ($validated['start_immediately'] ?? ($validated['start_now'] ?? true));
        $followBeforeDm = (bool) ($validated['follow_before_dm'] ?? false);
        $followDelaySec = max(0, min(30, (int) ($validated['follow_delay_seconds'] ?? 5)));
        $likeBeforeDm = (bool) ($validated['like_before_dm'] ?? false);
        $likeMin = max(1, min(10, (int) ($validated['like_posts_min'] ?? 1)));
        $likeMax = max($likeMin, min(10, (int) ($validated['like_posts_max'] ?? 3)));
        $likePool = max(2, min(15, (int) ($validated['like_recent_pool'] ?? 6)));

        $campaign = IgDmCampaign::query()->create([
            'workspace_id' => $workspaceId,
            'user_id' => $user?->id,
            'target_group_id' => $group?->id,
            'name' => trim($validated['name']),
            'keyword' => isset($validated['keyword']) ? trim((string) $validated['keyword']) : $group?->keyword,
            'search_source' => $validated['search_source'] ?? ($group?->search_source ?: 'search_users'),
            'search_connection_id' => $searchConnId,
            'sender_connection_id' => $sender->id,
            'wa_template_id' => $templateId,
            'message_variants' => $variants !== [] ? $variants : null,
            'last_variant_index' => 0,
            'hourly_limit' => (int) $validated['hourly_limit'],
            'daily_limit' => (int) $validated['daily_limit'],
            'delay_min_seconds' => $minDelay,
            'delay_max_seconds' => $maxDelay,
            'active_hours_start' => $validated['active_hours_start'] ?? null,
            'active_hours_end' => $validated['active_hours_end'] ?? null,
            'skip_already_dmed' => (bool) ($validated['skip_already_dmed'] ?? true),
            'follow_before_dm' => $followBeforeDm,
            'follow_delay_seconds' => $followDelaySec,
            'like_before_dm' => $likeBeforeDm,
            'like_posts_min' => $likeMin,
            'like_posts_max' => $likeMax,
            'like_recent_pool' => $likePool,
            'status' => $startNow ? 'running' : 'draft',
            'next_run_at' => $startNow ? now() : null,
            'started_at' => $startNow ? now() : null,
        ]);

        foreach ($resolvedTargets as $t) {
            $isSelected = (bool) $t['is_selected'];
            IgDmTarget::query()->create([
                'campaign_id' => $campaign->id,
                'workspace_id' => $workspaceId,
                'sender_connection_id' => $sender->id,
                'ig_user_id' => (string) $t['ig_user_id'],
                'username' => ltrim(trim((string) $t['username']), '@'),
                'full_name' => isset($t['full_name']) ? trim((string) $t['full_name']) : null,
                'avatar_url' => $t['avatar_url'] ?? null,
                'biography' => $t['biography'] ?? null,
                'follower_count' => $t['follower_count'] ?? null,
                'is_private' => (bool) ($t['is_private'] ?? false),
                'is_verified' => (bool) ($t['is_verified'] ?? false),
                'source_label' => $t['source_label'] ?? null,
                'is_selected' => $isSelected,
                'status' => $isSelected ? ($startNow ? 'queued' : 'pending') : 'skipped',
            ]);
        }

        return response()->json([
            'ok' => true,
            'campaign_id' => $campaign->id,
            'detail_url' => route('dm.campaigns.show', $campaign),
            'status' => $campaign->status,
            'selected_count' => $selectedCount,
            'message' => $startNow
                ? "Campaign \"{$campaign->name}\" dibuat dan mulai dijalankan sesuai jadwal batas aman."
                : "Campaign \"{$campaign->name}\" disimpan sebagai draft.",
        ], 201);
    }

    public function updateStatus(Request $request, IgDmCampaign $campaign): JsonResponse
    {
        if (! $this->canAccessCampaign($request, $campaign)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $validated = $request->validate([
            'action' => ['required', 'string', 'in:start,pause,run_now'],
        ]);

        $action = $validated['action'];

        if ($action === 'pause') {
            $campaign->update([
                'status' => 'paused',
                'pause_reason' => 'Dijeda manual oleh user.',
                'next_run_at' => null,
            ]);

            return response()->json(['ok' => true, 'status' => 'paused', 'message' => 'Campaign dijeda.']);
        }

        try {
            $this->dmService->requireEligibleSender(
                (int) $campaign->sender_connection_id,
                $request->user(),
                $campaign->workspace_id
            );
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        if ($action === 'start') {
            $campaign->targets()
                ->where('is_selected', true)
                ->where('status', 'pending')
                ->update(['status' => 'queued']);

            $campaign->update([
                'status' => 'running',
                'pause_reason' => null,
                'started_at' => $campaign->started_at ?? now(),
                'next_run_at' => now(),
            ]);

            return response()->json(['ok' => true, 'status' => 'running', 'message' => 'Campaign dijalankan.']);
        }

        if ($campaign->status !== 'running') {
            $campaign->update([
                'status' => 'running',
                'pause_reason' => null,
                'started_at' => $campaign->started_at ?? now(),
            ]);
        }

        $step = $this->dmService->processSingleStep($campaign->fresh(), true);

        return response()->json([
            'ok' => $step['status'] !== 'error_paused',
            'step' => $step,
            'message' => $step['message'],
        ]);
    }

    public function destroyCampaign(Request $request, IgDmCampaign $campaign): JsonResponse
    {
        if (! $this->canAccessCampaign($request, $campaign)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $campaign->delete();

        return response()->json(['ok' => true, 'message' => 'Campaign DM dihapus.']);
    }

    /**
     * Send DM manually to a single target immediately via Aiograpi.
     */
    public function sendTargetManually(Request $request, IgDmCampaign $campaign, IgDmTarget $target): JsonResponse
    {
        if (! $this->canAccessCampaign($request, $campaign)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }
        if ((int) $target->campaign_id !== (int) $campaign->id) {
            return response()->json(['ok' => false, 'message' => 'Target tidak ditemukan pada campaign ini.'], 404);
        }

        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:2000'],
            'follow_before_dm' => ['nullable', 'boolean'],
        ]);

        try {
            $res = $this->dmService->sendTargetManually(
                $campaign,
                $target,
                $validated['message'] ?? null,
                array_key_exists('follow_before_dm', $validated) ? (bool) $validated['follow_before_dm'] : null
            );

            return response()->json([
                'ok' => true,
                'message' => $res['message'],
                'detail' => $this->dmService->getCampaignDetail($campaign->fresh()),
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage() ?: 'Gagal mengirim DM manual.',
                'detail' => $this->dmService->getCampaignDetail($campaign->fresh()),
            ], 422);
        }
    }

    /**
     * Mark a single target as already sent manually (without calling Aiograpi).
     */
    public function markTargetSentManually(Request $request, IgDmCampaign $campaign, IgDmTarget $target): JsonResponse
    {
        if (! $this->canAccessCampaign($request, $campaign)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }
        if ((int) $target->campaign_id !== (int) $campaign->id) {
            return response()->json(['ok' => false, 'message' => 'Target tidak ditemukan pada campaign ini.'], 404);
        }

        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:2000'],
            'mark_followed' => ['nullable', 'boolean'],
        ]);

        $res = $this->dmService->markTargetSentManually(
            $campaign,
            $target,
            $validated['message'] ?? null,
            (bool) ($validated['mark_followed'] ?? false)
        );

        return response()->json([
            'ok' => true,
            'message' => $res['message'],
            'detail' => $this->dmService->getCampaignDetail($campaign->fresh()),
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $data = $this->dmService->getWorkspaceStats($request->user(), $workspaceId, [
            'status' => (string) $request->query('status', 'all'),
            'campaign_id' => $request->query('campaign_id'),
            'sender_id' => $request->query('sender_id'),
            'q' => (string) $request->query('q', ''),
        ]);

        return response()->json(['ok' => true] + $data);
    }

    public function toggleOptout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ig_user_id' => ['required', 'string', 'max:64'],
            'username' => ['nullable', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'max:180'],
            'remove' => ['nullable', 'boolean'],
        ]);

        $workspaceId = $this->activeWorkspaceId($request);

        if ($request->boolean('remove')) {
            IgDmOptout::query()
                ->when($workspaceId !== null && $workspaceId !== '', fn ($q) => $q->where('workspace_id', $workspaceId))
                ->where('ig_user_id', $validated['ig_user_id'])
                ->delete();

            return response()->json(['ok' => true, 'opted_out' => false, 'message' => 'Target dihapus dari daftar abaikan.']);
        }

        IgDmOptout::query()->updateOrCreate(
            [
                'workspace_id' => $workspaceId,
                'ig_user_id' => $validated['ig_user_id'],
            ],
            [
                'username' => isset($validated['username']) ? ltrim(trim($validated['username']), '@') : null,
                'reason' => $validated['reason'] ?? 'Ditandai jangan DM lagi',
            ]
        );

        return response()->json(['ok' => true, 'opted_out' => true, 'message' => 'Target ditandai jangan DM lagi.']);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $data = $this->dmService->getWorkspaceStats($request->user(), $workspaceId, [
            'status' => (string) $request->query('status', 'all'),
            'campaign_id' => $request->query('campaign_id'),
            'sender_id' => $request->query('sender_id'),
            'q' => (string) $request->query('q', ''),
        ]);

        return Response::streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Target Username', 'Nama', 'Campaign', 'Keyword', 'Akun Pengirim (Aiograpi)', 'Status', 'Waktu Terkirim', 'Pesan Terkirim', 'Catatan Error']);

            foreach ($data['results'] as $row) {
                fputcsv($out, [
                    '@'.$row['username'],
                    $row['full_name'] ?? '',
                    $row['campaign_name'] ?? '',
                    $row['keyword'] ?? '',
                    $row['sender_label'] ?? '',
                    $row['status'] ?? '',
                    $row['sent_at_wib'] ?? '',
                    $row['rendered_message'] ?? '',
                    $row['error_message'] ?? '',
                ]);
            }

            fclose($out);
        }, 'hasil-dm-instagram.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Same-origin image proxy for Instagram CDN profile pictures (bypasses CORP: same-origin & hotlink blocking).
     */
    public function proxyAvatar(Request $request): HttpResponse
    {
        $rawUrl = trim((string) $request->query('u', ''));
        $label = trim((string) $request->query('n', 'I'));
        $initial = mb_strtoupper(mb_substr(ltrim($label, '@') !== '' ? ltrim($label, '@') : 'I', 0, 1));

        $parts = $rawUrl !== '' ? @parse_url($rawUrl) : false;
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';

        $allowedHost = $scheme === 'https'
            && $host !== ''
            && empty($parts['user'])
            && empty($parts['pass'])
            && preg_match('/(^|\.)(cdninstagram\.com|fbcdn\.net|instagram\.com)$/i', $host) === 1;

        if ($allowedHost) {
            $cacheKey = 'ig_dm_avatar_v2:'.sha1($rawUrl);
            try {
                $cached = Cache::get($cacheKey);
                if (is_array($cached) && ! empty($cached['b64']) && ! empty($cached['mime'])) {
                    $decoded = base64_decode((string) $cached['b64'], true);
                    if ($decoded !== false && $decoded !== '') {
                        return response($decoded, 200, [
                            'Content-Type' => (string) $cached['mime'],
                            'Cache-Control' => 'public, max-age=21600',
                            'Cross-Origin-Resource-Policy' => 'same-origin',
                        ]);
                    }
                }
            } catch (Throwable) {
                // Continue to fetch live image
            }

            try {
                $resp = Http::withoutRedirecting()
                    ->timeout(6)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                        'Accept' => 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
                    ])
                    ->get($rawUrl);

                $mime = strtolower(trim(explode(';', (string) $resp->header('Content-Type'))[0]));
                $body = $resp->body();

                if ($resp->successful() && str_starts_with($mime, 'image/') && $body !== '' && strlen($body) <= 5 * 1024 * 1024) {
                    try {
                        Cache::put($cacheKey, ['mime' => $mime, 'b64' => base64_encode($body)], now()->addHours(6));
                    } catch (Throwable) {
                        // Do not fail image response if cache write fails
                    }

                    return response($body, 200, [
                        'Content-Type' => $mime,
                        'Cache-Control' => 'public, max-age=21600',
                        'Cross-Origin-Resource-Policy' => 'same-origin',
                    ]);
                }
            } catch (Throwable) {
                // Fall back to clean SVG initial avatar
            }
        }

        $safeInitial = htmlspecialchars($initial, ENT_QUOTES, 'UTF-8');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="72" height="72" viewBox="0 0 72 72">'
            .'<rect width="72" height="72" rx="36" fill="#e7f0ff"/>'
            .'<text x="50%" y="52%" dominant-baseline="middle" text-anchor="middle" fill="#1d4ed8" font-family="system-ui,-apple-system,sans-serif" font-size="28" font-weight="700">'
            .$safeInitial
            .'</text></svg>';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
    }

    public function extensionTokensIndex(Request $request): JsonResponse
    {
        $tokens = DmExtensionToken::tableReady()
            ? DmExtensionToken::query()
                ->where('user_id', $request->user()?->id)
                ->orderByDesc('id')
                ->get()
                ->map(fn (DmExtensionToken $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'token_prefix' => $t->token_prefix,
                    'last_used_wib' => $t->last_used_at
                        ? $t->last_used_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB'
                        : 'Belum pernah dipakai',
                    'created_wib' => optional($t->created_at)?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB',
                ])
                ->values()
                ->all()
            : [];

        return response()->json([
            'ok' => true,
            'tokens' => $tokens,
            'download_url' => route('dm.extension.download'),
            'server_url' => url('/'),
        ]);
    }

    public function storeExtensionToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        $plain = 'tbr_ext_'.Str::random(40);
        $record = DmExtensionToken::query()->create([
            'user_id' => $request->user()->id,
            'name' => trim((string) $validated['name']),
            'token_hash' => hash('sha256', $plain),
            'token_prefix' => substr($plain, 0, 14).'...',
        ]);

        return response()->json([
            'ok' => true,
            'token' => $plain,
            'server_url' => url('/'),
            'record' => [
                'id' => $record->id,
                'name' => $record->name,
                'token_prefix' => $record->token_prefix,
            ],
            'message' => 'Token Ekstensi Chrome berhasil dibuat. Simpan token ini karena hanya ditampilkan satu kali.',
        ], 201);
    }

    public function destroyExtensionToken(Request $request, DmExtensionToken $token): JsonResponse
    {
        if ((int) $token->user_id !== (int) $request->user()?->id && ! $request->user()?->isAdmin()) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $token->delete();

        return response()->json(['ok' => true, 'message' => 'Token ekstensi dicabut.']);
    }

    public function downloadExtensionZip(): BinaryFileResponse|JsonResponse
    {
        $extDir = base_path('chrome-extension');
        if (! is_dir($extDir) || ! class_exists(ZipArchive::class)) {
            return response()->json([
                'ok' => false,
                'message' => 'Paket Ekstensi Chrome belum tersedia di server.',
            ], 404);
        }

        $tmpZip = tempnam(sys_get_temp_dir(), 'tebar_ext_').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return response()->json(['ok' => false, 'message' => 'Gagal membuat arsip ZIP ekstensi.'], 500);
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($extDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $filePath = $file->getRealPath();
            if ($filePath === false) {
                continue;
            }
            $relPath = 'tebar-ig-extension/'.str_replace('\\', '/', substr($filePath, strlen($extDir) + 1));
            $zip->addFile($filePath, $relPath);
        }
        $zip->close();

        return response()->download($tmpZip, 'tebar-ig-target-collector-extension.zip', [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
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

    private function canAccessCampaign(Request $request, IgDmCampaign $campaign): bool
    {
        return IgDmCampaign::query()
            ->accessibleBy($request->user(), $this->activeWorkspaceId($request))
            ->whereKey($campaign->id)
            ->exists();
    }

    private function canAccessGroup(Request $request, IgDmTargetGroup $group): bool
    {
        return IgDmTargetGroup::query()
            ->accessibleBy($request->user(), $this->activeWorkspaceId($request))
            ->whereKey($group->id)
            ->exists();
    }
}
