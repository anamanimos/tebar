<?php

namespace App\Http\Controllers;

use App\Models\IgDmCampaign;
use App\Models\IgDmOptout;
use App\Models\IgDmTarget;
use App\Models\WaTemplate;
use App\Services\IgDmAutomationService;
use App\Services\TebarAccountService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class IgDmAutomationController extends Controller
{
    public function __construct(
        private readonly IgDmAutomationService $dmService,
        private readonly TebarAccountService $accountService,
        private readonly WorkspaceContextResolver $workspaceResolver,
    ) {}

    public function index(Request $request): View
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $user = $request->user();

        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');
        $payload = $this->accountService->listAccounts(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
            false
        );

        $senders = $this->dmService->listEligibleAiograpiSenders($user, $workspaceId);
        $templates = WaTemplate::tableReady()
            ? WaTemplate::query()
                ->accessibleBy($user, $workspaceId)
                ->where('is_active', true)
                ->orderByDesc('id')
                ->get()
            : collect();

        $statsData = $this->dmService->getWorkspaceStats($user, $workspaceId, [
            'status' => (string) $request->query('status', 'all'),
            'campaign_id' => $request->query('campaign_id'),
            'sender_id' => $request->query('sender_id'),
            'q' => (string) $request->query('q', ''),
        ]);

        return view('dm-automation', [
            'activeNav' => 'dm-automation',
            'payload' => $payload,
            'senders' => $senders,
            'templates' => $templates,
            'statsData' => $statsData,
            'workspaceId' => $workspaceId,
        ]);
    }

    /**
     * Search Instagram target candidates by keyword using an active Aiograpi account.
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search_connection_id' => ['required', 'integer', 'min:1'],
            'keyword' => ['required', 'string', 'min:2', 'max:120'],
            'source' => ['required', 'string', 'in:search_users,hashtag_recent,hashtag_top'],
            'limit' => ['nullable', 'integer', 'min:5', 'max:60'],
        ]);

        $workspaceId = $this->activeWorkspaceId($request);

        try {
            $conn = $this->dmService->requireEligibleSender(
                (int) $validated['search_connection_id'],
                $request->user(),
                $workspaceId
            );

            $candidates = $this->dmService->searchCandidates(
                $conn,
                $validated['keyword'],
                $validated['source'],
                (int) ($validated['limit'] ?? 30),
                $workspaceId
            );

            return response()->json([
                'ok' => true,
                'count' => count($candidates),
                'candidates' => $candidates,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Create a curated DM automation campaign + targets, enforcing Aiograpi-only sender.
     */
    public function storeCampaign(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'keyword' => ['nullable', 'string', 'max:180'],
            'search_source' => ['nullable', 'string', 'in:search_users,hashtag_recent,hashtag_top,manual'],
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
            'start_immediately' => ['nullable', 'boolean'],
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

        $searchConnId = null;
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

        $selectedCount = count(array_filter($validated['targets'], fn ($t) => ! empty($t['is_selected'])));
        if ($selectedCount === 0) {
            return response()->json([
                'ok' => false,
                'message' => 'Pilih minimal 1 target akun Instagram untuk dimasukkan ke campaign DM.',
            ], 422);
        }

        $minDelay = (int) $validated['delay_min_seconds'];
        $maxDelay = max($minDelay, (int) $validated['delay_max_seconds']);
        $startNow = (bool) ($validated['start_immediately'] ?? true);

        $campaign = IgDmCampaign::query()->create([
            'workspace_id' => $workspaceId,
            'user_id' => $user?->id,
            'name' => trim($validated['name']),
            'keyword' => isset($validated['keyword']) ? trim((string) $validated['keyword']) : null,
            'search_source' => $validated['search_source'] ?? 'search_users',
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
            'status' => $startNow ? 'running' : 'draft',
            'next_run_at' => $startNow ? now() : null,
            'started_at' => $startNow ? now() : null,
        ]);

        foreach ($validated['targets'] as $t) {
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

        // Verify sender is still active Aiograpi account before starting/running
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

        // run_now: process 1 step immediately (respecting hourly/daily/quiet-hour limits)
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
}
