<?php

namespace App\Http\Controllers;

use App\Models\InstagramConnection;
use App\Services\IgStatisticsService;
use App\Services\TebarAccountService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Throwable;

class StatisticsController extends Controller
{
    public function __construct(
        private readonly IgStatisticsService $statisticsService,
        private readonly TebarAccountService $accountService,
        private readonly WorkspaceContextResolver $workspaceResolver,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $workspaceId = $this->activeWorkspaceId($request);
        $accounts = $this->accessibleAccounts($user, $workspaceId);
        $selectedAccount = $this->resolveSelectedAccount($accounts, $request->query('account_id'));

        $filters = $this->extractFilters($request);
        $stats = $this->statisticsService->buildDashboardData($selectedAccount, $filters);

        $accountList = $accounts->map(function (InstagramConnection $c): array {
            $handle = '@'.($c->username ?: $c->session_name);

            return [
                'id' => $c->id,
                'username' => $c->username ?: $c->session_name,
                'handle' => $handle,
                'display_name' => $c->display_name ?: $handle,
                'status' => $c->status,
                'avatar_proxy' => $c->avatar_url
                    ? route('api.dm.avatar', ['u' => $c->avatar_url, 'n' => $c->username ?: 'IG'])
                    : null,
            ];
        })->values()->all();

        return view('statistics.index', [
            'activeNav' => 'statistics',
            'payload' => $this->accountsPayload($request),
            'igAccounts' => $accountList,
            'selectedAccountId' => $selectedAccount?->id,
            'selectedAccount' => $selectedAccount ? collect($accountList)->firstWhere('id', $selectedAccount->id) : null,
            'stats' => $stats,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $user = $request->user();
        $workspaceId = $this->activeWorkspaceId($request);
        $accounts = $this->accessibleAccounts($user, $workspaceId);
        $selectedAccount = $this->resolveSelectedAccount($accounts, $request->query('account_id'));

        $stats = $this->statisticsService->buildDashboardData($selectedAccount, $this->extractFilters($request));

        return response()->json([
            'ok' => true,
            'selected_account_id' => $selectedAccount?->id,
            'stats' => $stats,
        ]);
    }

    public function sync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'account_id' => ['required', 'integer'],
            'range' => ['nullable', 'string', 'in:7d,30d,90d,custom'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        $user = $request->user();
        $workspaceId = $this->activeWorkspaceId($request);
        $conn = $this->findAuthorizedConnection($user, $workspaceId, (int) $validated['account_id']);

        $range = (string) ($validated['range'] ?? '30d');

        try {
            $syncRes = $this->statisticsService->syncConnection($conn, $range, true, true);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $stats = $this->statisticsService->buildDashboardData($conn->fresh(), [
            'range' => $range,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
        ]);

        return response()->json([
            'ok' => true,
            'message' => 'Statistik @'.($conn->username ?: $conn->session_name).' berhasil diperbarui ('.$syncRes['synced_posts'].' post dipindai).',
            'stats' => $stats,
        ]);
    }

    public function storyViewers(Request $request, string $storyPk): JsonResponse
    {
        $accountId = (int) $request->query('account_id', 0);
        if ($accountId <= 0) {
            return response()->json(['ok' => false, 'message' => 'Akun Instagram tidak valid.'], 422);
        }

        $user = $request->user();
        $workspaceId = $this->activeWorkspaceId($request);
        $conn = $this->findAuthorizedConnection($user, $workspaceId, $accountId);

        try {
            $viewers = $this->statisticsService->fetchStoryViewers($conn, $storyPk);

            return response()->json([
                'ok' => true,
                'viewers' => $viewers,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * @return Collection<int, InstagramConnection>
     */
    private function accessibleAccounts(mixed $user, string $workspaceId): Collection
    {
        if (! InstagramConnection::tableReady()) {
            return collect();
        }

        return InstagramConnection::query()
            ->accessibleBy($user, $workspaceId)
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderBy('username')
            ->orderBy('id')
            ->get();
    }

    private function resolveSelectedAccount(Collection $accounts, mixed $requestedId): ?InstagramConnection
    {
        if ($accounts->isEmpty()) {
            return null;
        }

        $reqId = (int) $requestedId;
        if ($reqId > 0) {
            $found = $accounts->firstWhere('id', $reqId);
            if ($found instanceof InstagramConnection) {
                return $found;
            }
        }

        return $accounts->first();
    }

    private function findAuthorizedConnection(mixed $user, string $workspaceId, int $accountId): InstagramConnection
    {
        $conn = InstagramConnection::query()
            ->accessibleBy($user, $workspaceId)
            ->where('id', $accountId)
            ->first();

        abort_if($conn === null, 403, 'Akun Instagram tidak ditemukan di workspace aktif Anda.');

        return $conn;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractFilters(Request $request): array
    {
        return [
            'range' => $request->query('range', '30d'),
            'start_date' => $request->query('start_date'),
            'end_date' => $request->query('end_date'),
            'sort' => $request->query('sort', 'newest'),
            'q' => $request->query('q', ''),
            'per_page' => $request->query('per_page', 10),
            'page' => $request->query('page', 1),
        ];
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
