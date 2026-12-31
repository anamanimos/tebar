<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TebarMcpPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const MCP_SECRET = 'test-secret-mcp-key-987654321';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.mcp.key' => self::MCP_SECRET]);
        config(['services.tebar.api_key' => null]);
    }

    public function test_invalid_key_returns_404_and_notification_returns_202(): void
    {
        $this->postJson('/api/mcp/wrong-key', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'ping',
        ])->assertNotFound();

        $this->postJson('/api/mcp/'.self::MCP_SECRET, [
            'jsonrpc' => '2.0',
            'method' => 'notifications/initialized',
        ])->assertStatus(202);
    }

    public function test_mcp_protocol_handshake_tools_list_and_unknown_method(): void
    {
        $this->postJson('/api/mcp/'.self::MCP_SECRET, [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-06-18'],
        ])->assertOk()
            ->assertJsonPath('jsonrpc', '2.0')
            ->assertJsonPath('id', 1)
            ->assertJsonPath('result.protocolVersion', '2025-06-18')
            ->assertJsonPath('result.serverInfo.name', 'tebar-claude-media');

        $this->postJson('/api/mcp/'.self::MCP_SECRET, [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'ping',
        ])->assertOk()
            ->assertJsonPath('id', 2);

        $this->postJson('/api/mcp/'.self::MCP_SECRET, [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/list',
        ])->assertOk()
            ->assertJsonPath('result.tools.0.name', 'simpan_foto')
            ->assertJsonPath('result.tools.0._meta.openai/fileParams.0', 'image')
            ->assertJsonPath('result.tools.1.name', 'buat_link_upload')
            ->assertJsonPath('result.tools.2.name', 'simpan_foto_base64');

        $this->postJson('/api/mcp/'.self::MCP_SECRET, [
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/nonexistent',
        ])->assertOk()
            ->assertJsonPath('error.code', -32601);
    }

    public function test_simpan_foto_rejects_non_https_and_private_ip_and_stores_valid_png(): void
    {
        Storage::fake('local');

        // 1. Reject HTTP (non-HTTPS)
        $this->postJson('/api/mcp/'.self::MCP_SECRET, [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => [
                'name' => 'simpan_foto',
                'arguments' => [
                    'image' => [
                        'download_url' => 'http://93.184.216.34/photo.png',
                        'file_id' => 'file_http',
                    ],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.isError', true);

        // 2. Reject loopback / private IP (SSRF protection)
        $this->postJson('/api/mcp/'.self::MCP_SECRET, [
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'tools/call',
            'params' => [
                'name' => 'simpan_foto',
                'arguments' => [
                    'image' => [
                        'download_url' => 'https://127.0.0.1/secret.png',
                        'file_id' => 'file_ssrf',
                    ],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.isError', true)
            ->assertJsonPath('result.content.0.text', 'Host ditolak.');

        // 3. Valid 1x1 PNG downloaded from public IP URL
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');

        Http::fake([
            'https://93.184.216.34/*' => Http::response($pngBytes, 200, ['Content-Type' => 'image/png']),
        ]);

        $res = $this->postJson('/api/mcp/'.self::MCP_SECRET, [
            'jsonrpc' => '2.0',
            'id' => 12,
            'method' => 'tools/call',
            'params' => [
                'name' => 'simpan_foto',
                'arguments' => [
                    'image' => [
                        'download_url' => 'https://93.184.216.34/claude-render.png',
                        'file_id' => 'file_abc123',
                        'mime_type' => 'image/png',
                        'file_name' => 'seragam-promo.png',
                    ],
                    'caption' => 'Promo Seragam SD',
                ],
            ],
        ]);

        $res->assertOk()
            ->assertJsonPath('result.isError', false);

        $this->assertStringContainsString('Tersimpan: mcp-test/', (string) $res->json('result.content.0.text'));

        $asset = MediaAsset::query()->where('source_type', 'claude_mcp')->first();
        $this->assertNotNull($asset);
        $this->assertSame('Promo Seragam SD.png', $asset->renamed_name);
        $this->assertSame('image/png', $asset->mime_type);
        $this->assertSame(1, (int) $asset->width);
        $this->assertSame(1, (int) $asset->height);
        Storage::disk('local')->assertExists($asset->disk_path);
    }

    public function test_claude_media_page_regenerate_key_and_post_create_prefill(): void
    {
        Storage::fake('local');
        config(['services.mcp.key' => null]);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Workspace::query()->create([
            'id' => 'ws-mcp-1',
            'name' => 'Seragam Malang',
            'owner_id' => $admin->id,
        ]);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        $asset = MediaAsset::recordAsset([
            'asset_id' => 'file_ui_1',
            'stored_file' => 'demo-claude.png',
            'disk_path' => 'mcp-test/demo-claude.png',
            'original_name' => 'demo-claude.png',
            'renamed_name' => 'Desain Banner Claude.png',
            'mime_type' => 'image/png',
            'file_size' => strlen($pngBytes),
            'width' => 1,
            'height' => 1,
            'source_type' => 'claude_mcp',
        ], $pngBytes);
        Storage::disk('local')->put('mcp-test/demo-claude.png', $pngBytes);

        $this->actingAs($admin);
        $this->session(['tebar_profile_id' => 'ws-mcp-1']);

        // 1. Admin page renders at both /admin/claude-media and /claude-media and auto-creates DB mcp.key
        $this->get('/admin/claude-media')
            ->assertOk()
            ->assertSee('Terima Gambar Claude (MCP)')
            ->assertSee('Desain Banner Claude.png')
            ->assertSee('/api/mcp/');

        $this->get('/claude-media')
            ->assertOk()
            ->assertSee('Terima Gambar Claude (MCP)');

        // Non-admin user receives 403 Forbidden
        $normalUser = User::factory()->create(['role' => User::ROLE_USER]);
        $this->actingAs($normalUser)->get('/admin/claude-media')->assertForbidden();
        $this->actingAs($normalUser)->get('/claude-media')->assertForbidden();

        // Restore admin session for remaining assertions
        $this->actingAs($admin);
        $this->session(['tebar_profile_id' => 'ws-mcp-1']);

        $firstKey = Setting::getValue('mcp.key', '', 0);
        $this->assertNotEmpty($firstKey);

        // 2. Admin can regenerate DB key
        $regen = $this->postJson('/api/claude-media/regenerate-key')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $secondKey = $regen->json('mcp_key');
        $this->assertNotEmpty($secondKey);
        $this->assertNotSame($firstKey, $secondKey);

        // 3. New key authenticates MCP endpoint
        $this->postJson('/api/mcp/'.$secondKey, [
            'jsonrpc' => '2.0',
            'id' => 99,
            'method' => 'ping',
        ])->assertOk();

        // 4. /posts/create?media_asset_id={id} prefills uploaded_media
        $this->get('/posts/create?media_asset_id='.$asset->id)
            ->assertOk()
            ->assertSee('Desain Banner Claude.png');
    }

    public function test_buat_link_upload_creates_one_time_url_and_accepts_multipart_and_raw_uploads(): void
    {
        Storage::fake('local');

        $res = $this->postJson('/api/mcp/'.self::MCP_SECRET, [
            'jsonrpc' => '2.0',
            'id' => 201,
            'method' => 'tools/call',
            'params' => [
                'name' => 'buat_link_upload',
                'arguments' => [
                    'file_name' => 'kotak-oranye.png',
                    'caption' => 'Uji Gambar Claude Curl',
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.isError', false);

        $text = (string) $res->json('result.content.0.text');
        $this->assertMatchesRegularExpression('#/api/mcp/upload/([A-Za-z0-9]{40})#', $text);
        preg_match('#(/api/mcp/upload/[A-Za-z0-9]{40})#', $text, $m);
        $uploadPath = $m[1];

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        $tmpFile = UploadedFile::fake()->createWithContent('kotak-oranye.png', $pngBytes);

        // 1. Multipart upload succeeds with 201
        $up = $this->post($uploadPath, ['file' => $tmpFile])
            ->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('width', 1)
            ->assertJsonPath('height', 1);

        $assetId = (int) $up->json('id');
        $asset = MediaAsset::query()->findOrFail($assetId);
        $this->assertSame('claude_mcp', $asset->source_type);
        $this->assertSame('Uji Gambar Claude Curl.png', $asset->renamed_name);
        Storage::disk('local')->assertExists($asset->disk_path);

        // 2. Reusing the same one-time URL returns 410 Gone
        $this->post($uploadPath, ['file' => UploadedFile::fake()->createWithContent('retry.png', $pngBytes)])
            ->assertStatus(410);

        // 3. Generate second ticket and verify raw PUT body upload
        $res2 = $this->postJson('/api/mcp/'.self::MCP_SECRET, [
            'jsonrpc' => '2.0',
            'id' => 202,
            'method' => 'tools/call',
            'params' => [
                'name' => 'buat_link_upload',
                'arguments' => ['file_name' => 'raw-upload.png'],
            ],
        ])->assertOk();
        preg_match('#(/api/mcp/upload/[A-Za-z0-9]{40})#', (string) $res2->json('result.content.0.text'), $m2);

        $this->call('PUT', $m2[1], [], [], [], ['CONTENT_TYPE' => 'application/octet-stream'], $pngBytes)
            ->assertStatus(201)
            ->assertJsonPath('ok', true);
    }

    public function test_simpan_foto_base64_and_data_uri_work_without_curl(): void
    {
        Storage::fake('local');

        $b64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

        // 1. Dedicated simpan_foto_base64 tool
        $res1 = $this->postJson('/api/mcp/'.self::MCP_SECRET, [
            'jsonrpc' => '2.0',
            'id' => 301,
            'method' => 'tools/call',
            'params' => [
                'name' => 'simpan_foto_base64',
                'arguments' => [
                    'image_base64' => 'data:image/png;base64,'.$b64,
                    'file_name' => 'tes-upload-tebar.png',
                    'caption' => 'Tes Langsung Base64',
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.isError', false);

        $this->assertStringContainsString('Tersimpan: mcp-test/', (string) $res1->json('result.content.0.text'));
        $this->assertDatabaseHas('media_assets', [
            'source_type' => 'claude_mcp',
            'renamed_name' => 'Tes Langsung Base64.png',
        ]);

        // 2. simpan_foto also accepts data URI in download_url
        $res2 = $this->postJson('/api/mcp/'.self::MCP_SECRET, [
            'jsonrpc' => '2.0',
            'id' => 302,
            'method' => 'tools/call',
            'params' => [
                'name' => 'simpan_foto',
                'arguments' => [
                    'image' => [
                        'download_url' => 'data:image/png;base64,'.$b64,
                        'file_id' => 'file_data_uri',
                        'file_name' => 'kotak-oranye.png',
                    ],
                    'caption' => 'Via Data URI',
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.isError', false);

        $this->assertStringContainsString('Tersimpan: mcp-test/', (string) $res2->json('result.content.0.text'));
        $this->assertDatabaseHas('media_assets', [
            'source_type' => 'claude_mcp',
            'renamed_name' => 'Via Data URI.png',
        ]);
    }
}
