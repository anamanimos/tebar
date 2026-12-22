<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SsoController extends Controller
{
    /**
     * Resolve global SSO configuration (`user_id = null` in settings, falling back to config/services.php).
     *
     * @return array{enabled: bool, url: string, uuid: string, client_secret: string, mode: string, api_key: string}
     */
    public static function resolveConfig(): array
    {
        $enabledRaw = Setting::getValue('sso.enabled', null, 0);
        $enabled = $enabledRaw !== null
            ? in_array(strtolower(trim($enabledRaw)), ['1', 'true', 'yes', 'on'], true)
            : (bool) config('services.erp_sso.enabled', true);

        $url = Setting::getValue('sso.url', null, 0)
            ?: (string) config('services.erp_sso.url', 'https://app.damaijaya.my.id');
        $uuid = Setting::getValue('sso.app_uuid', null, 0)
            ?: (string) config('services.erp_sso.uuid', '');
        $secret = Setting::getValue('sso.client_secret', null, 0)
            ?: (string) config('services.erp_sso.client_secret', '');
        $apiKey = Setting::getValue('sso.api_key', null, 0)
            ?: (string) config('services.erp_sso.api_key', '');
        $mode = strtolower(trim((string) (Setting::getValue('sso.mode', null, 0)
            ?: config('services.erp_sso.mode', 'token'))));

        return [
            'enabled' => $enabled,
            'url' => rtrim(trim($url), '/') ?: 'https://app.damaijaya.my.id',
            'uuid' => trim($uuid),
            'client_secret' => trim($secret),
            'mode' => in_array($mode, ['token', 'oidc'], true) ? $mode : 'token',
            'api_key' => trim($apiKey),
        ];
    }

    /**
     * Redirect user to app.damaijaya.my.id SSO endpoint (Custom Token or OAuth2/OIDC).
     */
    public function redirect(Request $request): RedirectResponse
    {
        $cfg = self::resolveConfig();

        if (! $cfg['enabled']) {
            return redirect()->route('login')
                ->with('error', 'Login SSO Damai Jaya sedang dinonaktifkan oleh Administrator.');
        }

        if ($cfg['uuid'] === '') {
            return redirect()->route('login')
                ->with('error', 'Client ID (App UUID) SSO app.damaijaya.my.id belum dikonfigurasi. Hubungi Admin TEBAR.');
        }

        if ($cfg['mode'] === 'oidc') {
            $state = Str::random(40);
            if ($request->hasSession()) {
                $request->session()->put('sso_oidc_state', $state);
            }

            $authorizeUrl = $cfg['url'].'/oauth/authorize?'.http_build_query([
                'client_id' => $cfg['uuid'],
                'redirect_uri' => route('sso.oidc.callback'),
                'response_type' => 'code',
                'scope' => 'openid profile email',
                'state' => $state,
            ]);

            return redirect()->away($authorizeUrl);
        }

        $ssoRequestUrl = $cfg['url'].'/auth/sso_request?'.http_build_query([
            'app' => $cfg['uuid'],
        ]);

        return redirect()->away($ssoRequestUrl);
    }

    /**
     * Handle callback from app.damaijaya.my.id (supports both Custom Token `?token=&email=` and OIDC `?code=`).
     */
    public function callback(Request $request): RedirectResponse
    {
        $cfg = self::resolveConfig();

        if (! $cfg['enabled']) {
            return redirect()->route('login')
                ->with('error', 'Login SSO Damai Jaya sedang dinonaktifkan.');
        }

        if ($request->filled('error')) {
            $err = (string) ($request->query('error_description') ?: $request->query('error'));

            return redirect()->route('login')
                ->with('error', 'Autentikasi SSO dibatalkan atau ditolak: '.$err);
        }

        try {
            if ($request->filled('code')) {
                $erpUser = $this->verifyOidcCode($request, $cfg);
            } elseif ($request->filled('token') && $request->filled('email')) {
                $erpUser = $this->verifyCustomToken(
                    (string) $request->query('token'),
                    (string) $request->query('email'),
                    $cfg['url']
                );
            } else {
                return redirect()->route('login')
                    ->with('error', 'Parameter callback SSO tidak lengkap atau tidak valid.');
            }
        } catch (RuntimeException $e) {
            return redirect()->route('login')->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Log::error('TEBAR SSO callback exception', ['message' => $e->getMessage()]);

            return redirect()->route('login')
                ->with('error', 'Terjadi kesalahan komunikasi dengan server SSO app.damaijaya.my.id.');
        }

        $email = strtolower(trim((string) ($erpUser['email'] ?? '')));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->route('login')
                ->with('error', 'Akun SSO tidak memiliki alamat email yang valid.');
        }

        $name = trim((string) ($erpUser['name'] ?? ''));
        $ssoIdRaw = $erpUser['sub'] ?? $erpUser['id'] ?? $erpUser['user_id'] ?? null;
        $ssoId = $ssoIdRaw !== null && trim((string) $ssoIdRaw) !== '' ? trim((string) $ssoIdRaw) : null;

        $user = null;
        if ($ssoId !== null) {
            $user = User::query()
                ->where('sso_provider', 'damaijaya')
                ->where('sso_id', $ssoId)
                ->first();
        }
        if (! $user) {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        }

        if ($user) {
            if (! $user->is_active) {
                return redirect()->route('login')
                    ->with('error', 'Akun Anda sedang dinonaktifkan di TEBAR. Hubungi Administrator.');
            }

            $updates = ['sso_provider' => 'damaijaya'];
            if ($ssoId !== null && $user->sso_id !== $ssoId) {
                $updates['sso_id'] = $ssoId;
            }
            if ($name !== '' && $user->name !== $name) {
                $updates['name'] = $name;
            }
            if ($user->email_verified_at === null) {
                $updates['email_verified_at'] = now();
            }
            $user->update($updates);
        } else {
            $user = User::query()->create([
                'name' => $name !== '' ? $name : Str::before($email, '@'),
                'email' => $email,
                'password' => Hash::make(Str::random(40)),
                'role' => $this->mapErpRole($erpUser),
                'sso_provider' => 'damaijaya',
                'sso_id' => $ssoId,
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
        }

        Auth::login($user, true);
        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->forget(['tebar_api_key', 'tebar_profile_id', 'tebar_bulk_ai', 'sso_oidc_state']);
        }

        return redirect()->intended(route('home'))
            ->with('toast', "Berhasil masuk via SSO Damai Jaya sebagai {$user->name}.");
    }

    /**
     * Mechanism 1: Verify one-time token via POST /api/auth/verify-sso.
     *
     * @return array<string, mixed>
     */
    private function verifyCustomToken(string $token, string $email, string $erpUrl): array
    {
        $response = Http::timeout(12)
            ->acceptJson()
            ->post($erpUrl.'/api/auth/verify-sso', [
                'token' => $token,
                'email' => $email,
            ]);

        if (! $response->successful()) {
            $message = (string) ($response->json('message') ?: 'Verifikasi token SSO gagal atau token kedaluwarsa.');
            throw new RuntimeException($message);
        }

        $payload = $response->json();
        $isValid = (($payload['success'] ?? false) === true || (int) ($payload['status'] ?? 0) === 200)
            && is_array($payload['user'] ?? null);

        if (! $isValid) {
            throw new RuntimeException((string) ($payload['message'] ?? 'Respon verifikasi SSO dari app.damaijaya.my.id tidak valid.'));
        }

        return $payload['user'];
    }

    /**
     * Mechanism 2: Exchange OAuth2 authorization code via /oauth/token + /oauth/userinfo.
     *
     * @param  array{enabled: bool, url: string, uuid: string, client_secret: string, mode: string}  $cfg
     * @return array<string, mixed>
     */
    private function verifyOidcCode(Request $request, array $cfg): array
    {
        $expectedState = $request->hasSession() ? $request->session()->pull('sso_oidc_state') : null;
        if ($expectedState !== null && ! hash_equals((string) $expectedState, (string) $request->query('state'))) {
            throw new RuntimeException('Sesi OIDC SSO tidak valid (state mismatch). Silakan ulangi login SSO.');
        }

        if ($cfg['uuid'] === '' || $cfg['client_secret'] === '') {
            throw new RuntimeException('Client ID atau Client Secret OIDC SSO belum lengkap di Pengaturan Admin.');
        }

        $tokenRes = Http::timeout(15)
            ->asForm()
            ->acceptJson()
            ->post($cfg['url'].'/oauth/token', [
                'grant_type' => 'authorization_code',
                'client_id' => $cfg['uuid'],
                'client_secret' => $cfg['client_secret'],
                'code' => (string) $request->query('code'),
                'redirect_uri' => route('sso.oidc.callback'),
            ]);

        if (! $tokenRes->successful() || blank($tokenRes->json('access_token'))) {
            $err = (string) ($tokenRes->json('error') ?? $tokenRes->json('message') ?? 'Gagal menukar kode OIDC dengan access token.');
            throw new RuntimeException('OIDC Token Error: '.$err);
        }

        $userData = [];
        $idToken = $tokenRes->json('id_token');
        if (is_string($idToken) && $idToken !== '') {
            $claims = $this->decodeJwtPayload($idToken);
            if (is_array($claims)) {
                $userData = $claims;
            }
        }

        $accessToken = (string) $tokenRes->json('access_token');
        $userInfoRes = Http::timeout(12)
            ->acceptJson()
            ->withToken($accessToken)
            ->get($cfg['url'].'/oauth/userinfo');

        if ($userInfoRes->successful() && is_array($userInfoRes->json())) {
            $userData = array_merge($userData, $userInfoRes->json());
        }

        if (blank($userData['email'] ?? null)) {
            throw new RuntimeException('Data akun dari server OIDC tidak menyertakan alamat email.');
        }

        return $userData;
    }

    /**
     * Map ERP role/role_id onto TEBAR user roles (`admin` or `user`).
     *
     * @param  array<string, mixed>  $erpUser
     */
    private function mapErpRole(array $erpUser): string
    {
        $roleName = strtolower(trim((string) ($erpUser['role'] ?? '')));
        $roleId = (int) ($erpUser['role_id'] ?? 0);

        if (
            in_array($roleId, [1, 2], true)
            || str_contains($roleName, 'admin')
            || str_contains($roleName, 'owner')
        ) {
            return User::ROLE_ADMIN;
        }

        return User::ROLE_USER;
    }

    /**
     * Decode JWT payload segment without external packages (already validated via HTTPS token exchange).
     *
     * @return array<string, mixed>|null
     */
    private function decodeJwtPayload(string $jwt): ?array
    {
        $parts = explode('.', $jwt);
        if (count($parts) < 2) {
            return null;
        }

        $payload = strtr($parts[1], '-_', '+/');
        $rem = strlen($payload) % 4;
        if ($rem > 0) {
            $payload .= str_repeat('=', 4 - $rem);
        }

        $decoded = base64_decode($payload, true);
        if (! is_string($decoded)) {
            return null;
        }

        $json = json_decode($decoded, true);

        return is_array($json) ? $json : null;
    }
}
