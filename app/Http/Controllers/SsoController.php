<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SsoController extends Controller
{
    public function adminSso(): View
    {
        return view('admin.sso', [
            'activeNav' => 'admin.sso',
            'payload' => ['source' => 'local'],
            'sso' => [
                'client_id' => Setting::getValue('sso_client_id', config('services.sso.client_id', '')),
                'client_secret' => Setting::getValue('sso_client_secret', config('services.sso.client_secret', '')),
                'base_url' => Setting::getValue('sso_base_url', 'https://app.damaijaya.my.id'),
                'api_key' => Setting::getValue('sso.api_key', ''),
                'redirect_uri' => route('sso.callback'),
            ],
        ]);
    }

    public function saveAdminSso(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'base_url' => ['required', 'url'],
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:255'],
        ]);

        $pairs = [
            'sso_base_url' => rtrim($validated['base_url'], '/'),
            'sso_client_id' => trim($validated['client_id']),
        ];
        if (isset($validated['client_secret']) && trim($validated['client_secret']) !== '') {
            $pairs['sso_client_secret'] = trim($validated['client_secret']);
        }
        if (isset($validated['api_key']) && trim($validated['api_key']) !== '') {
            $pairs['sso.api_key'] = trim($validated['api_key']);
        }
        Setting::setMany($pairs, 0);

        return back()->with('status', 'Konfigurasi ERP Damai Jaya berhasil disimpan.');
    }

    public function testConnection(Request $request): \Illuminate\Http\JsonResponse
    {
        $baseUrl = rtrim((string) ($request->input('base_url') ?: Setting::getValue('sso_base_url', 'https://app.damaijaya.my.id')), '/');
        $typedKey = trim((string) $request->input('api_key', ''));
        $apiKey = $typedKey !== '' ? $typedKey : trim((string) Setting::getValue('sso.api_key', ''));

        if ($apiKey === '') {
            return response()->json([
                'ok' => false,
                'message' => 'API Key ERP belum diisi.',
            ], 422);
        }

        try {
            $res = Http::timeout(10)
                ->acceptJson()
                ->withHeaders(['X-API-Key' => $apiKey])
                ->get($baseUrl.'/api/v1/users', ['limit' => 1]);

            if (! $res->successful()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Gagal terhubung ke ERP (HTTP '.$res->status().').',
                ], 502);
            }

            return response()->json([
                'ok' => true,
                'message' => 'Koneksi ERP Damai Jaya berhasil (HTTP '.$res->status().').',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Error koneksi: '.$e->getMessage(),
            ], 502);
        }
    }

    public function redirect(Request $request): RedirectResponse
    {
        $baseUrl = rtrim((string) Setting::getValue('sso_base_url', 'https://app.damaijaya.my.id'), '/');
        $clientId = trim((string) Setting::getValue('sso_client_id', ''));
        if ($clientId === '') {
            return redirect()->route('login')->withErrors(['email' => 'SSO Damai Jaya belum dikonfigurasi.']);
        }

        $state = Str::random(32);
        $request->session()->put('sso_state', $state);

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => route('sso.callback'),
            'response_type' => 'code',
            'scope' => 'openid profile email',
            'state' => $state,
        ]);

        return redirect()->away($baseUrl.'/oauth/authorize?'.$query);
    }

    public function callback(Request $request): RedirectResponse
    {
        $code = trim((string) $request->query('code', ''));
        if ($code === '') {
            return redirect()->route('login')->withErrors(['email' => 'Kode otorisasi SSO tidak ditemukan.']);
        }

        $baseUrl = rtrim((string) Setting::getValue('sso_base_url', 'https://app.damaijaya.my.id'), '/');
        $clientId = trim((string) Setting::getValue('sso_client_id', ''));
        $clientSecret = trim((string) Setting::getValue('sso_client_secret', ''));

        $tokenRes = Http::asForm()->timeout(15)->post($baseUrl.'/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => route('sso.callback'),
            'code' => $code,
        ]);

        if (! $tokenRes->successful()) {
            return redirect()->route('login')->withErrors(['email' => 'Gagal verifikasi token SSO Damai Jaya.']);
        }

        $accessToken = (string) ($tokenRes->json('access_token') ?? '');
        $userRes = Http::withToken($accessToken)->acceptJson()->timeout(15)->get($baseUrl.'/oauth/userinfo');
        if (! $userRes->successful()) {
            return redirect()->route('login')->withErrors(['email' => 'Gagal mengambil profil user dari SSO Damai Jaya.']);
        }

        $email = strtolower(trim((string) ($userRes->json('email') ?? '')));
        $name = trim((string) ($userRes->json('name') ?? 'User SSO'));
        if ($email === '') {
            return redirect()->route('login')->withErrors(['email' => 'Email tidak tersedia pada akun SSO.']);
        }

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => bcrypt(Str::random(32)),
                'role' => 'user',
                'is_active' => true,
            ]
        );

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->route('home');
    }
}
