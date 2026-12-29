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
            'activeNav' => 'claude-media',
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

                return $ok(['tools' => [[
                    'name' => 'simpan_foto',
                    'description' => 'Simpan satu gambar dari sesi chat Claude/AI ke halaman Terima Foto & Galeri TEBAR.',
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
                ]]]);

            case 'tools/call':
                $args = (array) $request->input('params.arguments', []);
                Log::info('mcp simpan_foto', ['args' => $args]);

                $url = data_get($args, 'image.download_url');
                if (! is_string($url) || ! str_starts_with($url, 'https://')) {
                    return $text('Tidak ada download_url HTTPS yang valid. Diterima: '.json_encode($args), true);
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
                $info = $res->successful() && strlen($body) <= 20 * 1024 * 1024 && function_exists('getimagesizefromstring')
                    ? @getimagesizefromstring($body)
                    : false;
                $mime = is_array($info) ? ($info['mime'] ?? '') : '';
                $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;
                if (! $ext) {
                    return $text('Gagal unduh atau bukan gambar PNG/JPG/WEBP (HTTP '.$res->status().').', true);
                }

                $uuid = (string) Str::uuid();
                $path = 'mcp-test/'.$uuid.'.'.$ext;
                Storage::disk('local')->put($path, $body);

                $rawFileName = trim((string) (data_get($args, 'image.file_name') ?? ''));
                $captionText = trim((string) data_get($args, 'caption', ''));
                $displayName = $captionText !== ''
                    ? Str::limit($captionText, 90, '').'.'.$ext
                    : ($rawFileName !== '' ? basename($rawFileName) : 'claude-'.$uuid.'.'.$ext);

                $fileId = trim((string) (data_get($args, 'image.file_id') ?? '')) ?: $uuid;

                $asset = MediaAsset::recordAsset([
                    'asset_id' => $fileId,
                    'stored_file' => basename($path),
                    'disk_path' => $path,
                    'original_name' => $rawFileName !== '' ? basename($rawFileName) : basename($path),
                    'renamed_name' => $displayName,
                    'mime_type' => $mime,
                    'file_size' => strlen($body),
                    'width' => $info[0] ?? null,
                    'height' => $info[1] ?? null,
                    'source_type' => 'claude_mcp',
                ], $body);

                $assetNote = $asset ? ' | ID Galeri #'.$asset->id : '';

                return $text("Tersimpan: {$path} ({$info[0]}x{$info[1]}{$assetNote})");
        }

        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => ['code' => -32601, 'message' => 'Method not found'],
        ]);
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
