<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappConnection;
use App\Models\Workspace;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class GowaService
{
    public function __construct(
        private readonly TebarApiClient $client,
    ) {}

    /**
     * Resolve global GOWA server configuration (stored by Administrator under user_id=0, fallback to config/.env).
     *
     * @return array{base_url: string, username: string, password: string, has_auth: bool}
     */
    public function resolveConfig(): array
    {
        $baseUrl = '';
        $username = '';
        $password = '';

        if (Schema::hasTable('settings')) {
            $baseUrl = trim((string) Setting::getValue('whatsapp.gowa.base_url', '', 0));
            $username = trim((string) Setting::getValue('whatsapp.gowa.username', '', 0));
            $password = trim((string) Setting::getValue('whatsapp.gowa.password', '', 0));
        }

        if ($baseUrl === '') {
            $baseUrl = trim((string) config('services.gowa.base_url', 'https://wag.nams.my.id'));
        }
        if ($username === '') {
            $username = trim((string) config('services.gowa.username', ''));
        }
        if ($password === '') {
            $password = trim((string) config('services.gowa.password', ''));
        }

        return [
            'base_url' => rtrim($baseUrl ?: 'https://wag.nams.my.id', '/'),
            'username' => $username,
            'password' => $password,
            'has_auth' => $username !== '' && $password !== '',
        ];
    }

    /**
     * Check live connectivity & authentication status against the GOWA server (`GET /devices`).
     *
     * @return array{ok: bool, status_code: int, message: string, devices_count: int, devices: array<int, array<string, mixed>>}
     */
    public function checkServerStatus(?string $overrideBaseUrl = null, ?string $overrideUsername = null, ?string $overridePassword = null): array
    {
        $cfg = $this->resolveConfig();
        $baseUrl = rtrim(trim((string) ($overrideBaseUrl ?: $cfg['base_url'])), '/');
        $username = trim((string) ($overrideUsername !== null ? $overrideUsername : $cfg['username']));
        $password = trim((string) ($overridePassword !== null && $overridePassword !== '' ? $overridePassword : $cfg['password']));

        try {
            $res = $this->httpClient($username, $password, 10)->get($baseUrl.'/devices');
            $body = $res->json();

            if ($res->status() === 401 || $res->status() === 403) {
                return [
                    'ok' => false,
                    'status_code' => $res->status(),
                    'message' => 'Autentikasi Basic Auth ditolak oleh server GOWA (HTTP '.$res->status().'). Periksa Username & Password.',
                    'devices_count' => 0,
                    'devices' => [],
                ];
            }

            if (! $res->successful()) {
                return [
                    'ok' => false,
                    'status_code' => $res->status(),
                    'message' => 'Server GOWA merespons HTTP '.$res->status().'.',
                    'devices_count' => 0,
                    'devices' => [],
                ];
            }

            $devices = $this->extractDeviceList($body);

            return [
                'ok' => true,
                'status_code' => $res->status(),
                'message' => 'Terhubung ke server GOWA ('.$baseUrl.') · '.count($devices).' device terdaftar.',
                'devices_count' => count($devices),
                'devices' => $devices,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status_code' => 0,
                'message' => 'Gagal menghubungi server GOWA: '.$e->getMessage(),
                'devices_count' => 0,
                'devices' => [],
            ];
        }
    }

    /**
     * Register a new device on GOWA (`POST /devices`) and fetch its QR code (`GET /devices/{id}/login`).
     *
     * @return array{connection: WhatsappConnection, qr_link: string|null, qr_duration: int}
     */
    public function createDeviceAndQr(?int $userId, ?string $workspaceId, ?string $label = null): array
    {
        $cfg = $this->resolveConfig();
        $deviceId = 'tebar_'.Str::lower(Str::random(10));
        $wsName = '';
        if ($workspaceId !== null && $workspaceId !== '' && Schema::hasTable('workspaces')) {
            $wsName = trim((string) (Workspace::query()->find($workspaceId)?->name ?? ''));
        }
        $displayName = trim((string) $label) ?: ($wsName !== '' ? $wsName : 'WhatsApp');

        $createRes = $this->httpClient($cfg['username'], $cfg['password'], 15)
            ->post($cfg['base_url'].'/devices', [
                'device_id' => $deviceId,
            ]);

        if (! $createRes->successful() && $createRes->status() !== 409) {
            $err = $this->extractError($createRes->json(), 'Gagal mendaftarkan device ke server GOWA (HTTP '.$createRes->status().').');
            throw new RuntimeException($err);
        }

        $createdBody = $createRes->json();
        $returnedId = is_array($createdBody)
            ? (string) ($createdBody['results']['device_id'] ?? $createdBody['results']['id'] ?? $createdBody['device_id'] ?? '')
            : '';
        if ($returnedId !== '') {
            $deviceId = $returnedId;
        }

        $loginRes = $this->httpClient($cfg['username'], $cfg['password'], 20)
            ->get($cfg['base_url'].'/devices/'.urlencode($deviceId).'/login');

        if (! $loginRes->successful()) {
            $err = $this->extractError($loginRes->json(), 'Gagal mengambil QR Code WhatsApp (HTTP '.$loginRes->status().').');
            throw new RuntimeException($err);
        }

        $loginBody = $loginRes->json();
        $results = is_array($loginBody['results'] ?? null) ? $loginBody['results'] : (is_array($loginBody) ? $loginBody : []);
        $qrLink = $this->normalizeQrUrl((string) ($results['qr_link'] ?? ''), $cfg['base_url']);
        $qrDuration = max(15, (int) ($results['qr_duration'] ?? 30));

        $conn = WhatsappConnection::query()->create([
            'user_id' => $userId,
            'workspace_id' => $workspaceId !== '' ? $workspaceId : null,
            'device_id' => $deviceId,
            'display_name' => $displayName,
            'status' => 'pending',
            'qr_link' => $qrLink !== '' ? $qrLink : null,
        ]);

        return [
            'connection' => $conn,
            'qr_link' => $qrLink !== '' ? $qrLink : null,
            'qr_duration' => $qrDuration,
        ];
    }

    /**
     * Request a fresh QR code for an existing pending/disconnected WhatsappConnection.
     *
     * @return array{qr_link: string|null, qr_duration: int}
     */
    public function refreshQr(WhatsappConnection $connection): array
    {
        $cfg = $this->resolveConfig();
        $res = $this->httpClient($cfg['username'], $cfg['password'], 20)
            ->get($cfg['base_url'].'/devices/'.urlencode($connection->device_id).'/login');

        if (! $res->successful()) {
            $err = $this->extractError($res->json(), 'Gagal memperbarui QR Code (HTTP '.$res->status().').');
            throw new RuntimeException($err);
        }

        $body = $res->json();
        $results = is_array($body['results'] ?? null) ? $body['results'] : (is_array($body) ? $body : []);
        $qrLink = $this->normalizeQrUrl((string) ($results['qr_link'] ?? ''), $cfg['base_url']);
        $qrDuration = max(15, (int) ($results['qr_duration'] ?? 30));

        $connection->update([
            'qr_link' => $qrLink !== '' ? $qrLink : $connection->qr_link,
        ]);

        return [
            'qr_link' => $qrLink !== '' ? $qrLink : null,
            'qr_duration' => $qrDuration,
        ];
    }

    /**
     * Request a WhatsApp pairing code for a phone number (`POST /devices/{id}/login/code?phone=...`).
     */
    public function requestPairingCode(WhatsappConnection $connection, string $phone): string
    {
        $cleanPhone = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($cleanPhone, '0')) {
            $cleanPhone = '62'.substr($cleanPhone, 1);
        }
        if (strlen($cleanPhone) < 8) {
            throw new RuntimeException('Nomor WhatsApp tidak valid.');
        }

        $cfg = $this->resolveConfig();
        $res = $this->httpClient($cfg['username'], $cfg['password'], 20)
            ->post($cfg['base_url'].'/devices/'.urlencode($connection->device_id).'/login/code?phone='.urlencode($cleanPhone));

        $body = $res->json();
        if (! $res->successful()) {
            throw new RuntimeException($this->extractError($body, 'Gagal meminta kode pairing WhatsApp (HTTP '.$res->status().').'));
        }

        $code = (string) ($body['results']['pair_code'] ?? $body['results']['code'] ?? $body['pair_code'] ?? '');
        if ($code === '') {
            throw new RuntimeException('Server GOWA tidak mengembalikan kode pairing.');
        }

        return $code;
    }

    /**
     * Poll GOWA device status (`GET /devices/{id}/status`) and update local WhatsappConnection.
     */
    public function syncDeviceStatus(WhatsappConnection $connection): WhatsappConnection
    {
        $cfg = $this->resolveConfig();
        $res = $this->httpClient($cfg['username'], $cfg['password'], 12)
            ->get($cfg['base_url'].'/devices/'.urlencode($connection->device_id).'/status');

        if (! $res->successful()) {
            return $connection;
        }

        $body = $res->json();
        $results = is_array($body['results'] ?? null) ? $body['results'] : (is_array($body) ? $body : []);
        $isLoggedIn = (bool) ($results['is_logged_in'] ?? $results['logged_in'] ?? $results['connected'] ?? false);
        $rawState = strtolower((string) ($results['state'] ?? $results['status'] ?? ''));
        if ($rawState === 'connected' || $rawState === 'logged_in' || $rawState === 'online') {
            $isLoggedIn = true;
        }

        $jid = (string) ($results['jid'] ?? $results['phone'] ?? $results['device'] ?? '');
        $phone = $this->extractPhoneFromJid($jid);
        $pushName = trim((string) ($results['name'] ?? $results['push_name'] ?? ''));

        $updates = [];
        if ($isLoggedIn) {
            $updates['status'] = 'active';
            $updates['connected_at'] = $connection->connected_at ?? now();
            $updates['last_error'] = null;
            if ($phone !== '') {
                $updates['phone'] = $phone;
            }
            if ($pushName !== '' && ($connection->display_name === 'WhatsApp' || $connection->display_name === '')) {
                $updates['display_name'] = $pushName;
            }
        } elseif ($connection->status === 'active') {
            $updates['status'] = 'disconnected';
        }

        if ($updates !== []) {
            $connection->update($updates);
        }

        return $connection->fresh();
    }

    /**
     * Logout & remove device from GOWA and delete local record.
     */
    public function disconnectDevice(WhatsappConnection $connection): void
    {
        $cfg = $this->resolveConfig();
        try {
            $this->httpClient($cfg['username'], $cfg['password'], 10)
                ->post($cfg['base_url'].'/devices/'.urlencode($connection->device_id).'/logout');
            $this->httpClient($cfg['username'], $cfg['password'], 10)
                ->delete($cfg['base_url'].'/devices/'.urlencode($connection->device_id));
        } catch (Throwable) {
            // Best-effort remote cleanup; always allow removing local record
        }

        $connection->delete();
    }

    /**
     * Send a text message via GOWA (`POST /send/message` with `X-Device-Id`).
     *
     * @return array{message_id: ?string, raw: array<string, mixed>}
     */
    public function sendTextMessage(WhatsappConnection $connection, string $recipientPhoneOrJid, string $message): array
    {
        $cfg = $this->resolveConfig();
        $phone = str_contains($recipientPhoneOrJid, '@')
            ? $recipientPhoneOrJid
            : preg_replace('/\D+/', '', $recipientPhoneOrJid);

        if ($phone === '' || $phone === null) {
            throw new RuntimeException('Nomor tujuan WhatsApp tidak valid.');
        }

        $res = $this->httpClient($cfg['username'], $cfg['password'], 20)
            ->withHeaders(['X-Device-Id' => $connection->device_id])
            ->post($cfg['base_url'].'/send/message', [
                'phone' => $phone,
                'message' => $message,
            ]);

        $body = $res->json();
        if (! $res->successful()) {
            throw new RuntimeException($this->extractError($body, 'Gagal mengirim pesan WhatsApp (HTTP '.$res->status().').'));
        }

        $results = is_array($body['results'] ?? null) ? $body['results'] : (is_array($body) ? $body : []);
        $messageId = $results['message_id'] ?? $results['id'] ?? $body['message_id'] ?? null;

        return [
            'message_id' => is_string($messageId) && $messageId !== '' ? $messageId : null,
            'raw' => is_array($body) ? $body : [],
        ];
    }

    /**
     * Fetch WhatsApp Newsletters/Channels where this device is ADMIN or OWNER (`GET /user/my/newsletters`).
     *
     * @return array<int, array{id: string, name: string, role: string}>
     */
    public function listAdminNewsletters(WhatsappConnection $connection): array
    {
        $cacheKey = 'gowa_admin_newsletters:'.$connection->id;
        $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (is_array($cached) && $cached !== []) {
            return $cached;
        }

        try {
            $cfg = $this->resolveConfig();
            $res = $this->httpClient($cfg['username'], $cfg['password'], 12)
                ->withHeaders(['X-Device-Id' => $connection->device_id])
                ->get($cfg['base_url'].'/user/my/newsletters');

            if (! $res->successful()) {
                \Illuminate\Support\Facades\Log::warning('GOWA listAdminNewsletters failed', [
                    'device_id' => $connection->device_id,
                    'status' => $res->status(),
                    'body' => $res->body(),
                ]);

                return [];
            }

            $body = $res->json();
            $items = $body['results']['data']
                ?? $body['results']['newsletter']
                ?? $body['results']['newsletters']
                ?? $body['results']
                ?? $body['data']
                ?? [];
            if (! is_array($items)) {
                return [];
            }

            $out = [];
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $jid = trim((string) ($item['id'] ?? $item['jid'] ?? ''));
                if ($jid === '') {
                    continue;
                }
                $role = strtoupper(trim((string) (
                    $item['viewer_metadata']['role']
                    ?? $item['role']
                    ?? ''
                )));
                if ($role !== '' && ! in_array($role, ['ADMIN', 'OWNER'], true)) {
                    continue;
                }
                $name = trim((string) ($item['thread_metadata']['name']['text'] ?? $item['name'] ?? $jid));
                $picUrl = $item['thread_metadata']['picture']['url']
                    ?? $item['thread_metadata']['preview']['url']
                    ?? $item['picture']
                    ?? null;
                if (! is_string($picUrl) || ! filter_var($picUrl, FILTER_VALIDATE_URL)) {
                    $directPath = $item['thread_metadata']['picture']['direct_path']
                        ?? $item['thread_metadata']['preview']['direct_path']
                        ?? null;
                    if (is_string($directPath) && str_starts_with($directPath, '/')) {
                        $picUrl = 'https://mmg.whatsapp.net'.$directPath;
                    } else {
                        $picUrl = $this->getAvatarUrl($connection, $jid);
                    }
                }
                $out[] = [
                    'id' => $jid,
                    'name' => $name !== '' ? $name : $jid,
                    'role' => $role !== '' ? $role : 'ADMIN',
                    'avatar_url' => $picUrl,
                ];
            }

            if ($out !== []) {
                \Illuminate\Support\Facades\Cache::put($cacheKey, $out, now()->addMinutes(10));
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Fetch WhatsApp profile/group avatar URL from GOWA (`GET /user/avatar`), cached for 6 hours.
     */
    public function getAvatarUrl(WhatsappConnection $connection, string $phoneOrJid): ?string
    {
        $target = trim($phoneOrJid);
        if ($target === '') {
            return null;
        }
        if (! str_contains($target, '@')) {
            $digits = preg_replace('/\D+/', '', $target) ?: '';
            if ($digits === '') {
                return null;
            }
            $target = $digits.'@s.whatsapp.net';
        }

        $cacheKey = 'gowa_avatar:'.$connection->id.':'.md5($target);
        $sentinel = \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addHours(6), function () use ($connection, $target): string {
            try {
                $cfg = $this->resolveConfig();
                $res = $this->httpClient($cfg['username'], $cfg['password'], 2)
                    ->withHeaders(['X-Device-Id' => $connection->device_id])
                    ->get($cfg['base_url'].'/user/avatar', ['phone' => $target]);

                if (! $res->successful()) {
                    return '__none__';
                }

                $body = $res->json();
                $url = $body['results']['url'] ?? $body['url'] ?? null;

                return is_string($url) && filter_var($url, FILTER_VALIDATE_URL) ? $url : '__none__';
            } catch (Throwable) {
                return '__none__';
            }
        });

        return $sentinel !== '__none__' && is_string($sentinel) && $sentinel !== '' ? $sentinel : null;
    }

    /**
     * Publish a WhatsApp Status (`status@broadcast`) or Newsletter (`@newsletter`) update via GOWA.
     *
     * @return array{message_id: ?string, raw: array<string, mixed>}
     */
    public function sendStatus(WhatsappConnection $connection, string $caption, ?string $mediaUrl = null, string $targetJid = 'status@broadcast'): array
    {
        return $this->sendStatusWithMedia($connection, $caption, $mediaUrl, null, $targetJid);
    }

    /**
     * Publish a WhatsApp Status or Newsletter using either a public URL, a local file upload, or plain text.
     *
     * @param  array{path:string,filename?:string,mime_type?:string}|null  $localFile
     * @return array{message_id: ?string, raw: array<string, mixed>}
     */
    public function sendStatusWithMedia(
        WhatsappConnection $connection,
        string $caption,
        ?string $mediaUrl = null,
        ?array $localFile = null,
        string $targetJid = 'status@broadcast'
    ): array {
        $cfg = $this->resolveConfig();
        $client = $this->httpClient($cfg['username'], $cfg['password'], 35)
            ->withHeaders(['X-Device-Id' => $connection->device_id]);

        $recipient = trim($targetJid) !== '' ? trim($targetJid) : 'status@broadcast';

        if (is_array($localFile) && ! empty($localFile['path']) && is_file((string) $localFile['path'])) {
            $absPath = (string) $localFile['path'];
            $filename = trim((string) ($localFile['filename'] ?? basename($absPath))) ?: basename($absPath);
            $mime = strtolower(trim((string) ($localFile['mime_type'] ?? '')));
            $lowerName = strtolower($filename);
            $isVideo = str_starts_with($mime, 'video/')
                || str_ends_with($lowerName, '.mp4')
                || str_ends_with($lowerName, '.mov')
                || str_ends_with($lowerName, '.webm');

            $stream = @fopen($absPath, 'rb');
            try {
                $payload = is_resource($stream) ? $stream : (string) @file_get_contents($absPath);
                $res = $client
                    ->attach($isVideo ? 'video' : 'image', $payload, $filename)
                    ->post($cfg['base_url'].($isVideo ? '/send/video' : '/send/image'), [
                        'phone' => $recipient,
                        'caption' => $caption,
                    ]);
            } finally {
                if (is_resource($stream)) {
                    @fclose($stream);
                }
            }
        } elseif ($mediaUrl !== null && trim($mediaUrl) !== '') {
            $lower = strtolower(parse_url($mediaUrl, PHP_URL_PATH) ?: $mediaUrl);
            $isVideo = str_ends_with($lower, '.mp4') || str_ends_with($lower, '.mov') || str_ends_with($lower, '.webm');

            $res = $isVideo
                ? $client->post($cfg['base_url'].'/send/video', [
                    'phone' => $recipient,
                    'caption' => $caption,
                    'video_url' => $mediaUrl,
                ])
                : $client->post($cfg['base_url'].'/send/image', [
                    'phone' => $recipient,
                    'caption' => $caption,
                    'image_url' => $mediaUrl,
                ]);
        } else {
            if (trim($caption) === '') {
                throw new RuntimeException('Konten WhatsApp tidak boleh kosong.');
            }
            $res = $client->post($cfg['base_url'].'/send/message', [
                'phone' => $recipient,
                'message' => $caption,
            ]);
        }

        $body = $res->json();
        if (! $res->successful()) {
            throw new RuntimeException($this->extractError($body, 'Gagal memposting Status WhatsApp (HTTP '.$res->status().').'));
        }

        $results = is_array($body['results'] ?? null) ? $body['results'] : (is_array($body) ? $body : []);
        $messageId = $results['message_id'] ?? $results['id'] ?? $body['message_id'] ?? null;

        return [
            'message_id' => is_string($messageId) && $messageId !== '' ? $messageId : null,
            'raw' => is_array($body) ? $body : [],
        ];
    }

    /**
     * Fetch recent chats from GOWA (`GET /chats` with `X-Device-Id`).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listChats(WhatsappConnection $connection, int $limit = 30): array
    {
        $cfg = $this->resolveConfig();
        $res = $this->httpClient($cfg['username'], $cfg['password'], 15)
            ->withHeaders(['X-Device-Id' => $connection->device_id])
            ->get($cfg['base_url'].'/chats', ['limit' => $limit]);

        if (! $res->successful()) {
            return [];
        }

        $body = $res->json();
        $data = $body['results']['data'] ?? $body['results'] ?? $body['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * Fetch messages for a chat from GOWA (`GET /chat/{jid}/messages` with `X-Device-Id`).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listChatMessages(WhatsappConnection $connection, string $chatJid, int $limit = 30): array
    {
        $cfg = $this->resolveConfig();
        $res = $this->httpClient($cfg['username'], $cfg['password'], 15)
            ->withHeaders(['X-Device-Id' => $connection->device_id])
            ->get($cfg['base_url'].'/chat/'.urlencode($chatJid).'/messages', ['limit' => $limit]);

        if (! $res->successful()) {
            return [];
        }

        $body = $res->json();
        $data = $body['results']['data'] ?? $body['results'] ?? $body['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * List all devices registered on the GOWA server with local link status (Admin only).
     *
     * @return array{ok: bool, message: string, devices: array<int, array<string, mixed>>}
     */
    public function listServerDevices(): array
    {
        $status = $this->checkServerStatus();
        if (! $status['ok']) {
            return [
                'ok' => false,
                'message' => $status['message'],
                'devices' => [],
            ];
        }

        $linkedMap = WhatsappConnection::tableReady()
            ? WhatsappConnection::query()->get()->keyBy('device_id')
            : collect();
        $wsNames = Schema::hasTable('workspaces')
            ? Workspace::query()->pluck('name', 'id')->all()
            : [];

        $devices = [];
        foreach ($status['devices'] as $dev) {
            $devId = trim((string) ($dev['id'] ?? $dev['device_id'] ?? ''));
            if ($devId === '') {
                continue;
            }
            $state = strtolower((string) ($dev['state'] ?? $dev['status'] ?? 'disconnected'));
            $isLoggedIn = in_array($state, ['logged_in', 'connected', 'online'], true);
            $phone = $this->extractPhoneFromJid((string) ($dev['jid'] ?? $dev['phone_number'] ?? $dev['phone'] ?? ''));
            $displayName = trim((string) ($dev['display_name'] ?? $dev['name'] ?? '')) ?: $devId;
            $linked = $linkedMap->get($devId);
            $linkedWsId = $linked?->workspace_id ? (string) $linked->workspace_id : null;
            $linkedWsName = $linkedWsId !== null ? (string) ($wsNames[$linkedWsId] ?? $linkedWsId) : null;

            $devices[] = [
                'device_id' => $devId,
                'display_name' => $displayName,
                'phone' => $phone !== '' ? '+'.$phone : null,
                'state' => $state,
                'is_logged_in' => $isLoggedIn,
                'already_linked' => $linked !== null,
                'linked_workspace_id' => $linkedWsId,
                'linked_workspace_name' => $linkedWsName,
            ];
        }

        return [
            'ok' => true,
            'message' => $status['message'],
            'devices' => $devices,
        ];
    }

    /**
     * Attach an existing GOWA server device to a workspace without creating a new QR session.
     */
    public function attachExistingDevice(string $deviceId, ?int $userId, ?string $workspaceId): WhatsappConnection
    {
        $cleanId = trim($deviceId);
        if ($cleanId === '') {
            throw new RuntimeException('Device ID wajib dipilih.');
        }

        $server = $this->listServerDevices();
        if (! $server['ok']) {
            throw new RuntimeException($server['message']);
        }

        $found = collect($server['devices'])->firstWhere('device_id', $cleanId);
        if (! is_array($found)) {
            throw new RuntimeException("Device \"{$cleanId}\" tidak ditemukan di server GOWA.");
        }

        $wsName = '';
        if ($workspaceId !== null && $workspaceId !== '' && Schema::hasTable('workspaces')) {
            $wsName = trim((string) (Workspace::query()->find($workspaceId)?->name ?? ''));
        }

        $displayName = trim((string) ($found['display_name'] ?? '')) ?: ($wsName !== '' ? $wsName : $cleanId);
        $phone = ltrim((string) ($found['phone'] ?? ''), '+');
        $isLoggedIn = (bool) ($found['is_logged_in'] ?? false);

        return WhatsappConnection::query()->updateOrCreate(
            ['device_id' => $cleanId],
            [
                'user_id' => $userId,
                'workspace_id' => $workspaceId !== '' ? $workspaceId : null,
                'display_name' => $displayName,
                'phone' => $phone !== '' ? $phone : null,
                'status' => $isLoggedIn ? 'active' : 'disconnected',
                'connected_at' => $isLoggedIn ? now() : null,
                'last_error' => null,
            ]
        );
    }

    /**
     * List connected WhatsApp accounts normalized identically to TebarAccountService items.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listNormalizedAccounts(?string $workspaceId = null, ?User $user = null): array
    {
        if (! WhatsappConnection::tableReady()) {
            return [];
        }

        $authUser = $user ?? Auth::user();
        $rows = WhatsappConnection::query()
            ->accessibleBy($authUser, $workspaceId)
            ->where('status', '!=', 'pending')
            ->orderByDesc('connected_at')
            ->orderByDesc('id')
            ->get();

        $cacheKey = 'gowa_norm_accounts:'.md5(($workspaceId ?? '').'|'.($authUser?->id ?? 'guest'));
        $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $platformInfo = $this->client->platformInfo('whatsapp');
        $out = [];

        foreach ($rows as $conn) {
            $isActive = $conn->status === 'active';
            $displayName = trim((string) $conn->display_name) ?: 'WhatsApp';
            $username = $conn->phone ? '+'.ltrim((string) $conn->phone, '+') : $conn->device_id;
            $fallbackAvatar = $this->client->buildFallbackAvatar($displayName, 'whatsapp');
            $avatarUrl = ($isActive && $conn->phone)
                ? ($this->getAvatarUrl($conn, (string) $conn->phone) ?: $fallbackAvatar)
                : $fallbackAvatar;

            $connectedIso = optional($conn->connected_at ?? $conn->created_at)?->toIso8601String() ?? '';
            [$connectedFormatted, $connectedRelative, $connectedTs] = $this->client->formatWib($connectedIso);

            $out[] = [
                'id' => $conn->syntheticAccountId(),
                'profile_id' => (string) ($conn->workspace_id ?? ''),
                'provider' => 'gowa_whatsapp',
                'wa_connection_id' => (int) $conn->id,
                'device_id' => $conn->device_id,
                'display_name' => $displayName,
                'username' => $username,
                'avatar_url' => $avatarUrl,
                'fallback_avatar' => $fallbackAvatar,
                'platform' => 'whatsapp',
                'platform_label' => $platformInfo['label'],
                'platform_css' => $platformInfo['css'],
                'connected_at' => $connectedIso,
                'connected_at_formatted' => $connectedFormatted,
                'connected_at_relative' => $connectedRelative,
                'connected_ts' => $connectedTs,
                'status' => $isActive ? 'active' : 'expired',
                'raw_status' => $conn->status,
                'status_label' => $isActive ? 'Terhubung' : 'Terputus',
                'badge_class' => $isActive ? 'connected' : ($conn->last_error ? 'danger' : 'warning'),
                'square_class' => $isActive ? 'ok' : 'warn',
                'status_order' => $isActive ? 1 : 2,
                'plan_suspended' => false,
                'expired_reason' => $conn->last_error,
                'permission_issues_count' => 0,
                'followers_count' => null,
            ];
        }

        if (\App\Models\WhatsappNewsletter::tableReady()) {
            $newsletters = \App\Models\WhatsappNewsletter::query()
                ->accessibleBy($authUser, $workspaceId)
                ->with('connection')
                ->orderBy('name')
                ->get();

            foreach ($newsletters as $nl) {
                $conn = $nl->connection;
                if (! $conn || $conn->status !== 'active') {
                    continue;
                }
                $deviceName = trim((string) $conn->display_name) ?: 'WhatsApp';
                $fallbackAvatar = $this->client->buildFallbackAvatar($nl->name, 'whatsapp');
                $avatarUrl = $nl->avatar_url ?: ($this->getAvatarUrl($conn, $nl->newsletter_jid) ?: $fallbackAvatar);
                $connectedIso = optional($nl->created_at)?->toIso8601String() ?? '';
                [$connectedFormatted, $connectedRelative, $connectedTs] = $this->client->formatWib($connectedIso);

                $out[] = [
                    'id' => 'wa_nl:'.$conn->id.':'.$nl->newsletter_jid,
                    'wa_newsletter_id' => (int) $nl->id,
                    'profile_id' => (string) ($nl->workspace_id ?? ''),
                    'provider' => 'gowa_whatsapp_newsletter',
                    'wa_connection_id' => (int) $conn->id,
                    'device_id' => $conn->device_id,
                    'display_name' => $nl->name,
                    'username' => 'Newsletter · '.$deviceName,
                    'avatar_url' => $avatarUrl,
                    'fallback_avatar' => $fallbackAvatar,
                    'platform' => 'whatsapp',
                    'platform_label' => 'WA Newsletter',
                    'platform_css' => $platformInfo['css'],
                    'connected_at' => $connectedIso,
                    'connected_at_formatted' => $connectedFormatted,
                    'connected_at_relative' => $connectedRelative,
                    'connected_ts' => $connectedTs,
                    'status' => 'active',
                    'raw_status' => 'active',
                    'status_label' => 'Terhubung',
                    'badge_class' => 'connected',
                    'square_class' => 'ok',
                    'status_order' => 1,
                    'plan_suspended' => false,
                    'expired_reason' => null,
                    'permission_issues_count' => 0,
                    'followers_count' => null,
                ];
            }
        }

        \Illuminate\Support\Facades\Cache::put($cacheKey, $out, now()->addSeconds(60));

        return $out;
    }

    private function httpClient(string $username, string $password, int $timeout = 15): PendingRequest
    {
        $req = Http::timeout($timeout)->acceptJson();
        if ($username !== '' || $password !== '') {
            $req = $req->withBasicAuth($username, $password);
        }

        return $req;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extractDeviceList(mixed $body): array
    {
        if (! is_array($body)) {
            return [];
        }

        $list = $body['results']['data']
            ?? $body['results']['devices']
            ?? $body['results']
            ?? $body['data']
            ?? $body;

        if (! is_array($list) || ! array_is_list($list)) {
            return [];
        }

        return array_values(array_filter($list, 'is_array'));
    }

    private function normalizeQrUrl(string $raw, string $baseUrl): string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return '';
        }
        if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://') || str_starts_with($clean, 'data:')) {
            return $clean;
        }

        return $baseUrl.'/'.ltrim($clean, '/');
    }

    private function extractPhoneFromJid(string $jid): string
    {
        $beforeAt = explode('@', $jid)[0] ?? '';
        $beforeColon = explode(':', $beforeAt)[0] ?? '';

        return preg_replace('/\D+/', '', $beforeColon) ?? '';
    }

    private function extractError(mixed $body, string $fallback): string
    {
        if (! is_array($body)) {
            return $fallback;
        }

        return (string) ($body['message'] ?? $body['error'] ?? $body['code'] ?? $fallback);
    }
}
