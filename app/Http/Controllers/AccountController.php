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

        return view('akun', [
            'payload' => $payload,
            'activeNav' => 'akun',
            'initialStatus' => (string) $request->query('status', 'all'),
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
        if ($request->boolean('clear')) {
            Setting::setMany(['tebar.api_key' => '']);
            $request->session()->forget(['tebar_api_key', 'tebar_profile_id']);
            Cache::flush();

            if ($request->expectsJson()) {
                return response()->json(['cleared' => true]);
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

        Setting::setMany($pairs);
        $request->session()->forget(['tebar_api_key', 'tebar_profile_id']);
        Cache::flush();

        if ($request->expectsJson()) {
            return response()->json(['saved' => true]);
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
    public function createConnectLink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'platform' => ['nullable', 'string', 'max:40'],
            'platforms' => ['nullable', 'array'],
            'platforms.*' => ['string', 'max:40'],
            'workspace_id' => ['nullable', 'string', 'max:100'],
        ]);

        $requestedPlatforms = [];
        if (! empty($validated['platforms']) && is_array($validated['platforms'])) {
            $requestedPlatforms = $validated['platforms'];
        } elseif (! empty($validated['platform'])) {
            $requestedPlatforms = [$validated['platform']];
        } else {
            $requestedPlatforms = TebarAccountService::TEBAR_CONNECT_PLATFORMS;
        }

        $state = bin2hex(random_bytes(16));
        $request->session()->put('tebar_connect_state', $state);

        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');

        $result = $this->tebarService->createConnectLink(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
            $requestedPlatforms,
            route('akun.connect.callback'),
            $state,
            $request->getSchemeAndHttpHost(),
            $validated['workspace_id'] ?? null,
        );

        if (! ($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 422);
            if ($status < 400 || $status >= 600) {
                $status = 422;
            }

            return response()->json([
                'ok' => false,
                'code' => $result['error']['code'] ?? 'connect_link_failed',
                'message' => $result['error']['message'] ?? 'Gagal membuat link koneksi Tebar.',
            ], $status);
        }

        $data = $result['data'] ?? [];

        return response()->json([
            'ok' => true,
            'url' => $data['url'] ?? '',
            'profile_id' => $data['profile_id'] ?? '',
            'expires_at' => $data['expires_at'] ?? null,
            'expires_at_wib' => $data['expires_at_wib'] ?? null,
            'platforms' => $data['platforms'] ?? [],
        ]);
    }

    public function connectCallback(Request $request): RedirectResponse
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');

        $this->tebarService->forgetAccountsCache(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
        );

        $error = trim((string) $request->query('error', ''));
        $errorDesc = trim((string) $request->query('error_description', ''));
        $returnedState = trim((string) $request->query('state', ''));
        $expectedState = $request->session()->pull('tebar_connect_state');

        if ($error !== '') {
            $msg = $errorDesc !== '' ? $errorDesc : "Koneksi akun dibatalkan atau gagal ({$error}).";

            return redirect()->route('akun.index', ['refresh' => 1])
                ->with('tebar_connect_error', $msg);
        }

        if (is_string($expectedState) && $expectedState !== '' && $returnedState !== '' && ! hash_equals($expectedState, $returnedState)) {
            return redirect()->route('akun.index', ['refresh' => 1])
                ->with('tebar_connect_error', 'Sesi validasi koneksi tidak cocok. Silakan cek daftar akun Anda.');
        }

        return redirect()->route('akun.index', ['refresh' => 1])
            ->with('tebar_connect_status', 'Koneksi akun sosial melalui Tebar berhasil diselesaikan. Daftar akun telah diperbarui.');
    }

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
