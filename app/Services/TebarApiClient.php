<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class TebarApiClient
{
    /**
     * Platform display metadata aligned with Tebar OpenAPI platform enum.
     *
     * @var array<string, array{label: string, css: string}>
     */
    public const PLATFORM_META = [
        'instagram' => ['label' => 'Instagram', 'css' => 'plat-instagram'],
        'threads' => ['label' => 'Threads', 'css' => 'plat-threads'],
        'whatsapp' => ['label' => 'WhatsApp', 'css' => 'plat-whatsapp'],
        'tiktok' => ['label' => 'TikTok', 'css' => 'plat-tiktok'],
        'facebook' => ['label' => 'Facebook', 'css' => 'plat-facebook'],
        'x' => ['label' => 'X / Twitter', 'css' => 'plat-x'],
        'youtube' => ['label' => 'YouTube', 'css' => 'plat-youtube'],
        'linkedin' => ['label' => 'LinkedIn', 'css' => 'plat-linkedin'],
        'linkedin_page' => ['label' => 'LinkedIn Page', 'css' => 'plat-linkedin'],
        'telegram' => ['label' => 'Telegram', 'css' => 'plat-telegram'],
        'discord' => ['label' => 'Discord', 'css' => 'plat-discord'],
        'pinterest' => ['label' => 'Pinterest', 'css' => 'plat-pinterest'],
    ];

    public function baseUrl(?int $ownerUserId = null): string
    {
        $resolver = app(WorkspaceContextResolver::class);
        $uid = $ownerUserId ?? $resolver->effectiveSettingsUserId();
        $dbUrl = Setting::getValue('tebar.base_url');
        if (($dbUrl === null || trim((string) $dbUrl) === '') && $uid !== null) {
            $dbUrl = Setting::getValue('tebar.base_url', null, $uid);
        }
        $effective = $dbUrl ?: (string) config('services.tebar.base_url', 'https://api.tebar.app/v1');

        return rtrim($effective, '/');
    }

    /**
     * Resolve effective credentials from session override, database settings (user or workspace owner), or config/.env.
     *
     * @return array{api_key: string, profile_id: string, fetched_at: string}
     */
    public function resolveCredentials(?string $overrideKey = null, ?string $overrideProfile = null, ?int $ownerUserId = null): array
    {
        $resolver = app(WorkspaceContextResolver::class);
        $effectiveProfile = $overrideProfile !== null
            ? trim($overrideProfile)
            : $resolver->activeWorkspaceId();
        $uid = $ownerUserId ?? $resolver->effectiveSettingsUserId($effectiveProfile !== '' ? $effectiveProfile : null);

        $dbKey = Setting::getValue('tebar.api_key');
        if ($dbKey === null && $uid !== null) {
            $dbKey = Setting::getValue('tebar.api_key', null, $uid);
        }

        $dbProfile = Setting::getValue('tebar.profile_id');
        if (($dbProfile === null || trim((string) $dbProfile) === '') && $uid !== null) {
            $dbProfile = Setting::getValue('tebar.profile_id', null, $uid);
        }

        $apiKey = trim((string) ($overrideKey ?: ($dbKey ?? config('services.tebar.api_key', ''))));
        $profileId = trim((string) ($overrideProfile !== null ? $overrideProfile : ($effectiveProfile !== '' ? $effectiveProfile : ($dbProfile ?? config('services.tebar.profile_id', '')))));
        $fetchedAt = Carbon::now('Asia/Jakarta')->format('H:i:s').' WIB';

        return [
            'api_key' => $apiKey,
            'profile_id' => $profileId,
            'fetched_at' => $fetchedAt,
        ];
    }

    /**
     * Resolve credentials and fall back to the default workspace ID when no profile override is set.
     *
     * @return array{api_key: string, profile_id: string, fetched_at: string}
     */
    public function resolveEffectiveCredentials(?string $overrideKey = null, ?string $overrideProfile = null, bool $forceRefresh = false): array
    {
        $creds = $this->resolveCredentials($overrideKey, $overrideProfile);

        if ($overrideProfile === null && $creds['profile_id'] === '' && $creds['api_key'] !== '') {
            $creds['profile_id'] = $this->resolveDefaultProfileId($creds['api_key'], $forceRefresh);
        }

        return $creds;
    }

    /**
     * Resolve the default (or first) workspace profile ID from cached GET /v1/profiles.
     */
    public function resolveDefaultProfileId(string $apiKey, bool $forceRefresh = false): string
    {
        if ($apiKey === '') {
            return '';
        }

        $endpoint = $this->baseUrl().'/profiles';
        $cacheKey = 'tebar_profiles_'.sha1($endpoint.'|'.$apiKey);
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        $result = Cache::remember($cacheKey, now()->addSeconds(30), function () use ($apiKey) {
            return $this->request('GET', '/profiles', $apiKey);
        });

        if (! ($result['ok'] ?? false)) {
            Cache::forget($cacheKey);

            return '';
        }

        $items = is_array($result['body']['data'] ?? null) ? $result['body']['data'] : [];
        foreach ($items as $item) {
            if (is_array($item) && ! empty($item['is_default']) && ! empty($item['id'])) {
                return (string) $item['id'];
            }
        }

        foreach ($items as $item) {
            if (is_array($item) && ! empty($item['id'])) {
                return (string) $item['id'];
            }
        }

        return '';
    }

    public function buildRequest(string $apiKey, string $profileId = '', ?int $timeoutSeconds = null): PendingRequest
    {
        $timeout = max(1, $timeoutSeconds ?? (int) config('services.tebar.timeout', 15));
        $request = Http::withToken($apiKey)
            ->acceptJson()
            ->connectTimeout(min(20, max(5, $timeout)))
            ->timeout($timeout);

        if ($profileId !== '') {
            $request = $request->withHeaders(['Tebar-Profile' => $profileId]);
        }

        return $request;
    }

    /**
     * Execute a GET/POST/PATCH call against Tebar API and normalize errors.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @return array{ok: bool, status: int, body: array<string, mixed>, error: array{code: string, message: string}|null}
     */
    public function request(string $method, string $path, string $apiKey, string $profileId = '', array $payload = [], array $headers = []): array
    {
        $url = $this->baseUrl().'/'.ltrim($path, '/');

        try {
            $req = $this->buildRequest($apiKey, $profileId);
            if ($headers !== []) {
                $req = $req->withHeaders($headers);
            }

            $response = match (strtoupper($method)) {
                'POST' => $req->post($url, $payload),
                'PATCH' => $req->patch($url, $payload),
                'DELETE' => $req->delete($url, $payload),
                default => $req->get($url, $payload),
            };

            $json = $response->json();
            $body = is_array($json) ? $json : [];

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'status' => $response->status(),
                    'body' => $body,
                    'error' => null,
                ];
            }

            $err = $body['error'] ?? null;
            $code = is_array($err) && isset($err['code']) ? (string) $err['code'] : 'http_'.$response->status();
            $message = is_array($err) && isset($err['message'])
                ? (string) $err['message']
                : 'Permintaan ke Tebar API gagal dengan status HTTP '.$response->status().'.';

            return [
                'ok' => false,
                'status' => $response->status(),
                'body' => $body,
                'error' => ['code' => $code, 'message' => $message],
            ];
        } catch (ConnectionException $e) {
            return [
                'ok' => false,
                'status' => 503,
                'body' => [],
                'error' => [
                    'code' => 'connection_failed',
                    'message' => 'Tidak dapat terhubung ke server Tebar API: '.$e->getMessage(),
                ],
            ];
        }
    }

    /**
     * Upload raw binary bytes or stream resource to Tebar API (e.g. POST /v1/media/upload).
     *
     * @param  string|resource  $bytesOrStream
     * @param  array<string, string>  $query
     * @return array{ok: bool, status: int, body: array<string, mixed>, error: array{code: string, message: string}|null}
     */
    public function uploadBinary(string $path, string $apiKey, string $profileId, mixed $bytesOrStream, array $query = []): array
    {
        $url = $this->baseUrl().'/'.ltrim($path, '/');
        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        $uploadTimeout = max(120, (int) config('services.tebar.upload_timeout', 180));

        try {
            $response = $this->buildRequest($apiKey, $profileId, $uploadTimeout)
                ->withBody($bytesOrStream, 'application/octet-stream')
                ->post($url);

            $json = $response->json();
            $body = is_array($json) ? $json : [];

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'status' => $response->status(),
                    'body' => $body,
                    'error' => null,
                ];
            }

            $err = $body['error'] ?? null;
            $code = is_array($err) && isset($err['code']) ? (string) $err['code'] : 'http_'.$response->status();
            $message = is_array($err) && isset($err['message'])
                ? (string) $err['message']
                : 'Upload media gagal dengan status HTTP '.$response->status().'.';

            return [
                'ok' => false,
                'status' => $response->status(),
                'body' => $body,
                'error' => ['code' => $code, 'message' => $message],
            ];
        } catch (ConnectionException $e) {
            return [
                'ok' => false,
                'status' => 503,
                'body' => [],
                'error' => [
                    'code' => 'connection_failed',
                    'message' => 'Tidak dapat terhubung ke server Tebar API: '.$e->getMessage(),
                ],
            ];
        }
    }

    /**
     * @return array{label: string, css: string}
     */
    public function platformInfo(string $platformKey): array
    {
        $key = strtolower(trim($platformKey));

        return self::PLATFORM_META[$key] ?? [
            'label' => $key !== '' ? ucfirst(str_replace('_', ' ', $key)) : 'Lainnya',
            'css' => 'plat-default',
        ];
    }

    /**
     * Format ISO 8601 UTC timestamp to Asia/Jakarta display string + relative diff.
     *
     * @return array{0: string, 1: string, 2: int}
     */
    public function formatWib(?string $iso, string $emptyLabel = '—'): array
    {
        $value = trim((string) $iso);
        if ($value === '') {
            return [$emptyLabel, '-', 0];
        }

        try {
            $dt = Carbon::parse($value)->setTimezone('Asia/Jakarta');
            Carbon::setLocale('id');
            $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            $formatted = sprintf(
                '%s %s %s · %s WIB',
                $dt->format('d'),
                $months[$dt->month - 1],
                $dt->format('Y'),
                $dt->format('H:i')
            );

            return [$formatted, $dt->diffForHumans(), $dt->timestamp];
        } catch (\Throwable) {
            return [$value, '-', 0];
        }
    }

    public function buildFallbackAvatar(string $name, string $platform): string
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        $initials = strtoupper(
            mb_substr($words[0] ?? 'A', 0, 1).
            mb_substr($words[1] ?? '', 0, 1)
        );

        $palettes = [
            'instagram' => ['#F58529', '#DD2A7B'],
            'threads' => ['#1E293B', '#475569'],
            'tiktok' => ['#0F172A', '#334155'],
            'facebook' => ['#1877F2', '#3B82F6'],
            'x' => ['#020617', '#334155'],
            'youtube' => ['#B91C1C', '#EF4444'],
            'linkedin' => ['#0A66C2', '#38BDF8'],
            'linkedin_page' => ['#0A66C2', '#38BDF8'],
            'telegram' => ['#0284C7', '#38BDF8'],
            'discord' => ['#4F46E5', '#818CF8'],
            'pinterest' => ['#BD081C', '#F43F5E'],
        ];
        [$c1, $c2] = $palettes[strtolower($platform)] ?? ['#1D4ED8', '#3B82F6'];

        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 80 80">'
            .'<defs><linearGradient id="g" x1="0%%" y1="0%%" x2="100%%" y2="100%%">'
            .'<stop offset="0%%" stop-color="%s"/><stop offset="100%%" stop-color="%s"/></linearGradient></defs>'
            .'<rect width="80" height="80" rx="40" fill="url(#g)"/>'
            .'<circle cx="40" cy="30" r="13" fill="rgba(255,255,255,0.22)"/>'
            .'<path d="M18 68c4-13 14-18 22-18s18 5 22 18" fill="rgba(255,255,255,0.18)"/>'
            .'<text x="40" y="47" text-anchor="middle" font-family="system-ui,sans-serif" font-size="24" font-weight="700" fill="#ffffff">%s</text>'
            .'</svg>',
            $c1,
            $c2,
            htmlspecialchars($initials, ENT_QUOTES, 'UTF-8')
        );

        return 'data:image/svg+xml;utf8,'.rawurlencode($svg);
    }
}
