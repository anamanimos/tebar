<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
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
                'client_id' => $this->resolveAppUuid(),
                'client_secret' => Setting::getValue('sso_client_secret', Setting::getValue('sso.client_secret', config('services.sso.client_secret', ''))),
                'base_url' => $this->resolveBaseUrl(),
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

        $baseUrl = rtrim($validated['base_url'], '/');
        $appUuid = trim($validated['client_id']);

        $pairs = [
            'sso_base_url' => $baseUrl,
            'sso.url' => $baseUrl,
            'sso_client_id' => $appUuid,
            'sso.app_uuid' => $appUuid,
            'sso.mode' => 'token',
            'sso.enabled' => '1',
        ];
        if (isset($validated['client_secret']) && trim($validated['client_secret']) !== '') {
            $secret = trim($validated['client_secret']);
            $pairs['sso_client_secret'] = $secret;
            $pairs['sso.client_secret'] = $secret;
        }
        if (isset($validated['api_key']) && trim($validated['api_key']) !== '') {
            $pairs['sso.api_key'] = trim($validated['api_key']);
        }
        Setting::setMany($pairs, 0);

        return back()->with('status', 'Konfigurasi ERP Damai Jaya berhasil disimpan.');
    }

    public function testConnection(Request $request): JsonResponse
    {
        $baseUrl = rtrim((string) ($request->input('base_url') ?: $this->resolveBaseUrl()), '/');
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

    /**
     * Step 2 (Integrasi SSO Step-by-Step): Redirect user to {base_url}/auth/sso_request?app={uuid}.
     */
    public function redirect(Request $request): RedirectResponse
    {
        $baseUrl = $this->resolveBaseUrl();
        $appUuid = $this->resolveAppUuid();
        if ($appUuid === '') {
            return $this->failToLogin('SSO Damai Jaya belum dikonfigurasi.');
        }

        return redirect()->away($baseUrl.'/auth/sso_request?app='.urlencode($appUuid));
    }

    /**
     * Step 3 & 4 (Integrasi SSO Step-by-Step): Handle ?token=...&email=... callback and verify via POST /api/auth/verify-sso.
     */
    public function callback(Request $request): RedirectResponse
    {
        $baseUrl = $this->resolveBaseUrl();
        $token = trim((string) $request->query('token', ''));
        $email = strtolower(trim((string) $request->query('email', '')));

        if ($token !== '' || $email !== '') {
            if ($token === '' || $email === '') {
                return $this->failToLogin('Parameter token atau email SSO tidak lengkap.');
            }

            return $this->handleStepByStepCallback($request, $baseUrl, $token, $email);
        }

        // Optional fallback if an OIDC authorization code arrives directly on callback
        $code = trim((string) $request->query('code', ''));
        if ($code !== '') {
            return $this->handleOidcCallback($request, $baseUrl, $code);
        }

        return $this->failToLogin('Token otorisasi SSO tidak ditemukan.');
    }

    private function handleStepByStepCallback(Request $request, string $baseUrl, string $token, string $email): RedirectResponse
    {
        try {
            $verifyRes = Http::timeout(15)
                ->acceptJson()
                ->post($baseUrl.'/api/auth/verify-sso', [
                    'token' => $token,
                    'email' => $email,
                ]);
        } catch (\Throwable $e) {
            return $this->failToLogin('Gagal menghubungi server verifikasi SSO: '.$e->getMessage());
        }

        $body = $verifyRes->json();
        if (! $verifyRes->successful() || (is_array($body) && ($body['success'] ?? true) === false)) {
            $errMsg = is_array($body) && ! empty($body['message'])
                ? (string) $body['message']
                : 'Gagal verifikasi token SSO Damai Jaya.';

            return $this->failToLogin($errMsg);
        }

        $userData = $verifyRes->json('data.user') ?? $verifyRes->json('user') ?? null;
        if (! is_array($userData)) {
            return $this->failToLogin('Data user tidak ditemukan pada respon verifikasi SSO.');
        }

        if (isset($userData['is_active']) && (int) $userData['is_active'] === 0) {
            return $this->failToLogin('Akun ERP Anda sedang dinonaktifkan.');
        }

        $verifiedEmail = strtolower(trim((string) ($userData['email'] ?? $email)));
        $name = trim((string) ($userData['name'] ?? 'User SSO'));
        $ssoId = isset($userData['id']) ? (string) $userData['id'] : null;
        $roleId = (int) ($userData['role_id'] ?? 0);
        $roleName = strtolower(trim((string) ($userData['role'] ?? '')));
        $mappedRole = ($roleId === 1 || str_contains($roleName, 'admin'))
            ? User::ROLE_ADMIN
            : User::ROLE_USER;

        return $this->completeSsoLogin($request, $verifiedEmail, $name, $ssoId, $mappedRole);
    }

    private function handleOidcCallback(Request $request, string $baseUrl, string $code): RedirectResponse
    {
        $clientId = $this->resolveAppUuid();
        $clientSecret = trim((string) (Setting::getValue('sso_client_secret') ?: Setting::getValue('sso.client_secret') ?: ''));

        $tokenRes = Http::asForm()->timeout(15)->post($baseUrl.'/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => route('sso.callback'),
            'code' => $code,
        ]);

        if (! $tokenRes->successful()) {
            return $this->failToLogin('Gagal verifikasi token SSO Damai Jaya.');
        }

        $accessToken = (string) ($tokenRes->json('access_token') ?? '');
        $userRes = Http::withToken($accessToken)->acceptJson()->timeout(15)->get($baseUrl.'/oauth/userinfo');
        if (! $userRes->successful()) {
            return $this->failToLogin('Gagal mengambil profil user dari SSO Damai Jaya.');
        }

        $email = strtolower(trim((string) ($userRes->json('email') ?? '')));
        $name = trim((string) ($userRes->json('name') ?? 'User SSO'));
        $ssoId = $userRes->json('sub') !== null ? (string) $userRes->json('sub') : null;
        $roleName = strtolower(trim((string) ($userRes->json('role') ?? '')));
        $mappedRole = str_contains($roleName, 'admin') ? User::ROLE_ADMIN : User::ROLE_USER;

        return $this->completeSsoLogin($request, $email, $name, $ssoId, $mappedRole);
    }

    private function completeSsoLogin(Request $request, string $email, string $name, ?string $ssoId, string $mappedRole): RedirectResponse
    {
        if ($email === '') {
            return $this->failToLogin('Email tidak tersedia pada akun SSO.');
        }

        $user = User::query()->where('email', $email)->first();

        if ($user) {
            if ($user->is_active === false) {
                return $this->failToLogin('Akun Anda sedang dinonaktifkan oleh Admin.');
            }

            $updates = ['sso_provider' => 'damaijaya'];
            if ($name !== '') {
                $updates['name'] = $name;
            }
            if ($ssoId !== null && $ssoId !== '') {
                $updates['sso_id'] = $ssoId;
            }
            $user->update($updates);
        } else {
            $user = User::query()->create([
                'name' => $name !== '' ? $name : 'User SSO',
                'email' => $email,
                'password' => bcrypt(Str::random(32)),
                'role' => $mappedRole,
                'is_active' => true,
                'sso_provider' => 'damaijaya',
                'sso_id' => $ssoId,
            ]);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('home'))
            ->with('toast', "Login ERP berhasil. Selamat datang, {$user->name}!");
    }

    private function failToLogin(string $message): RedirectResponse
    {
        return redirect()->route('login')
            ->with('error', $message)
            ->withErrors(['email' => $message]);
    }

    private function resolveBaseUrl(): string
    {
        $raw = Setting::getValue('sso_base_url')
            ?: Setting::getValue('sso.url')
            ?: config('services.sso.url', 'https://app.damaijaya.my.id');

        return rtrim((string) $raw, '/');
    }

    private function resolveAppUuid(): string
    {
        $raw = Setting::getValue('sso_client_id')
            ?: Setting::getValue('sso.app_uuid')
            ?: config('services.sso.client_id', '');

        return trim((string) $raw);
    }
}
