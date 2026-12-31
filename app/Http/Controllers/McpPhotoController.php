<?php

namespace App\Http\Controllers;

use App\Models\IdeaColumn;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Services\TebarAccountService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class McpPhotoController extends Controller
{
    public function __construct(
        private readonly TebarAccountService $accountService,
        private readonly WorkspaceContextResolver $workspaceResolver,
    ) {}

    /**
     * Dedicated page to inspect & use photos received from Claude / ChatGPT MCP sessions.
     */
    public function index(Request $request): View
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');
        $payload = $this->accountService->listAccounts(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
            false
        );

        $mcpKey = $this->resolveOrCreateMcpKey();
        $connectorUrl = $mcpKey !== '' ? url('/api/mcp/'.$mcpKey) : '';
        $assets = $this->listReceivedAssets();

        $user = $request->user();
        $wsId = trim((string) $this->workspaceResolver->activeWorkspaceId($request, $user));
        $ideaColumns = IdeaColumn::tableReady()
            ? IdeaColumn::ensureDefaults($user, $wsId !== '' ? $wsId : null)
            : collect();

        return view('claude-media.index', [
            'activeNav' => 'admin.claude-media',
            'payload' => $payload,
            'mcpKey' => $mcpKey,
            'isEnvKey' => trim((string) config('services.mcp.key')) !== '',
            'connectorUrl' => $connectorUrl,
            'assets' => $assets,
            'ideaColumns' => $ideaColumns,
        ]);
    }

    /**
     * JSON listing endpoint for live refresh on /claude-media.
     */
    public function listJson(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'assets' => $this->listReceivedAssets()->map(fn (MediaAsset $a) => $this->serializeAsset($a))->values()->all(),
        ]);
    }

    /**
     * Regenerate the DB-stored MCP key (Admin only, when MCP_KEY is not locked by .env).
     */
    public function regenerateKey(Request $request): JsonResponse
    {
        if (! $request->user()?->isAdmin()) {
            return response()->json(['ok' => false, 'message' => 'Hanya Administrator yang dapat mereset MCP Key.'], 403);
        }

        if (trim((string) config('services.mcp.key')) !== '') {
            return response()->json([
                'ok' => false,
                'message' => 'MCP_KEY sedang dikunci melalui file .env server. Ubah langsung di .env jika ingin menggantinya.',
            ], 422);
        }

        $newKey = 'mcp_'.Str::random(36);
        if (Schema::hasTable('settings')) {
            Setting::setMany(['mcp.key' => $newKey], 0);
        }

        return response()->json([
            'ok' => true,
            'mcp_key' => $newKey,
            'connector_url' => url('/api/mcp/'.$newKey),
            'message' => 'MCP Key baru berhasil dibuat. Perbarui URL Connector di Claude Anda.',
        ]);
    }

    /**
     * MCP JSON-RPC 2.0 endpoint (`POST /api/mcp/{key}`) compatible with Claude & ChatGPT Custom Connectors.
     */
    public function handleMcp(Request $request, string $key): JsonResponse|HttpResponse
    {
        $secret = $this->resolveMcpKey();
        abort_unless($secret !== '' && hash_equals($secret, $key), 404);

        $id = $request->input('id');
        if ($id === null) {
            return response('', 202); // Notification
        }

        $ok = fn ($result) => response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
        $text = fn (string $t, bool $error = false) => $ok([
            'content' => [['type' => 'text', 'text' => $t]],
            'isError' => $error,
        ]);

        switch ($request->input('method')) {
            case 'initialize':
                return $ok([
                    'protocolVersion' => $request->input('params.protocolVersion', '2025-06-18'),
                    'capabilities' => ['tools' => (object) []],
                    'serverInfo' => ['name' => 'tebar-claude-media', 'version' => '1.0.0'],
                ]);

            case 'ping':
                return $ok((object) []);

            case 'tools/list':
                $string = ['type' => 'string'];

                return $ok(['tools' => [
                    [
                        'name' => 'simpan_foto',
                        'description' => 'Simpan satu gambar lewat download_url HTTPS dari sesi chat AI ke halaman Claude MCP & Galeri TEBAR.',
                        'inputSchema' => [
                            'type' => 'object',
                            'properties' => [
                                'image' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'download_url' => $string,
                                        'file_id' => $string,
                                        'mime_type' => $string,
                                        'file_name' => $string,
                                    ],
                                    'required' => ['download_url', 'file_id'],
                                    'additionalProperties' => false,
                                ],
                                'caption' => $string,
                            ],
                            'required' => ['image'],
                        ],
                        '_meta' => ['openai/fileParams' => ['image']],
                    ],
                    [
                        'name' => 'buat_link_upload',
                        'description' => 'Buat URL HTTPS upload sekali pakai (berlaku 10 menit) agar Claude bisa mengunggah file gambar langsung via curl (multipart form field "file" atau raw PUT/POST binary) ke TEBAR.',
                        'inputSchema' => [
                            'type' => 'object',
                            'properties' => [
                                'file_name' => ['type' => 'string', 'description' => 'Nama file gambar (opsional).'],
                                'caption' => ['type' => 'string', 'description' => 'Caption atau judul gambar (opsional).'],
                            ],
                            'additionalProperties' => false,
                        ],
                    ],
                    [
                        'name' => 'simpan_foto_base64',
                        'description' => 'Simpan satu gambar langsung lewat protokol MCP menggunakan string base64 atau data URI (cocok dipakai jika curl di container Claude tidak bisa resolve host / domain belum masuk allowlist).',
                        'inputSchema' => [
                            'type' => 'object',
                            'properties' => [
                                'image_base64' => ['type' => 'string', 'description' => 'String base64 murni atau data URI (data:image/png;base64,...).'],
                                'file_name' => ['type' => 'string', 'description' => 'Nama file gambar (opsional).'],
                                'caption' => ['type' => 'string', 'description' => 'Caption atau judul gambar (opsional).'],
                            ],
                            'required' => ['image_base64'],
                            'additionalProperties' => false,
                        ],
                    ],
                ]]);

            case 'tools/call':
                $toolName = (string) $request->input('params.name', 'simpan_foto');
                $args = (array) $request->input('params.arguments', []);
                Log::info('mcp tool call', ['tool' => $toolName, 'arg_keys' => array_keys($args)]);

                if ($toolName === 'buat_link_upload') {
                    $token = Str::random(40);
                    Cache::put('mcp_upload_ticket:'.$token, [
                        'file_name' => trim((string) data_get($args, 'file_name', '')),
                        'caption' => trim((string) data_get($args, 'caption', '')),
                        'created_at' => now()->toIso8601String(),
                    ], now()->addMinutes(10));

                    $uploadUrl = route('api.mcp.upload', ['token' => $token]);

                    return $text(
                        "Link upload sekali pakai siap (berlaku 10 menit):\n"
                        ."URL: {$uploadUrl}\n"
                        ."Contoh curl: curl -fsS -F \"file=@gambar.png\" \"{$uploadUrl}\""
                    );
                }

                if ($toolName === 'simpan_foto_base64') {
                    $rawB64 = (string) (data_get($args, 'image_base64') ?? data_get($args, 'data_url') ?? '');
                    $decoded = $this->decodeBase64ImagePayload($rawB64);
                    if ($decoded === null) {
                        return $text('Data base64 atau data URI tidak valid.', true);
                    }

                    $saved = $this->storeMcpImageBytes(
                        $decoded,
                        trim((string) data_get($args, 'file_name', '')),
                        trim((string) data_get($args, 'caption', '')),
                        ''
                    );

                    if (! $saved['ok']) {
                        return $text($saved['error'], true);
                    }

                    $assetNote = $saved['asset'] ? ' | ID Galeri #'.$saved['asset']->id : '';

                    return $text("Tersimpan: {$saved['path']} ({$saved['width']}x{$saved['height']}{$assetNote})");
                }

                if ($toolName !== 'simpan_foto') {
                    return $text('Tool tidak dikenal: '.$toolName, true);
                }

                $url = data_get($args, 'image.download_url');
                if (is_string($url) && str_starts_with($url, 'data:image/')) {
                    $decoded = $this->decodeBase64ImagePayload($url);
                    if ($decoded === null) {
                        return $text('Data URI gambar tidak valid.', true);
                    }

                    $saved = $this->storeMcpImageBytes(
                        $decoded,
                        trim((string) (data_get($args, 'image.file_name') ?? '')),
                        trim((string) data_get($args, 'caption', '')),
                        trim((string) (data_get($args, 'image.file_id') ?? ''))
                    );

                    if (! $saved['ok']) {
                        return $text($saved['error'], true);
                    }

                    $assetNote = $saved['asset'] ? ' | ID Galeri #'.$saved['asset']->id : '';

                    return $text("Tersimpan: {$saved['path']} ({$saved['width']}x{$saved['height']}{$assetNote})");
                }

                if (! is_string($url) || ! str_starts_with($url, 'https://')) {
                    return $text('Tidak ada download_url HTTPS atau data URI yang valid. Untuk Claude, gunakan tool simpan_foto_base64 atau buat_link_upload.', true);
                }

                // SSRF guard: block private / reserved IP ranges
                $host = (string) parse_url($url, PHP_URL_HOST);
                $ips = $host !== '' ? (@gethostbynamel($host) ?: []) : [];
                $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
                foreach ($ips as $ip) {
                    if (! filter_var($ip, FILTER_VALIDATE_IP, $flags)) {
                        return $text('Host ditolak.', true);
                    }
                }
                if (! $ips) {
                    return $text('Host tidak ditemukan.', true);
                }

                try {
                    $res = Http::withOptions(['allow_redirects' => false])->timeout(30)->get($url);
                } catch (Throwable $e) {
                    return $text('Gagal mengunduh gambar: '.$e->getMessage(), true);
                }

                $body = $res->body();
                if (! $res->successful()) {
                    return $text('Gagal unduh atau bukan gambar PNG/JPG/WEBP (HTTP '.$res->status().').', true);
                }

                $saved = $this->storeMcpImageBytes(
                    $body,
                    trim((string) (data_get($args, 'image.file_name') ?? '')),
                    trim((string) data_get($args, 'caption', '')),
                    trim((string) (data_get($args, 'image.file_id') ?? ''))
                );

                if (! $saved['ok']) {
                    return $text($saved['error'], true);
                }

                $assetNote = $saved['asset'] ? ' | ID Galeri #'.$saved['asset']->id : '';

                return $text("Tersimpan: {$saved['path']} ({$saved['width']}x{$saved['height']}{$assetNote})");
        }

        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => ['code' => -32601, 'message' => 'Method not found'],
        ]);
    }

    /**
     * One-time signed ticket upload endpoint created by MCP tool buat_link_upload.
     */
    public function handleOneTimeUpload(Request $request, string $token): JsonResponse
    {
        if (! preg_match('/^[A-Za-z0-9]{20,80}$/', $token)) {
            return response()->json(['ok' => false, 'message' => 'Token upload tidak valid.'], 404);
        }

        $ticket = Cache::pull('mcp_upload_ticket:'.$token);
        if (! is_array($ticket)) {
            return response()->json([
                'ok' => false,
                'message' => 'Link upload tidak ditemukan, sudah kedaluwarsa, atau sudah terpakai.',
            ], 410);
        }

        $uploaded = $request->file('file') ?? $request->file('image');
        $body = '';
        $uploadedName = '';

        if ($uploaded instanceof UploadedFile) {
            if (! $uploaded->isValid()) {
                return response()->json(['ok' => false, 'message' => 'File upload rusak atau tidak lengkap.'], 422);
            }
            $body = (string) @file_get_contents($uploaded->getRealPath());
            $uploadedName = (string) $uploaded->getClientOriginalName();
        } else {
            $body = (string) $request->getContent();
        }

        if ($body === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Body gambar kosong. Kirim via multipart field "file" atau raw body.',
            ], 422);
        }

        $rawFileName = trim((string) ($uploadedName !== '' ? $uploadedName : ($ticket['file_name'] ?? '')));
        $captionText = trim((string) ($request->input('caption') ?: ($ticket['caption'] ?? '')));

        $saved = $this->storeMcpImageBytes($body, $rawFileName, $captionText, '');
        if (! $saved['ok']) {
            return response()->json(['ok' => false, 'message' => $saved['error']], 422);
        }

        $asset = $saved['asset'];
        $assetNote = $asset ? ' | ID Galeri #'.$asset->id : '';

        return response()->json([
            'ok' => true,
            'id' => $asset?->id,
            'path' => $saved['path'],
            'width' => $saved['width'],
            'height' => $saved['height'],
            'mime_type' => $saved['mime'],
            'preview_url' => $asset ? route('gallery.preview', $asset) : null,
            'message' => "Tersimpan: {$saved['path']} ({$saved['width']}x{$saved['height']}{$assetNote})",
        ], 201);
    }

    private function decodeBase64ImagePayload(string $raw): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^data:image\/[a-zA-Z0-9+.-]+;base64,(.+)$/s', $trimmed, $m)) {
            $trimmed = $m[1];
        }

        $clean = preg_replace('/\s+/', '', $trimmed);
        if (! is_string($clean) || $clean === '') {
            return null;
        }

        $decoded = base64_decode($clean, true);

        return is_string($decoded) && $decoded !== '' ? $decoded : null;
    }

    /**
     * Validate PNG/JPEG/WEBP bytes (<= 20 MB), store onto local disk & record MediaAsset.
     *
     * @return array{ok:bool, error?:string, path?:string, mime?:string, width?:int, height?:int, asset?:?MediaAsset}
     */
    private function storeMcpImageBytes(string $body, string $rawFileName, string $captionText, string $fileId): array
    {
        if (strlen($body) > 20 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Ukuran gambar melebihi batas maksimum 20 MB.'];
        }

        $info = function_exists('getimagesizefromstring') ? @getimagesizefromstring($body) : false;
        $mime = is_array($info) ? ($info['mime'] ?? '') : '';
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;

        if (! $ext || ! is_array($info)) {
            return ['ok' => false, 'error' => 'File bukan gambar PNG/JPG/WEBP yang valid.'];
        }

        $uuid = (string) Str::uuid();
        $path = 'mcp-test/'.$uuid.'.'.$ext;
        Storage::disk('local')->put($path, $body);

        $safeOrig = $rawFileName !== '' ? basename($rawFileName) : basename($path);
        $displayName = $captionText !== ''
            ? Str::limit($captionText, 90, '').'.'.$ext
            : ($rawFileName !== '' ? $safeOrig : 'claude-'.$uuid.'.'.$ext);

        $asset = MediaAsset::recordAsset([
            'asset_id' => $fileId !== '' ? $fileId : $uuid,
            'stored_file' => basename($path),
            'disk_path' => $path,
            'original_name' => $safeOrig,
            'renamed_name' => $displayName,
            'mime_type' => $mime,
            'file_size' => strlen($body),
            'width' => $info[0] ?? null,
            'height' => $info[1] ?? null,
            'source_type' => 'claude_mcp',
        ], $body);

        return [
            'ok' => true,
            'path' => $path,
            'mime' => $mime,
            'width' => (int) ($info[0] ?? 0),
            'height' => (int) ($info[1] ?? 0),
            'asset' => $asset,
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int, MediaAsset>
     */
    private function listReceivedAssets()
    {
        if (! Schema::hasTable('media_assets')) {
            return collect();
        }

        return MediaAsset::query()
            ->where('source_type', 'claude_mcp')
            ->latest('id')
            ->limit(120)
            ->get()
            ->filter(fn (MediaAsset $a) => is_string($a->disk_path) && $a->disk_path !== '' && Storage::disk('local')->exists($a->disk_path))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeAsset(MediaAsset $a): array
    {
        $bytes = (int) ($a->file_size ?? 0);
        $sizeLabel = $bytes >= 1048576
            ? number_format($bytes / 1048576, 1).' MB'
            : max(1, (int) round($bytes / 1024)).' KB';

        return [
            'id' => (int) $a->id,
            'name' => (string) ($a->renamed_name ?: ($a->original_name ?: $a->stored_file)),
            'mime_type' => (string) ($a->mime_type ?: 'image/png'),
            'width' => $a->width,
            'height' => $a->height,
            'size_label' => $sizeLabel,
            'preview_url' => route('gallery.preview', $a),
            'create_post_url' => route('posts.create', ['media_asset_id' => $a->id]),
            'created_wib' => $a->created_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB',
        ];
    }

    private function resolveMcpKey(): string
    {
        $envKey = trim((string) config('services.mcp.key'));
        if ($envKey !== '') {
            return $envKey;
        }

        if (Schema::hasTable('settings')) {
            return trim((string) Setting::getValue('mcp.key', '', 0));
        }

        return '';
    }

    private function resolveOrCreateMcpKey(): string
    {
        $key = $this->resolveMcpKey();
        if ($key !== '') {
            return $key;
        }

        if (! Schema::hasTable('settings')) {
            return '';
        }

        $generated = 'mcp_'.Str::random(36);
        Setting::setMany(['mcp.key' => $generated], 0);

        return $generated;
    }
}
