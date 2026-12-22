<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\TebarAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountController extends Controller
{
    public function __construct(
        private readonly TebarAccountService $tebarService,
    ) {}

    /**
     * Beranda (/) overview page duplicating GO HIDRO desktop & mobile theme.
     */
    public function home(Request $request): View
    {
        $payload = $this->fetchAccounts($request, false);

        return view('home', [
            'payload' => $payload,
            'activeNav' => 'home',
        ]);
    }

    /**
     * Connected Accounts (/akun) page powered by GET https://api.tebar.app/v1/accounts.
     */
    public function index(Request $request): View
    {
        $forceRefresh = $request->boolean('refresh');
        $payload = $this->fetchAccounts($request, $forceRefresh);
        $user = $request->user();
        $workspacesList = ($user && \Illuminate\Support\Facades\Schema::hasTable('workspaces'))
            ? $user->accessibleWorkspacesQuery()->orderBy('name')->get(['workspaces.id', 'workspaces.name'])
                ->map(fn ($w) => ['id' => (string) $w->id, 'name' => (string) $w->name])
                ->values()
                ->all()
            : [];

        return view('akun', [
            'payload' => $payload,
            'activeNav' => 'akun',
            'initialStatus' => (string) $request->query('status', 'all'),
            'workspacesList' => $workspacesList,
        ]);
    }

    /**
     * JSON proxy endpoint (/api/accounts) so browser refreshes never expose API keys.
     */
    public function apiIndex(Request $request): JsonResponse
    {
        $forceRefresh = $request->boolean('refresh');
        $payload = $this->fetchAccounts($request, $forceRefresh);

        return response()->json($payload);
    }

    /**
     * Save or clear persistent Tebar API key & optional Tebar-Profile header in the `settings` table.
     */
    public function saveConfig(Request $request): RedirectResponse|JsonResponse
    {
        $uid = $request->user() ? (int) $request->user()->id : null;

        if ($request->boolean('clear')) {
            Setting::setMany(['tebar.api_key' => ''], $uid);
            $request->session()->forget(['tebar_api_key', 'tebar_profile_id']);
            Cache::flush();

            if ($request->expectsJson()) {
                return response()->json([
                    'cleared' => true,
                    'message' => 'Konfigurasi API Tebar dihapus dari pengaturan.',
                ]);
            }

            return redirect()->back(fallback: route('akun.index'))->with('toast', 'Konfigurasi API Tebar dihapus dari pengaturan.');
        }

        $validated = $request->validate([
            'api_key' => ['required', 'string', 'max:255'],
            'profile_id' => ['nullable', 'string', 'max:120'],
        ]);

        $pairs = [
            'tebar.api_key' => trim($validated['api_key']),
        ];

        if ($request->exists('profile_id')) {
            $pairs['tebar.profile_id'] = trim((string) ($validated['profile_id'] ?? ''));
        }

        Setting::setMany($pairs, $uid);
        $request->session()->forget(['tebar_api_key', 'tebar_profile_id']);
        Cache::flush();

        if ($request->expectsJson()) {
            return response()->json([
                'saved' => true,
                'message' => 'API Key Tebar tersimpan di pengaturan.',
            ]);
        }

        $referer = (string) $request->headers->get('referer', '');
        if (str_contains($referer, '/posts')) {
            return redirect()->route('posts.index', ['refresh' => 1])->with('toast', 'API Key Tebar tersimpan di pengaturan.');
        }

        if (str_contains($referer, '/akun')) {
            return redirect()->route('akun.index', ['refresh' => 1])->with('toast', 'API Key Tebar tersimpan di pengaturan.');
        }

        return redirect()->back(fallback: route('home'))->with('toast', 'API Key Tebar tersimpan di pengaturan.');
    }

    /**
     * Export current accounts table as CSV.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $payload = $this->fetchAccounts($request, false);
        $accounts = $payload['accounts'];

        return Response::streamDownload(function () use ($accounts) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Nama', 'Username', 'Platform', 'Terhubung Sejak', 'Status']);

            foreach ($accounts as $acc) {
                fputcsv($out, [
                    $acc['display_name'],
                    $acc['username'],
                    $acc['platform_label'],
                    $acc['connected_at_formatted'],
                    $acc['status_label'],
                ]);
            }

            fclose($out);
        }, 'daftar-akun-tebar.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchAccounts(Request $request, bool $forceRefresh): array
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');

        return $this->tebarService->listAccounts(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
            $forceRefresh,
        );
    }
}
