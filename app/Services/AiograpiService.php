<?php

namespace App\Services;

use App\Models\IgAutomationLog;
use App\Models\IgAutomationRule;
use App\Models\IgDmCampaign;
use App\Models\InstagramConnection;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class AiograpiService
{
    public function __construct(
        private readonly TebarApiClient $client,
    ) {}

    /**
     * Resolve global Aiograpi REST wrapper configuration (stored under user_id=0, fallback to config/.env).
     *
     * @return array{base_url: string, api_key: string, is_configured: bool, timeout: int, call_timeout: int}
     */
    public function resolveConfig(): array
    {
        $baseUrl = '';
        $apiKey = '';

        if (Schema::hasTable('settings')) {
            $baseUrl = trim((string) Setting::getValue('instagram.aiograpi.base_url', '', 0));
            $apiKey = trim((string) Setting::getValue('instagram.aiograpi.api_key', '', 0));
        }

        if ($baseUrl === '') {
            $baseUrl = trim((string) config('services.aiograpi.base_url', 'https://aiograpi.nams.my.id'));
        }
        if ($apiKey === '') {
            $apiKey = trim((string) config('services.aiograpi.api_key', ''));
        }

        $cleanUrl = rtrim($baseUrl ?: 'https://aiograpi.nams.my.id', '/');

        return [
            'base_url' => $cleanUrl,
            'api_key' => $apiKey,
            'is_configured' => $cleanUrl !== '' && $apiKey !== '',
            'timeout' => max(60, (int) config('services.aiograpi.timeout', 90)),
            'call_timeout' => max(90, (int) config('services.aiograpi.call_timeout', 120)),
        ];
    }

    /**
     * Test connectivity and API key auth against GET /api/session/list.
     *
     * @return array{
     *   ok: bool,
     *   status_code: int,
     *   message: string,
     *   sessions_count: int,
     *   sessions: array<int, string>,
     *   loaded: array<int, string>
     * }
     */
    public function checkServerStatus(?string $overrideBaseUrl = null, ?string $overrideApiKey = null): array
    {
        $cfg = $this->resolveConfig();
        $baseUrl = rtrim(trim((string) ($overrideBaseUrl ?: $cfg['base_url'])), '/');
        $apiKey = trim((string) ($overrideApiKey !== null && $overrideApiKey !== '' ? $overrideApiKey : $cfg['api_key']));

        if ($apiKey === '') {
            return [
                'ok' => false,
                'status_code' => 401,
                'message' => 'API Key Aiograpi belum dikonfigurasi.',
                'sessions_count' => 0,
                'sessions' => [],
                'loaded' => [],
            ];
        }

        try {
            $res = $this->httpClient($apiKey, 12)->get($baseUrl.'/api/session/list');
            $body = $res->json();

            if ($res->status() === 401 || $res->status() === 403) {
                return [
                    'ok' => false,
                    'status_code' => $res->status(),
                    'message' => 'API Key ditolak oleh server Aiograpi (HTTP '.$res->status().').',
                    'sessions_count' => 0,
                    'sessions' => [],
                    'loaded' => [],
                ];
            }

            if (! $res->successful()) {
                return [
                    'ok' => false,
                    'status_code' => $res->status(),
                    'message' => $this->extractError($body, 'Server Aiograpi merespons HTTP '.$res->status().'.'),
                    'sessions_count' => 0,
                    'sessions' => [],
                    'loaded' => [],
                ];
            }

            $sessions = is_array($body['sessions'] ?? null) ? array_values(array_map('strval', $body['sessions'])) : [];
            $loaded = is_array($body['loaded'] ?? null) ? array_values(array_map('strval', $body['loaded'])) : [];

            return [
                'ok' => true,
                'status_code' => $res->status(),
                'message' => 'Terhubung ke server Aiograpi ('.$baseUrl.') · '.count($sessions).' session tersimpan.',
                'sessions_count' => count($sessions),
                'sessions' => $sessions,
                'loaded' => $loaded,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status_code' => 0,
                'message' => 'Gagal menghubungi server Aiograpi: '.$e->getMessage(),
                'sessions_count' => 0,
                'sessions' => [],
                'loaded' => [],
            ];
        }
    }

    /**
     * Lightweight cached health check (`GET /health`) for the topbar status pill.
     *
     * @return array{status: string, label: string}
     */
    public function topbarHealthStatus(): array
    {
        $cfg = $this->resolveConfig();
        if (! $cfg['is_configured']) {
            return [
                'status' => 'unconfigured',
                'label' => 'IG API Belum Diatur',
            ];
        }

        if (app()->runningUnitTests()) {
            return [
                'status' => 'online',
                'label' => 'IG API Online · '.now()->timezone('Asia/Jakarta')->format('H:i:s').' WIB',
            ];
        }

        $cacheKey = 'aiograpi_topbar_health_v1:'.sha1($cfg['base_url']);

        return Cache::remember($cacheKey, 45, function () use ($cfg): array {
            $timeStr = now()->timezone('Asia/Jakarta')->format('H:i:s').' WIB';
            try {
                $res = Http::timeout(3)->acceptJson()->get($cfg['base_url'].'/health');
                $body = $res->json();
                if ($res->successful() && is_array($body) && ($body['status'] ?? '') === 'ok') {
                    return [
                        'status' => 'online',
                        'label' => 'IG API Online · '.$timeStr,
                    ];
                }
            } catch (Throwable) {
                // Fall through to offline state
            }

            return [
                'status' => 'offline',
                'label' => 'IG API Offline · '.$timeStr,
            ];
        });
    }

    /**
     * List all sessions stored on the Aiograpi server annotated with local workspace linkage.
     *
     * @return array{ok: bool, sessions: array<int, array<string, mixed>>, message?: string}
     */
    public function listServerSessions(?string $activeWorkspaceId = null): array
    {
        $cfg = $this->resolveConfig();
        if (! $cfg['is_configured']) {
            return [
                'ok' => false,
                'sessions' => [],
                'message' => 'Server Aiograpi belum dikonfigurasi oleh Administrator.',
            ];
        }

        $status = $this->checkServerStatus();
        if (! $status['ok']) {
            return [
                'ok' => false,
                'sessions' => [],
                'message' => $status['message'],
            ];
        }

        $localBySession = InstagramConnection::tableReady()
            ? InstagramConnection::query()->get()->keyBy('session_name')
            : collect();

        $wsNames = Schema::hasTable('workspaces')
            ? Workspace::query()->pluck('name', 'id')->all()
            : [];

        $activeWs = trim((string) $activeWorkspaceId);
        $loadedSet = array_flip($status['loaded']);
        $items = [];
        foreach ($status['sessions'] as $name) {
            /** @var InstagramConnection|null $local */
            $local = $localBySession->get($name);
            $linkedWsId = $local && trim((string) $local->workspace_id) !== '' ? (string) $local->workspace_id : null;
            $linkedWsName = $linkedWsId !== null ? (string) ($wsNames[$linkedWsId] ?? $linkedWsId) : null;
            $isLinked = $local !== null;
            $inActiveWs = $isLinked && $activeWs !== '' && $linkedWsId === $activeWs;

            $items[] = [
                'session_name' => $name,
                'is_loaded' => isset($loadedSet[$name]),
                'is_linked' => $isLinked,
                'linked_in_active_workspace' => $inActiveWs,
                'linked_connection_id' => $local?->id,
                'linked_username' => $local?->username,
                'linked_display_name' => $local?->display_name,
                'linked_workspace_id' => $linkedWsId,
                'linked_workspace_name' => $linkedWsName,
                'linked_tebar_account_id' => $local?->tebar_account_id,
            ];
        }

        return [
            'ok' => true,
            'sessions' => $items,
        ];
    }

    /**
     * Authenticate via Instagram sessionid cookie (recommended) and return exported session + account profile.
     *
     * @return array{
     *   session_name: string,
     *   ig_user_id: string|null,
     *   username: string|null,
     *   display_name: string,
     *   avatar_url: string|null,
     *   session_settings: array<string, mixed>|null
     * }
     */
    public function loginBySessionId(string $sessionId, string $sessionName, ?string $proxy = null): array
    {
        $cfg = $this->requireConfigured();
        $cleanSessionName = $this->sanitizeSessionName($sessionName);

        $payload = [
            'sessionid' => trim($sessionId),
            'session_name' => $cleanSessionName,
        ];
        if ($proxy !== null && trim($proxy) !== '') {
            $payload['proxy'] = trim($proxy);
        }

        $res = $this->httpClient($cfg['api_key'], $cfg['timeout'])
            ->post($cfg['base_url'].'/api/auth/login_by_sessionid', $payload);

        $body = $res->json();
        if (! $res->successful() || empty($body['ok'])) {
            throw new RuntimeException($this->extractError($body, 'Login menggunakan sessionid gagal (HTTP '.$res->status().').'));
        }

        $igUserId = isset($body['user_id']) ? (string) $body['user_id'] : null;

        return $this->hydrateAfterAuth($cleanSessionName, $igUserId);
    }

    /**
     * Issue a short-lived single-use browser-login ticket via POST /api/auth/browser-login/ticket
     * so the frontend WebSocket never handles the master Aiograpi API key.
     *
     * @return array{ok: bool, ticket: string, session_name: string, expires_in: int, ws_url: string, width: int, height: int}
     */
    public function createBrowserLoginTicket(
        string $sessionName,
        ?string $proxy = null,
        int $ttlSeconds = 120,
        int $width = 1024,
        int $height = 768
    ): array {
        $cfg = $this->requireConfigured();
        $cleanSessionName = $this->sanitizeSessionName($sessionName);
        $ttl = max(30, min(300, $ttlSeconds));
        $w = max(360, min(1280, $width));
        $h = max(480, min(1080, $height));

        $payload = [
            'session_name' => $cleanSessionName,
            'proxy' => ($proxy !== null && trim($proxy) !== '') ? trim($proxy) : null,
            'ttl_seconds' => $ttl,
        ];

        $res = $this->httpClient($cfg['api_key'], $cfg['timeout'])
            ->post($cfg['base_url'].'/api/auth/browser-login/ticket', $payload);

        $body = $res->json();
        $ticket = is_array($body) ? trim((string) ($body['ticket'] ?? '')) : '';
        if (! $res->successful() || empty($body['ok']) || $ticket === '') {
            throw new RuntimeException($this->extractError($body, 'Gagal membuat tiket browser login (HTTP '.$res->status().').'));
        }

        $wsBase = preg_replace('/^http(s?):/i', 'ws$1:', $cfg['base_url']) ?: $cfg['base_url'];
        $wsUrl = rtrim($wsBase, '/').'/api/auth/browser-login/ws?ticket='.urlencode($ticket).'&width='.$w.'&height='.$h;

        return [
            'ok' => true,
            'ticket' => $ticket,
            'session_name' => (string) ($body['session_name'] ?? $cleanSessionName),
            'expires_in' => (int) ($body['expires_in'] ?? $ttl),
            'ws_url' => $wsUrl,
            'width' => $w,
            'height' => $h,
        ];
    }

    /**
     * Authenticate via Instagram username/password (alternative method).
     *
     * @return array{
     *   session_name: string,
     *   ig_user_id: string|null,
     *   username: string|null,
     *   display_name: string,
     *   avatar_url: string|null,
     *   session_settings: array<string, mixed>|null
     * }
     */
    public function loginByCredentials(
        string $username,
        string $password,
        string $verificationCode = '',
        string $sessionName = 'default',
        bool $relogin = false,
        ?string $proxy = null
    ): array {
        $cfg = $this->requireConfigured();
        $cleanSessionName = $this->sanitizeSessionName($sessionName);

        $payload = [
            'username' => ltrim(trim($username), '@'),
            'password' => $password,
            'verification_code' => trim($verificationCode),
            'relogin' => $relogin,
            'session_name' => $cleanSessionName,
        ];
        if ($proxy !== null && trim($proxy) !== '') {
            $payload['proxy'] = trim($proxy);
        }

        $res = $this->httpClient($cfg['api_key'], max(30, $cfg['timeout']))
            ->post($cfg['base_url'].'/api/auth/login', $payload);

        $body = $res->json();
        if (! $res->successful() || empty($body['ok'])) {
            $err = $this->extractError($body, 'Login username/password gagal (HTTP '.$res->status().').');
            if (str_contains($err, 'ClientNeedsUpgradeError')) {
                $err = 'Instagram menolak login username/password (ClientNeedsUpgradeError). Gunakan metode Session ID agar lebih stabil. (Detail: '.$err.')';
            }
            throw new RuntimeException($err);
        }

        $igUserId = isset($body['user_id']) ? (string) $body['user_id'] : null;

        return $this->hydrateAfterAuth($cleanSessionName, $igUserId, ltrim(trim($username), '@'));
    }

    /**
     * Import raw settings JSON (or exported `{session_name, settings}` JSON) via POST /api/session/import.
     *
     * @param  array<string, mixed>  $rawPayload
     * @return array{
     *   session_name: string,
     *   ig_user_id: string|null,
     *   username: string|null,
     *   display_name: string,
     *   avatar_url: string|null,
     *   session_settings: array<string, mixed>|null
     * }
     */
    public function importSessionJson(string $sessionName, array $rawPayload, bool $overrideAppVersion = false): array
    {
        $cfg = $this->requireConfigured();
        $cleanSessionName = $this->sanitizeSessionName($sessionName);
        $settings = is_array($rawPayload['settings'] ?? null) ? $rawPayload['settings'] : $rawPayload;

        $res = $this->httpClient($cfg['api_key'], $cfg['timeout'])
            ->post($cfg['base_url'].'/api/session/import', [
                'session_name' => $cleanSessionName,
                'settings' => $settings,
                'override_app_version' => $overrideAppVersion,
            ]);

        $body = $res->json();
        if (! $res->successful() || empty($body['ok'])) {
            throw new RuntimeException($this->extractError($body, 'Import JSON session gagal (HTTP '.$res->status().').'));
        }

        $igUserId = isset($body['user_id']) ? (string) $body['user_id'] : null;

        return $this->hydrateAfterAuth($cleanSessionName, $igUserId);
    }

    /**
     * Import a `.json` session file via multipart POST /api/session/import-file.
     *
     * @return array{
     *   session_name: string,
     *   ig_user_id: string|null,
     *   username: string|null,
     *   display_name: string,
     *   avatar_url: string|null,
     *   session_settings: array<string, mixed>|null
     * }
     */
    public function importSessionFile(
        string $sessionName,
        string $fileContents,
        string $filename = 'session.json',
        bool $overrideAppVersion = false
    ): array {
        $cfg = $this->requireConfigured();
        $cleanSessionName = $this->sanitizeSessionName($sessionName);

        $res = $this->httpClient($cfg['api_key'], $cfg['timeout'])
            ->attach('file', $fileContents, $filename ?: 'session.json')
            ->post($cfg['base_url'].'/api/session/import-file', [
                'session_name' => $cleanSessionName,
                'override_app_version' => $overrideAppVersion ? 'true' : 'false',
            ]);

        $body = $res->json();
        if (! $res->successful() || empty($body['ok'])) {
            throw new RuntimeException($this->extractError($body, 'Import file session gagal (HTTP '.$res->status().').'));
        }

        $igUserId = isset($body['user_id']) ? (string) $body['user_id'] : null;

        return $this->hydrateAfterAuth($cleanSessionName, $igUserId);
    }

    /**
     * Hydrate profile info and exported session from an already-saved session on the Aiograpi server.
     *
     * @return array{
     *   session_name: string,
     *   ig_user_id: string|null,
     *   username: string|null,
     *   display_name: string,
     *   avatar_url: string|null,
     *   session_settings: array<string, mixed>|null
     * }
     */
    public function attachServerSession(string $sessionName, ?string $proxy = null): array
    {
        $this->requireConfigured();
        $cleanSessionName = $this->sanitizeSessionName($sessionName);

        return $this->hydrateAfterAuth($cleanSessionName, null, null, $proxy);
    }

    /**
     * Fetch exported session settings via GET /api/session/export?session_name=...
     *
     * @return array<string, mixed>|null
     */
    public function exportSession(string $sessionName): ?array
    {
        $cfg = $this->resolveConfig();
        if (! $cfg['is_configured']) {
            return null;
        }

        try {
            $res = $this->httpClient($cfg['api_key'], $cfg['timeout'])
                ->get($cfg['base_url'].'/api/session/export', [
                    'session_name' => $sessionName,
                ]);
            if (! $res->successful()) {
                return null;
            }

            $body = $res->json();
            $settings = $body['settings'] ?? null;

            return is_array($settings) ? $settings : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Fetch authenticated Instagram account metadata via POST /api/call/account_info.
     *
     * @return array{user_id: string|null, username: string|null, full_name: string|null, avatar_url: string|null}
     */
    public function fetchAccountInfo(string $sessionName, ?string $proxy = null, bool $forceRefresh = false): array
    {
        $cacheKey = 'aiograpi_account_info_v1:'.sha1($sessionName);
        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && (! empty($cached['user_id']) || ! empty($cached['username']))) {
                return $cached;
            }
        }

        $res = $this->callMethod('account_info', $sessionName, [], [], true, $proxy);
        if (! $res['ok']) {
            if (! $forceRefresh && InstagramConnection::tableReady()) {
                $existing = InstagramConnection::query()->where('session_name', $sessionName)->first();
                if ($existing && ($existing->ig_user_id || $existing->username)) {
                    return [
                        'user_id' => $existing->ig_user_id ?: null,
                        'username' => $existing->username ?: null,
                        'full_name' => $existing->display_name ?: null,
                        'avatar_url' => $existing->avatar_url ?: null,
                    ];
                }
            }
            throw new RuntimeException($res['message'] ?? 'Gagal mengambil info akun Instagram.');
        }

        $info = is_array($res['result'] ?? null) ? $res['result'] : [];
        $userId = isset($info['pk']) ? (string) $info['pk'] : (isset($info['id']) ? (string) $info['id'] : null);
        $username = isset($info['username']) ? ltrim(trim((string) $info['username']), '@') : null;
        $fullName = isset($info['full_name']) && trim((string) $info['full_name']) !== ''
            ? trim((string) $info['full_name'])
            : null;
        $avatar = isset($info['profile_pic_url_hd']) && trim((string) $info['profile_pic_url_hd']) !== ''
            ? trim((string) $info['profile_pic_url_hd'])
            : (isset($info['profile_pic_url']) && trim((string) $info['profile_pic_url']) !== ''
                ? trim((string) $info['profile_pic_url'])
                : null);

        $out = [
            'user_id' => $userId !== '' ? $userId : null,
            'username' => $username !== '' ? $username : null,
            'full_name' => $fullName,
            'avatar_url' => $avatar,
        ];

        if ($out['user_id'] !== null || $out['username'] !== null) {
            Cache::put($cacheKey, $out, now()->addMinutes(15));
        }

        return $out;
    }

    /**
     * Execute any public aiograpi.Client method via POST /api/call/{methodName}.
     * Enforces sequential per-session locking and extended timeout (90-120s) to align with Aiograpi's per-session _get_lock.
     *
     * @param  array<int, mixed>  $args
     * @param  array<string, mixed>  $kwargs
     * @return array{ok: bool, status_code: int, result: mixed, message: string|null}
     */
    public function callMethod(
        string $methodName,
        string $sessionName = 'default',
        array $args = [],
        array $kwargs = [],
        bool $autoSaveSession = true,
        ?string $proxy = null
    ): array {
        $cfg = $this->resolveConfig();
        if (! $cfg['is_configured']) {
            return [
                'ok' => false,
                'status_code' => 401,
                'result' => null,
                'message' => 'Server Aiograpi belum dikonfigurasi.',
            ];
        }

        $effectiveProxy = $proxy !== null
            ? (trim($proxy) !== '' ? trim($proxy) : null)
            : $this->resolveStoredProxyForSession($sessionName);

        $callTimeout = max(60, (int) ($cfg['call_timeout'] ?? $cfg['timeout'] ?? 120));
        $lock = Cache::lock('aiograpi_session_exec_v1:'.sha1($sessionName), $callTimeout + 15);

        try {
            $lock->block(max(30, $callTimeout - 10), function () use ($cfg, $methodName, $sessionName, $effectiveProxy, $args, $kwargs, $autoSaveSession, $callTimeout, &$response): void {
                $response = $this->httpClient($cfg['api_key'], $callTimeout)
                    ->post($cfg['base_url'].'/api/call/'.urlencode($methodName), [
                        'session_name' => $sessionName,
                        'proxy' => $effectiveProxy,
                        'args' => array_values($args),
                        'kwargs' => (object) $kwargs,
                        'auto_save_session' => $autoSaveSession,
                    ]);
            });

            $body = $response->json();
            if (! $response->successful() || empty($body['ok'])) {
                $errMsg = $this->extractError($body, 'Method '.$methodName.' gagal (HTTP '.$response->status().').');
                $issueInfo = is_array($body) ? $this->extractStructuredIssue($body, $response->status()) : null;
                if ($issueInfo !== null) {
                    $this->handleDetectedSessionIssue($sessionName, $issueInfo, 'api_call:'.$methodName);
                }

                return [
                    'ok' => false,
                    'status_code' => $response->status(),
                    'result' => null,
                    'message' => $errMsg,
                    'error_type' => $issueInfo['error_type'] ?? null,
                    'relogin_required' => $issueInfo['relogin_required'] ?? false,
                    'challenge_required' => $issueInfo['challenge_required'] ?? false,
                    'suspended' => $issueInfo['suspended'] ?? false,
                ];
            }

            return [
                'ok' => true,
                'status_code' => $response->status(),
                'result' => $body['result'] ?? null,
                'message' => null,
            ];
        } catch (LockTimeoutException $e) {
            return [
                'ok' => false,
                'status_code' => 429,
                'result' => null,
                'message' => "Sesi Aiograpi '{$sessionName}' sedang memproses antrean permintaan lain. Coba lagi dalam beberapa saat.",
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status_code' => 503,
                'result' => null,
                'message' => 'Gagal menghubungi server Aiograpi: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Upload and publish a single photo, reel (clip), feed video, or story directly via Aiograpi REST upload endpoints.
     *
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, status_code: int, endpoint: string|null, media_id: string|null, permalink: string|null, message: string, comment_error: string|null}
     */
    public function publishMediaPost(
        InstagramConnection $conn,
        string $absFilePath,
        string $originalFilename,
        string $mimeType = '',
        string $caption = '',
        array $options = []
    ): array {
        return $this->publishMediaAssets($conn, [[
            'path' => $absFilePath,
            'filename' => $originalFilename,
            'mime_type' => $mimeType,
        ]], $caption, $options);
    }

    /**
     * Upload and publish 1 media (photo/clip/video/story) or 2-10 media (carousel / album) via Aiograpi.
     *
     * @param  array<int, array{path: string, filename: string, mime_type?: string}>  $mediaItems
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, status_code: int, endpoint: string|null, media_id: string|null, permalink: string|null, message: string, comment_error: string|null}
     */
    public function publishMediaAssets(
        InstagramConnection $conn,
        array $mediaItems,
        string $caption = '',
        array $options = []
    ): array {
        $handle = '@'.($conn->username ?: $conn->session_name);

        if (Schema::hasColumn('instagram_connections', 'cooldown_until') && $conn->cooldown_until && $conn->cooldown_until->isFuture()) {
            $untilWib = $conn->cooldown_until->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';

            return [
                'ok' => false,
                'status_code' => 429,
                'endpoint' => null,
                'media_id' => null,
                'permalink' => null,
                'message' => "Akun {$handle} sedang dikarantina hingga {$untilWib} demi mencegah blokir permanen.",
                'comment_error' => null,
            ];
        }

        if ($conn->status !== 'active') {
            $classified = self::classifyRestriction($conn->suspended_reason ?: $conn->last_error);

            return [
                'ok' => false,
                'status_code' => 422,
                'endpoint' => null,
                'media_id' => null,
                'permalink' => null,
                'message' => $classified
                    ? "Akun {$handle} tidak aktif ({$classified['short']}). {$classified['guide']}"
                    : "Akun Aiograpi {$handle} tidak aktif. Silakan Sync Sesi di halaman Akun.",
                'comment_error' => null,
            ];
        }

        $cfg = $this->resolveConfig();
        if (! $cfg['is_configured']) {
            return [
                'ok' => false,
                'status_code' => 401,
                'endpoint' => null,
                'media_id' => null,
                'permalink' => null,
                'message' => 'Server Instagram (Aiograpi) belum dikonfigurasi oleh Administrator.',
                'comment_error' => null,
            ];
        }

        $items = array_values($mediaItems);
        $count = count($items);
        if ($count < 1) {
            return [
                'ok' => false,
                'status_code' => 422,
                'endpoint' => null,
                'media_id' => null,
                'permalink' => null,
                'message' => 'Instagram via Aiograpi membutuhkan minimal 1 file foto atau video.',
                'comment_error' => null,
            ];
        }

        $format = strtolower(trim((string) ($options['format'] ?? 'feed')));
        if ($format === 'story' && $count !== 1) {
            return [
                'ok' => false,
                'status_code' => 422,
                'endpoint' => '/api/upload/story',
                'media_id' => null,
                'permalink' => null,
                'message' => 'Instagram Story via Aiograpi wajib tepat 1 foto atau video.',
                'comment_error' => null,
            ];
        }

        if ($count > 10) {
            return [
                'ok' => false,
                'status_code' => 422,
                'endpoint' => '/api/upload/album',
                'media_id' => null,
                'permalink' => null,
                'message' => 'Instagram Carousel via Aiograpi maksimal 10 file media per post.',
                'comment_error' => null,
            ];
        }

        foreach ($items as $item) {
            $p = (string) ($item['path'] ?? '');
            if ($p === '' || ! is_file($p) || ! is_readable($p)) {
                return [
                    'ok' => false,
                    'status_code' => 404,
                    'endpoint' => null,
                    'media_id' => null,
                    'permalink' => null,
                    'message' => 'Salah satu file media lokal tidak ditemukan untuk diunggah ke Aiograpi.',
                    'comment_error' => null,
                ];
            }
        }

        $first = $items[0];
        $firstMime = strtolower(trim((string) ($first['mime_type'] ?? '')));
        $firstName = (string) ($first['filename'] ?? 'media');
        $firstIsVideo = str_starts_with($firstMime, 'video/')
            || preg_match('/\.(mp4|mov|webm|mkv|m4v)$/i', $firstName) === 1;

        if ($format === 'story') {
            $endpoint = '/api/upload/story';
        } elseif ($count >= 2) {
            $endpoint = '/api/upload/album';
        } elseif ($firstIsVideo) {
            $videoAs = strtolower(trim((string) ($options['video_as'] ?? 'clip')));
            $endpoint = $videoAs === 'video' ? '/api/upload/video' : '/api/upload/clip';
        } else {
            $endpoint = '/api/upload/photo';
        }

        $fields = [
            'caption' => $caption,
            'session_name' => $conn->session_name,
            'extra_kwargs' => '{}',
        ];
        if ($format === 'story') {
            $fields['kind'] = $firstIsVideo ? 'video' : 'photo';
        }

        $streams = [];
        try {
            $uploadTimeout = max(180, (int) config('services.tebar.upload_timeout', 180), $cfg['timeout']);
            $request = $this->httpClient($cfg['api_key'], $uploadTimeout);

            if ($endpoint === '/api/upload/album') {
                foreach ($items as $idx => $item) {
                    $p = (string) $item['path'];
                    $fname = basename((string) ($item['filename'] ?? '')) ?: ('slide_'.($idx + 1).'.jpg');
                    $s = @fopen($p, 'rb');
                    if ($s === false) {
                        throw new RuntimeException("Gagal membaca file {$fname} untuk upload carousel Aiograpi.");
                    }
                    $streams[] = $s;
                    $request = $request->attach('files', $s, $fname);
                }
            } else {
                $safeFilename = basename($firstName) ?: ($firstIsVideo ? 'video.mp4' : 'photo.jpg');
                $s = @fopen((string) $first['path'], 'rb');
                if ($s === false) {
                    throw new RuntimeException('Gagal membaca file media lokal untuk upload Aiograpi.');
                }
                $streams[] = $s;
                $request = $request->attach('file', $s, $safeFilename);

                if (in_array($endpoint, ['/api/upload/clip', '/api/upload/video'], true)) {
                    $coverAssetId = (int) ($options['cover_media_asset_id'] ?? 0);
                    if ($coverAssetId <= 0 && is_string($options['cover_media_id'] ?? null) && preg_match('/^local:(\d+)$/', (string) $options['cover_media_id'], $cm)) {
                        $coverAssetId = (int) $cm[1];
                    }
                    if ($coverAssetId > 0 && Schema::hasTable('media_assets')) {
                        $coverAsset = MediaAsset::query()->find($coverAssetId);
                        if ($coverAsset && is_string($coverAsset->disk_path) && $coverAsset->disk_path !== '' && Storage::disk('local')->exists($coverAsset->disk_path)) {
                            $coverAbs = Storage::disk('local')->path($coverAsset->disk_path);
                            $coverStream = @fopen($coverAbs, 'rb');
                            if ($coverStream !== false) {
                                $streams[] = $coverStream;
                                $coverName = basename((string) ($coverAsset->renamed_name ?: ($coverAsset->original_name ?: 'cover.jpg')));
                                $request = $request->attach('thumbnail', $coverStream, $coverName);
                            }
                        }
                    }
                }
            }

            $res = $request->post($cfg['base_url'].$endpoint, $fields);

            $body = $res->json();
            if (! $res->successful() || empty($body['ok'])) {
                $errMsg = $this->extractError($body, 'Upload ke Aiograpi gagal (HTTP '.$res->status().').');
                $issueInfo = is_array($body) ? $this->extractStructuredIssue($body, $res->status()) : null;
                if ($issueInfo !== null) {
                    $this->handleDetectedSessionIssue($conn->session_name, $issueInfo, 'upload:'.$endpoint);
                }

                $classified = self::classifyRestriction($errMsg);

                return [
                    'ok' => false,
                    'status_code' => $res->status(),
                    'endpoint' => $endpoint,
                    'media_id' => null,
                    'permalink' => null,
                    'message' => $classified ? ($classified['short'].': '.$errMsg.' — '.$classified['guide']) : $errMsg,
                    'comment_error' => null,
                ];
            }

            $result = is_array($body['result'] ?? null) ? $body['result'] : [];
            $mediaId = trim((string) ($result['id'] ?? $result['pk'] ?? ''));
            $code = trim((string) ($result['code'] ?? ($result['shortcode'] ?? '')));
            $directPermalink = trim((string) ($result['permalink'] ?? ($body['permalink'] ?? '')));
            $permalink = null;
            if ($format === 'story') {
                $uname = ltrim(trim((string) $conn->username), '@');
                $permalink = $uname !== '' ? "https://www.instagram.com/stories/{$uname}/" : ($directPermalink !== '' ? $directPermalink : null);
            } elseif ($code !== '') {
                $permalink = "https://www.instagram.com/p/{$code}/";
            } elseif ($directPermalink !== '') {
                $permalink = $directPermalink;
            }

            $commentError = null;
            $firstComment = trim((string) ($options['first_comment'] ?? ''));
            if ($format !== 'story' && $firstComment !== '' && $mediaId !== '') {
                $cRes = $this->callMethod(
                    'media_comment',
                    $conn->session_name,
                    [],
                    ['media_id' => $mediaId, 'text' => $firstComment],
                    true,
                    $conn->proxy
                );
                if (! ($cRes['ok'] ?? false)) {
                    $commentError = (string) ($cRes['message'] ?? 'Komentar pertama gagal dikirim.');
                }
            }

            return [
                'ok' => true,
                'status_code' => $res->status(),
                'endpoint' => $endpoint,
                'media_id' => $mediaId !== '' ? $mediaId : null,
                'permalink' => $permalink,
                'message' => "Berhasil diposting ke Instagram {$handle} melalui Aiograpi ({$endpoint}).",
                'comment_error' => $commentError,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status_code' => 503,
                'endpoint' => $endpoint,
                'media_id' => null,
                'permalink' => null,
                'message' => 'Gagal menghubungi server Aiograpi saat upload: '.$e->getMessage(),
                'comment_error' => null,
            ];
        } finally {
            foreach ($streams as $s) {
                if (is_resource($s)) {
                    @fclose($s);
                }
            }
        }
    }

    public function deleteSession(string $sessionName): bool
    {
        $cfg = $this->resolveConfig();
        if (! $cfg['is_configured'] || trim($sessionName) === '') {
            return false;
        }

        try {
            $res = $this->httpClient($cfg['api_key'], 12)
                ->delete($cfg['base_url'].'/api/session/'.urlencode($sessionName));

            return $res->successful();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Merge local Aiograpi InstagramConnection rows with normalized Tebar /v1/accounts items.
     * Existing Tebar Instagram accounts matched by `tebar_account_id` or normalized `@username`
     * become Dual-Connection entries (Tebar API + Aiograpi), while unlinked Aiograpi sessions appear as standalone Instagram rows.
     *
     * @param  array<int, array<string, mixed>>  $tebarAccounts
     * @return array<int, array<string, mixed>>
     */
    public function mergeAccountsWithTebar(array $tebarAccounts, ?string $workspaceId = null, ?User $authUser = null): array
    {
        $connections = collect();
        if (InstagramConnection::tableReady()) {
            $connections = InstagramConnection::query()
                ->accessibleBy($authUser ?? Auth::user(), $workspaceId)
                ->orderByDesc('connected_at')
                ->orderByDesc('id')
                ->get();
        }

        /** @var array<string, InstagramConnection> $byTebarId */
        $byTebarId = [];
        /** @var array<string, InstagramConnection> $unlinkedByHandle */
        $unlinkedByHandle = [];

        foreach ($connections as $conn) {
            $tebarId = trim((string) $conn->tebar_account_id);
            if ($tebarId !== '' && ! isset($byTebarId[$tebarId])) {
                $byTebarId[$tebarId] = $conn;
            }
            $handle = ltrim(strtolower(trim((string) $conn->username)), '@');
            if ($tebarId === '' && $handle !== '' && ! isset($unlinkedByHandle[$handle])) {
                $unlinkedByHandle[$handle] = $conn;
            }
        }

        $consumedIds = [];
        $enriched = [];

        foreach ($tebarAccounts as $acc) {
            $accId = (string) ($acc['id'] ?? '');
            $platform = strtolower((string) ($acc['platform'] ?? ''));
            $accHandle = ltrim(strtolower(trim((string) ($acc['username'] ?? ''))), '@');

            $matchedConn = null;
            if ($platform === 'instagram') {
                if ($accId !== '' && isset($byTebarId[$accId])) {
                    $matchedConn = $byTebarId[$accId];
                } elseif ($accHandle !== '' && isset($unlinkedByHandle[$accHandle]) && ! isset($consumedIds[$unlinkedByHandle[$accHandle]->id])) {
                    $matchedConn = $unlinkedByHandle[$accHandle];
                }
            }

            $tebarStatus = (string) ($acc['status'] ?? 'active');
            $tebarConnBadge = [
                'key' => 'tebar',
                'label' => 'Tebar API',
                'status' => $tebarStatus === 'active' ? 'active' : 'expired',
            ];

            if ($matchedConn instanceof InstagramConnection) {
                $consumedIds[$matchedConn->id] = true;
                $aiConnStatus = (string) $matchedConn->status;
                $aiStatus = $aiConnStatus === 'active' ? 'active' : ($aiConnStatus === 'suspended' ? 'suspended' : 'expired');
                $acc['provider'] = 'dual_instagram';
                $acc['aiograpi_connection_id'] = (int) $matchedConn->id;
                $acc['aiograpi_session_name'] = (string) $matchedConn->session_name;
                $acc['aiograpi_status'] = $aiConnStatus;
                $acc['has_tebar_connection'] = true;
                $acc['has_aiograpi_connection'] = true;
                $acc['aiograpi_has_proxy'] = trim((string) ($matchedConn->proxy ?? '')) !== '';
                $acc['connections_count'] = 2;
                $acc['connections'] = [
                    $tebarConnBadge,
                    [
                        'key' => 'aiograpi',
                        'label' => 'Aiograpi',
                        'status' => $aiStatus === 'active' ? 'active' : 'expired',
                    ],
                ];
                if ($tebarStatus !== 'active' && $aiStatus === 'active') {
                    $acc['status_label'] = 'Aiograpi Aktif · Tebar Perlu Reauth';
                } elseif ($tebarStatus === 'active' && $aiStatus === 'suspended') {
                    $acc['status'] = 'expired';
                    $acc['status_label'] = 'Tebar Aktif · Aiograpi Dibatasi';
                    $acc['badge_class'] = 'danger';
                    $acc['square_class'] = 'off';
                    $acc['status_order'] = 2;
                    $acc['expired_reason'] = $matchedConn->last_error;
                } elseif ($tebarStatus === 'active' && $aiStatus !== 'active') {
                    $acc['status'] = 'expired';
                    $acc['status_label'] = 'Tebar Aktif · Aiograpi Perlu Cek';
                    $acc['badge_class'] = 'warning';
                    $acc['square_class'] = 'warn';
                    $acc['status_order'] = 2;
                    $acc['expired_reason'] = $matchedConn->last_error;
                } elseif ($tebarStatus === 'active' && $aiStatus === 'active') {
                    $acc['status_label'] = 'Terhubung (2 Koneksi)';
                }
            } else {
                $acc['has_tebar_connection'] = ! in_array($acc['provider'] ?? '', ['gowa_whatsapp', 'gowa_whatsapp_newsletter', 'aiograpi_instagram'], true);
                $acc['has_aiograpi_connection'] = false;
                $acc['connections_count'] = 1;
                if (($acc['provider'] ?? '') === '') {
                    $acc['provider'] = 'tebar';
                    $acc['connections'] = [$tebarConnBadge];
                }
            }

            $enriched[] = $acc;
        }

        $platformInfo = $this->client->platformInfo('instagram');
        foreach ($connections as $conn) {
            if (isset($consumedIds[$conn->id])) {
                continue;
            }

            $isActive = $conn->status === 'active';
            $isSuspended = $conn->status === 'suspended';
            $handle = ltrim(trim((string) $conn->username), '@');
            $displayName = trim((string) $conn->display_name) ?: ($handle !== '' ? $handle : 'Instagram');
            $usernameDisplay = $handle !== '' ? '@'.$handle : $conn->session_name;
            $fallbackAvatar = $this->client->buildFallbackAvatar($displayName, 'instagram');
            $avatarUrl = is_string($conn->avatar_url) && trim($conn->avatar_url) !== ''
                ? trim($conn->avatar_url)
                : $fallbackAvatar;

            $connectedIso = optional($conn->connected_at ?? $conn->created_at)?->toIso8601String() ?? '';
            [$connectedFormatted, $connectedRelative, $connectedTs] = $this->client->formatWib($connectedIso);

            $enriched[] = [
                'id' => $conn->syntheticAccountId(),
                'profile_id' => (string) ($conn->workspace_id ?? ''),
                'provider' => 'aiograpi_instagram',
                'aiograpi_connection_id' => (int) $conn->id,
                'aiograpi_session_name' => (string) $conn->session_name,
                'aiograpi_status' => (string) $conn->status,
                'tebar_account_id' => $conn->tebar_account_id,
                'has_tebar_connection' => false,
                'has_aiograpi_connection' => true,
                'aiograpi_has_proxy' => trim((string) ($conn->proxy ?? '')) !== '',
                'connections_count' => 1,
                'connections' => [
                    [
                        'key' => 'aiograpi',
                        'label' => 'Aiograpi',
                        'status' => $isActive ? 'active' : 'expired',
                    ],
                ],
                'display_name' => $displayName,
                'username' => $usernameDisplay,
                'avatar_url' => $avatarUrl,
                'fallback_avatar' => $fallbackAvatar,
                'platform' => 'instagram',
                'platform_label' => $platformInfo['label'],
                'platform_css' => $platformInfo['css'],
                'connected_at' => $connectedIso,
                'connected_at_formatted' => $connectedFormatted,
                'connected_at_relative' => $connectedRelative,
                'connected_ts' => $connectedTs,
                'status' => $isActive ? 'active' : ($isSuspended ? 'suspended' : 'expired'),
                'raw_status' => $conn->status,
                'status_label' => $isActive ? 'Terhubung (Aiograpi)' : ($isSuspended ? 'Dibatasi (Aiograpi)' : 'Perlu Cek Sesi (Aiograpi)'),
                'badge_class' => $isActive ? 'connected' : ($isSuspended ? 'danger' : 'warning'),
                'square_class' => $isActive ? 'ok' : ($isSuspended ? 'off' : 'warn'),
                'status_order' => $isActive ? 1 : ($isSuspended ? 3 : 2),
                'plan_suspended' => false,
                'expired_reason' => $conn->last_error,
                'permission_issues_count' => 0,
                'followers_count' => null,
            ];
        }

        return $enriched;
    }

    public function sanitizeSessionName(string $raw): string
    {
        $slug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', trim($raw)) ?? '';
        $slug = trim($slug, '_-');

        return $slug !== '' ? Str::limit($slug, 100, '') : 'ig_'.Str::lower(Str::random(8));
    }

    /**
     * @return array{
     *   session_name: string,
     *   ig_user_id: string|null,
     *   username: string|null,
     *   display_name: string,
     *   avatar_url: string|null,
     *   session_settings: array<string, mixed>|null
     * }
     */
    private function hydrateAfterAuth(
        string $sessionName,
        ?string $fallbackUserId = null,
        ?string $fallbackUsername = null,
        ?string $proxy = null
    ): array {
        $settings = $this->exportSession($sessionName);

        $info = [
            'user_id' => $fallbackUserId,
            'username' => $fallbackUsername,
            'full_name' => null,
            'avatar_url' => null,
        ];
        try {
            $fetched = $this->fetchAccountInfo($sessionName, $proxy, true);
            $info['user_id'] = $fetched['user_id'] ?: $info['user_id'];
            $info['username'] = $fetched['username'] ?: $info['username'];
            $info['full_name'] = $fetched['full_name'] ?: $info['full_name'];
            $info['avatar_url'] = $fetched['avatar_url'] ?: $info['avatar_url'];
        } catch (Throwable) {
            // Non-fatal: session login/import still succeeded and exported settings were retrieved.
        }

        $displayName = $info['full_name']
            ?: ($info['username'] ? '@'.$info['username'] : $sessionName);

        return [
            'session_name' => $sessionName,
            'ig_user_id' => $info['user_id'],
            'username' => $info['username'],
            'display_name' => $displayName,
            'avatar_url' => $info['avatar_url'],
            'session_settings' => $settings,
        ];
    }

    private function resolveStoredProxyForSession(string $sessionName): ?string
    {
        if (trim($sessionName) === '' || ! InstagramConnection::tableReady() || ! Schema::hasColumn('instagram_connections', 'proxy')) {
            return null;
        }

        $val = InstagramConnection::query()
            ->where('session_name', $sessionName)
            ->value('proxy');

        $clean = trim((string) ($val ?? ''));

        return $clean !== '' ? $clean : null;
    }

    /**
     * Classify Instagram restriction/checkpoint errors into clear recovery instructions.
     *
     * @return array{type: string, short: string, guide: string}|null
     */
    public static function classifyRestriction(?string $message): ?array
    {
        $msg = trim((string) ($message ?? ''));
        if ($msg === '') {
            return null;
        }

        $lower = strtolower($msg);
        if (str_contains($lower, 'accountsuspended') || str_contains($lower, 'suspended')) {
            return [
                'type' => 'suspended',
                'short' => 'AccountSuspended (checkpoint/suspend Instagram)',
                'guide' => 'Instagram mendeteksi aktivitas berisiko (AccountSuspended / challenge_required). Pengiriman & login otomatis langsung dihentikan. Pulihkan dulu akun di aplikasi/browser Instagram dengan IP normal, pasang Proxy Residential/Mobile tetap di menu Akun, lalu Sync Sesi atau Import ulang Session JSON.',
            ];
        }

        if (str_contains($lower, 'challengerequired') || str_contains($lower, 'challenge_required') || str_contains($lower, 'checkpoint_required') || str_contains($lower, 'checkpointrequired')) {
            return [
                'type' => 'challenge',
                'short' => 'ChallengeRequired / Checkpoint Instagram',
                'guide' => 'Akun membutuhkan verifikasi keamanan Instagram ("Ini Saya" / OTP / Captcha). Selesaikan checkpoint di aplikasi Instagram resmi pada perangkat/IP normal, pastikan memakai Proxy Residential/Mobile konsisten, lalu hubungkan ulang via Session ID atau Session JSON.',
            ];
        }

        if (
            str_contains($lower, 'loginrequired')
            || str_contains($lower, 'login_required')
            || str_contains($lower, 'clientloginrequired')
            || str_contains($lower, 'preloginrequired')
            || str_contains($lower, 'reloginattemptexceeded')
            || str_contains($lower, 'user_has_logged_out')
            || str_contains($lower, 'logout_reason')
            || str_contains($lower, 'not logged in')
            || str_contains($lower, 'clientforbiddenerror')
            || str_contains($lower, 'twofactorrequired')
            || str_contains($lower, 'consentrequired')
        ) {
            return [
                'type' => 'login',
                'short' => 'LoginRequired / Sesi Kedaluwarsa',
                'guide' => 'Sesi Instagram berakhir atau dikeluarkan oleh Instagram. Jangan ulangi login password terus-menerus; perbarui melalui Session ID / Browser Login / Import Session JSON (disarankan mengaktifkan 2FA TOTP & memakai proxy konsisten).',
            ];
        }

        if (str_contains($lower, 'feedbackrequired') || str_contains($lower, 'feedback_required') || str_contains($lower, 'please wait a few minutes') || str_contains($lower, 'spam') || str_contains($lower, 'rate limit') || str_contains($lower, '429')) {
            return [
                'type' => 'rate_limit',
                'short' => 'Pembatasan Sementara / Anti-Spam Instagram',
                'guide' => 'Instagram membatasi frekuensi aksi akun ini. Istirahatkan akun minimal 6-24 jam sebelum melanjutkan dan turunkan batas DM per jam (disarankan 3-5/jam dengan jeda acak lebih panjang).',
            ];
        }

        return null;
    }

    /**
     * Opt-in: start Realtime MQTT DM listener webhook on Aiograpi.
     *
     * @return array{ok: bool, status_code: int, body: array<string, mixed>, message: string}
     */
    public function startRealtimeWebhook(
        InstagramConnection $conn,
        string $webhookUrl,
        ?string $secret = null,
        bool $ignoreSelf = true
    ): array {
        return $this->postWebhookCommand('/api/webhook/realtime/start', [
            'session_name' => $conn->session_name,
            'webhook_url' => $webhookUrl,
            'secret' => (string) ($secret ?? ''),
            'ignore_self' => $ignoreSelf,
        ]);
    }

    /**
     * Stop Realtime MQTT DM listener webhook on Aiograpi.
     *
     * @return array{ok: bool, status_code: int, body: array<string, mixed>, message: string}
     */
    public function stopRealtimeWebhook(InstagramConnection $conn): array
    {
        return $this->postWebhookCommand('/api/webhook/realtime/stop', [
            'session_name' => $conn->session_name,
        ]);
    }

    /**
     * Opt-in: start new follower watcher webhook on Aiograpi (interval >= 5 min, default 60 min).
     *
     * @return array{ok: bool, status_code: int, body: array<string, mixed>, message: string}
     */
    public function startFollowersWebhook(
        InstagramConnection $conn,
        string $webhookUrl,
        ?string $secret = null,
        int $intervalMinutes = 60,
        int $amount = 50,
        bool $seedExisting = true
    ): array {
        return $this->postWebhookCommand('/api/webhook/followers/start', [
            'session_name' => $conn->session_name,
            'webhook_url' => $webhookUrl,
            'secret' => (string) ($secret ?? ''),
            'interval_minutes' => max(5, min(1440, $intervalMinutes)),
            'amount' => max(10, min(200, $amount)),
            'seed_existing' => $seedExisting,
        ]);
    }

    /**
     * Stop new follower watcher webhook on Aiograpi.
     *
     * @return array{ok: bool, status_code: int, body: array<string, mixed>, message: string}
     */
    public function stopFollowersWebhook(InstagramConnection $conn): array
    {
        return $this->postWebhookCommand('/api/webhook/followers/stop', [
            'session_name' => $conn->session_name,
        ]);
    }

    /**
     * Query GET /api/webhook/status (all sessions or single session) from Aiograpi.
     *
     * @return array{ok: bool, status_code: int, data: array<string, mixed>, message: string}
     */
    public function getWebhookStatus(?string $sessionName = null): array
    {
        $cfg = $this->resolveConfig();
        if (! $cfg['is_configured']) {
            return [
                'ok' => false,
                'status_code' => 401,
                'data' => [],
                'message' => 'Server Aiograpi belum dikonfigurasi.',
            ];
        }

        try {
            $query = $sessionName !== null && trim($sessionName) !== ''
                ? ['session_name' => trim($sessionName)]
                : [];

            $res = $this->httpClient($cfg['api_key'], 12)
                ->get($cfg['base_url'].'/api/webhook/status', $query);

            $body = $res->json();
            if (! $res->successful()) {
                return [
                    'ok' => false,
                    'status_code' => $res->status(),
                    'data' => is_array($body) ? $body : [],
                    'message' => $this->extractError($body, 'Gagal cek status webhook Aiograpi (HTTP '.$res->status().').'),
                ];
            }

            return [
                'ok' => true,
                'status_code' => $res->status(),
                'data' => is_array($body) ? $body : [],
                'message' => 'OK',
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status_code' => 503,
                'data' => [],
                'message' => 'Gagal menghubungi server Aiograpi: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Check live Instagram session validity via GET /api/session/check?session_name=...
     *
     * @return array{
     *   ok: bool,
     *   valid: bool,
     *   relogin_required: bool,
     *   challenge_required: bool,
     *   suspended: bool,
     *   error_type: string|null,
     *   detail: string|null,
     *   user_id: string|null,
     *   username: string|null,
     *   status_code: int
     * }
     */
    public function checkSessionHealth(string $sessionName): array
    {
        $cfg = $this->resolveConfig();
        if (! $cfg['is_configured']) {
            return [
                'ok' => false,
                'valid' => false,
                'relogin_required' => false,
                'challenge_required' => false,
                'suspended' => false,
                'error_type' => null,
                'detail' => 'Server Aiograpi belum dikonfigurasi.',
                'user_id' => null,
                'username' => null,
                'status_code' => 401,
            ];
        }

        try {
            $res = $this->httpClient($cfg['api_key'], max(45, $cfg['timeout']))
                ->get($cfg['base_url'].'/api/session/check', [
                    'session_name' => $sessionName,
                ]);
            $body = $res->json();
            if (! is_array($body)) {
                $body = [];
            }

            $valid = ! empty($body['valid']) && ! empty($body['ok']);
            $relogin = ! empty($body['relogin_required']);
            $challenge = ! empty($body['challenge_required']);
            $suspended = ! empty($body['suspended']);
            $errorType = isset($body['error_type']) ? trim((string) $body['error_type']) : null;
            $detail = isset($body['detail']) ? trim((string) $body['detail']) : null;

            if (! $valid && ! $relogin && ! $challenge && ! $suspended) {
                $classified = self::classifyRestriction(trim((string) $errorType.' '.(string) $detail));
                if ($classified !== null) {
                    $relogin = $classified['type'] === 'login';
                    $challenge = $classified['type'] === 'challenge';
                    $suspended = $classified['type'] === 'suspended';
                }
            }

            return [
                'ok' => $valid,
                'valid' => $valid,
                'relogin_required' => $relogin,
                'challenge_required' => $challenge,
                'suspended' => $suspended,
                'error_type' => $errorType !== '' ? $errorType : null,
                'detail' => $detail !== '' ? $detail : ($valid ? null : $this->extractError($body, 'Gagal cek validitas sesi (HTTP '.$res->status().').')),
                'user_id' => isset($body['user_id']) ? (string) $body['user_id'] : null,
                'username' => isset($body['username']) ? ltrim(trim((string) $body['username']), '@') : null,
                'status_code' => $res->status(),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'valid' => false,
                'relogin_required' => false,
                'challenge_required' => false,
                'suspended' => false,
                'error_type' => null,
                'detail' => 'Gagal menghubungi server Aiograpi: '.$e->getMessage(),
                'user_id' => null,
                'username' => null,
                'status_code' => 503,
            ];
        }
    }

    /**
     * Opt-in: start Aiograpi session alerts webhook (`POST /api/webhook/alerts/start`).
     *
     * @return array{ok: bool, status_code: int, body: array<string, mixed>, message: string}
     */
    public function startAlertsWebhook(string $webhookUrl, ?string $secret = null, int $checkIntervalMinutes = 0): array
    {
        $interval = $checkIntervalMinutes <= 0 ? 0 : max(5, min(1440, $checkIntervalMinutes));

        return $this->postWebhookCommand('/api/webhook/alerts/start', [
            'webhook_url' => $webhookUrl,
            'secret' => (string) ($secret ?? ''),
            'check_interval_minutes' => $interval,
        ]);
    }

    /**
     * Stop Aiograpi session alerts webhook (`POST /api/webhook/alerts/stop`).
     *
     * @return array{ok: bool, status_code: int, body: array<string, mixed>, message: string}
     */
    public function stopAlertsWebhook(): array
    {
        return $this->postWebhookCommand('/api/webhook/alerts/stop', []);
    }

    /**
     * Query GET /api/webhook/alerts/status from Aiograpi.
     *
     * @return array{ok: bool, status_code: int, data: array<string, mixed>, message: string}
     */
    public function getAlertsWebhookStatus(): array
    {
        $cfg = $this->resolveConfig();
        if (! $cfg['is_configured']) {
            return [
                'ok' => false,
                'status_code' => 401,
                'data' => [],
                'message' => 'Server Aiograpi belum dikonfigurasi.',
            ];
        }

        try {
            $res = $this->httpClient($cfg['api_key'], 12)
                ->get($cfg['base_url'].'/api/webhook/alerts/status');
            $body = $res->json();

            if (! $res->successful()) {
                return [
                    'ok' => false,
                    'status_code' => $res->status(),
                    'data' => is_array($body) ? $body : [],
                    'message' => $this->extractError($body, 'Gagal cek status webhook alert (HTTP '.$res->status().').'),
                ];
            }

            return [
                'ok' => true,
                'status_code' => $res->status(),
                'data' => is_array($body) ? $body : [],
                'message' => 'OK',
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status_code' => 503,
                'data' => [],
                'message' => 'Gagal menghubungi server Aiograpi: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Resolve or create a persistent global HMAC secret for Aiograpi `session.issue` alert webhooks.
     */
    public function resolveOrCreateAlertsSecret(): string
    {
        if (! Schema::hasTable('settings')) {
            return '';
        }

        $secret = trim((string) Setting::getValue('instagram.aiograpi.alerts_secret', '', 0));
        if ($secret === '') {
            $secret = 'whsec_alert_'.Str::random(32);
            Setting::setMany(['instagram.aiograpi.alerts_secret' => $secret], 0);
        }

        return $secret;
    }

    /**
     * Extract structured session issue details from an Aiograpi error payload (HTTP 401/403 or body flags).
     *
     * @param  array<string, mixed>  $body
     * @return array{error_type: string, detail: string, relogin_required: bool, challenge_required: bool, suspended: bool}|null
     */
    public function extractStructuredIssue(array $body, int $statusCode = 0): ?array
    {
        $relogin = ! empty($body['relogin_required']);
        $challenge = ! empty($body['challenge_required']);
        $suspended = ! empty($body['suspended']);
        $errorType = trim((string) ($body['error_type'] ?? $body['issue_type'] ?? ''));
        $detail = trim((string) ($body['detail'] ?? $body['message'] ?? ''));

        if (! $relogin && ! $challenge && ! $suspended) {
            if (in_array($statusCode, [401, 403], true) && str_contains(strtolower($detail), 'api key')) {
                return null;
            }
            $classified = self::classifyRestriction(trim($errorType.' '.$detail));
            if ($classified === null) {
                return null;
            }

            return [
                'error_type' => $errorType !== '' ? $errorType : $classified['short'],
                'detail' => $detail !== '' ? $detail : $errorType,
                'relogin_required' => $classified['type'] === 'login',
                'challenge_required' => $classified['type'] === 'challenge',
                'suspended' => $classified['type'] === 'suspended',
            ];
        }

        return [
            'error_type' => $errorType !== '' ? $errorType : ($suspended ? 'AccountSuspended' : ($challenge ? 'ChallengeRequired' : 'LoginRequired')),
            'detail' => $detail !== '' ? $detail : $errorType,
            'relogin_required' => $relogin,
            'challenge_required' => $challenge,
            'suspended' => $suspended,
        ];
    }

    /**
     * Mark affected InstagramConnection, pause automations/DM campaigns, and record an activity log.
     *
     * @param  array{error_type: string, detail: string, relogin_required: bool, challenge_required: bool, suspended: bool}  $issue
     */
    public function handleDetectedSessionIssue(string $sessionName, array $issue, string $source = 'api_call'): ?InstagramConnection
    {
        if (! InstagramConnection::tableReady() || trim($sessionName) === '') {
            return null;
        }

        $conn = InstagramConnection::query()->where('session_name', trim($sessionName))->first();
        if (! $conn) {
            return null;
        }

        $classified = self::classifyRestriction($issue['error_type'].' '.$issue['detail']);
        $guide = $classified['guide'] ?? ($issue['suspended']
            ? 'Akun terkena pembatasan Instagram (AccountSuspended). Pulihkan di aplikasi resmi Instagram lalu perbarui sesi.'
            : ($issue['challenge_required']
                ? 'Akun membutuhkan verifikasi Checkpoint/Challenge di Instagram sebelum dilanjutkan.'
                : 'Sesi Instagram berakhir. Silakan login ulang via Session ID, Browser Login, atau Import JSON.'));

        $detailText = Str::limit(trim($issue['detail'] ?: $issue['error_type']), 240);
        $friendly = "[{$issue['error_type']}] {$detailText} — {$guide}";

        $isHardLock = $issue['suspended'] || $issue['challenge_required'] || $issue['relogin_required'];
        $targetStatus = $issue['suspended'] ? 'suspended' : ($isHardLock ? 'expired' : $conn->status);

        $update = [
            'status' => $targetStatus,
            'last_error' => $friendly,
        ];
        if (Schema::hasColumn('instagram_connections', 'suspended_reason')) {
            $update['suspended_reason'] = $detailText;
        }
        if (Schema::hasColumn('instagram_connections', 'cooldown_until')) {
            $update['cooldown_until'] = now()->addHours($isHardLock ? 24 : 6);
        }
        $conn->update($update);

        if ($isHardLock) {
            $this->stopRealtimeWebhook($conn);
            $this->stopFollowersWebhook($conn);

            if (IgAutomationRule::tableReady()) {
                IgAutomationRule::query()
                    ->where('instagram_connection_id', $conn->id)
                    ->where('is_enabled', true)
                    ->update([
                        'is_enabled' => false,
                        'last_error' => 'Auto-stop: '.$friendly,
                    ]);
            }

            if (IgDmCampaign::tableReady()) {
                IgDmCampaign::query()
                    ->where('sender_connection_id', $conn->id)
                    ->where('status', 'running')
                    ->update([
                        'status' => 'error_paused',
                        'pause_reason' => 'Auto-pause: '.$friendly,
                        'next_run_at' => null,
                    ]);
            }
        }

        if (IgAutomationLog::tableReady()) {
            IgAutomationLog::query()->create([
                'instagram_connection_id' => $conn->id,
                'workspace_id' => $conn->workspace_id,
                'event_type' => 'session.issue',
                'actor_username' => $conn->username ?: $conn->session_name,
                'incoming_text' => Str::limit($source.' · '.$issue['error_type'], 240),
                'status' => 'failed',
                'error_message' => $friendly,
                'executed_at' => now(),
            ]);
        }

        Cache::flush();

        return $conn;
    }

    /**
     * Check live session health for active connections and immediately quarantine any restricted/suspended/expired accounts.
     *
     * @param  iterable<int, InstagramConnection>  $connections
     * @return array{checked: int, healthy: int, issues_found: int, issue_accounts: array<int, string>}
     */
    public function syncConnectionsHealth(iterable $connections): array
    {
        $summary = ['checked' => 0, 'healthy' => 0, 'issues_found' => 0, 'issue_accounts' => []];
        $cfg = $this->resolveConfig();
        if (! $cfg['is_configured']) {
            return $summary;
        }

        foreach ($connections as $conn) {
            if (! $conn instanceof InstagramConnection || $conn->status !== 'active' || trim((string) $conn->session_name) === '') {
                continue;
            }

            $summary['checked']++;
            $health = $this->checkSessionHealth($conn->session_name);

            if ($health['relogin_required'] || $health['challenge_required'] || $health['suspended']) {
                $issue = [
                    'error_type' => (string) ($health['error_type'] ?: ($health['suspended'] ? 'AccountSuspended' : ($health['challenge_required'] ? 'ChallengeRequired' : 'LoginRequired'))),
                    'detail' => (string) ($health['detail'] ?: 'Sesi Instagram memerlukan verifikasi atau login ulang.'),
                    'relogin_required' => $health['relogin_required'],
                    'challenge_required' => $health['challenge_required'],
                    'suspended' => $health['suspended'],
                ];
                $this->handleDetectedSessionIssue($conn->session_name, $issue, 'health_check');
                $summary['issues_found']++;
                $summary['issue_accounts'][] = '@'.($conn->username ?: $conn->session_name);
            } elseif ($health['valid']) {
                $summary['healthy']++;
            }
        }

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, status_code: int, body: array<string, mixed>, message: string}
     */
    private function postWebhookCommand(string $path, array $payload): array
    {
        $cfg = $this->resolveConfig();
        if (! $cfg['is_configured']) {
            return [
                'ok' => false,
                'status_code' => 401,
                'body' => [],
                'message' => 'Server Aiograpi belum dikonfigurasi.',
            ];
        }

        try {
            $res = $this->httpClient($cfg['api_key'], max(15, $cfg['timeout']))
                ->post($cfg['base_url'].$path, $payload);

            $body = $res->json();
            if (! $res->successful() || (is_array($body) && array_key_exists('ok', $body) && empty($body['ok']))) {
                return [
                    'ok' => false,
                    'status_code' => $res->status(),
                    'body' => is_array($body) ? $body : [],
                    'message' => $this->extractError($body, 'Permintaan webhook Aiograpi gagal (HTTP '.$res->status().').'),
                ];
            }

            return [
                'ok' => true,
                'status_code' => $res->status(),
                'body' => is_array($body) ? $body : [],
                'message' => (string) (is_array($body) ? ($body['message'] ?? 'OK') : 'OK'),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status_code' => 503,
                'body' => [],
                'message' => 'Gagal menghubungi server Aiograpi: '.$e->getMessage(),
            ];
        }
    }

    /**
     * @return array{base_url: string, api_key: string, is_configured: bool, timeout: int}
     */
    private function requireConfigured(): array
    {
        $cfg = $this->resolveConfig();
        if (! $cfg['is_configured']) {
            throw new RuntimeException('Server Instagram (Aiograpi) belum dikonfigurasi oleh Administrator.');
        }

        return $cfg;
    }

    private function httpClient(string $apiKey, int $timeout = 90): PendingRequest
    {
        return Http::timeout($timeout)
            ->acceptJson()
            ->withHeaders(['X-API-Key' => $apiKey]);
    }

    private function extractError(mixed $body, string $fallback): string
    {
        if (! is_array($body)) {
            return $fallback;
        }

        return (string) ($body['detail'] ?? $body['message'] ?? $body['error'] ?? $fallback);
    }
}
