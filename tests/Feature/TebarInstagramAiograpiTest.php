<?php

namespace Tests\Feature;

use App\Models\InstagramConnection;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TebarInstagramAiograpiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_admin_can_configure_and_test_aiograpi_server(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Http::fake([
            'https://aiograpi.nams.my.id/api/session/list' => Http::response([
                'sessions' => ['default', 'ig_seragam'],
                'loaded' => ['default'],
            ], 200),
        ]);

        $this->get('/admin/instagram')
            ->assertOk()
            ->assertSee('Server Instagram (Aiograpi)');

        $this->postJson('/admin/instagram', [
            'aiograpi_base_url' => 'https://aiograpi.nams.my.id',
            'aiograpi_api_key' => 'aio_secret_123456',
        ])->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSame('https://aiograpi.nams.my.id', Setting::getValue('instagram.aiograpi.base_url', '', 0));
        $this->assertSame('aio_secret_123456', Setting::getValue('instagram.aiograpi.api_key', '', 0));

        $this->postJson('/admin/instagram/test')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('sessions_count', 2);
    }

    public function test_akun_connects_instagram_via_sessionid_and_creates_dual_connection_with_tebar(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $ws = Workspace::query()->create([
            'id' => 'ws-ig-1',
            'name' => 'Seragam Malang',
            'is_default' => true,
        ]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_key',
            'services.tebar.profile_id' => $ws->id,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_test_key',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/accounts' => Http::response([
                'data' => [
                    [
                        'id' => 'tebar-ig-acc-1',
                        'profile_id' => $ws->id,
                        'platform' => 'instagram',
                        'username' => 'seragammalang',
                        'display_name' => 'Seragam Malang Official',
                        'avatar_url' => 'https://cdn.example.com/tebar-ig.jpg',
                        'status' => 'active',
                        'connected_at' => '2026-12-20T10:00:00Z',
                    ],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/auth/login_by_sessionid' => Http::response([
                'ok' => true,
                'session_name' => 'ig_seragammalang',
                'user_id' => 987654321,
            ], 200),
            'https://aiograpi.nams.my.id/api/session/export*' => Http::response([
                'session_name' => 'ig_seragammalang',
                'settings' => [
                    'uuids' => ['uuid' => 'u-1'],
                    'cookies' => ['sessionid' => 'cookie-xyz'],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/account_info' => Http::response([
                'ok' => true,
                'method' => 'account_info',
                'result' => [
                    'pk' => '987654321',
                    'username' => 'seragammalang',
                    'full_name' => 'Seragam Malang Official',
                    'profile_pic_url' => 'https://cdn.example.com/aio-ig.jpg',
                ],
            ], 200),
        ]);

        // Main connect modal omits inline Tebar dropdown; dedicated dual-link modal is rendered separately
        $this->get('/akun')
            ->assertOk()
            ->assertSee('btn-choose-ig-aiograpi', false)
            ->assertSee('ig-dual-link-modal', false)
            ->assertDontSee('ig-tebar-link-select', false);

        // Connect Aiograpi linked to the existing Tebar IG account
        $this->postJson('/api/instagram/connect', [
            'mode' => 'sessionid',
            'sessionid' => '987654321%3Asecret%3A1',
            'tebar_account_id' => 'tebar-ig-acc-1',
            'tebar_username' => 'seragammalang',
            'workspace_id' => $ws->id,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('session_name', 'ig_seragammalang')
            ->assertJsonPath('tebar_account_id', 'tebar-ig-acc-1');

        $conn = InstagramConnection::query()->where('session_name', 'ig_seragammalang')->firstOrFail();
        $this->assertSame('tebar-ig-acc-1', $conn->tebar_account_id);
        $this->assertSame('cookie-xyz', $conn->session_settings['cookies']['sessionid'] ?? null);

        // /api/accounts unifies Tebar + Aiograpi into 1 account with 2 connections
        $this->getJson('/api/accounts?refresh=1')
            ->assertOk()
            ->assertJsonCount(1, 'accounts')
            ->assertJsonPath('accounts.0.provider', 'dual_instagram')
            ->assertJsonPath('accounts.0.connections_count', 2)
            ->assertJsonPath('accounts.0.connections.0.label', 'Tebar API')
            ->assertJsonPath('accounts.0.connections.1.label', 'Aiograpi')
            ->assertJsonPath('accounts.0.status_label', 'Terhubung (2 Koneksi)');

        // Export & sync work properly
        $this->getJson("/api/instagram/{$conn->id}/export")
            ->assertOk()
            ->assertJsonPath('session_name', 'ig_seragammalang')
            ->assertJsonPath('settings.cookies.sessionid', 'cookie-xyz');

        $this->postJson("/api/instagram/{$conn->id}/sync")
            ->assertOk()
            ->assertJsonPath('ok', true);

        // Disconnecting Aiograpi leaves Tebar account intact
        Http::fake([
            'https://api.tebar.app/v1/accounts' => Http::response([
                'data' => [[
                    'id' => 'tebar-ig-acc-1',
                    'profile_id' => $ws->id,
                    'platform' => 'instagram',
                    'username' => 'seragammalang',
                    'display_name' => 'Seragam Malang Official',
                    'status' => 'active',
                ]],
            ], 200),
            'https://aiograpi.nams.my.id/api/session/ig_seragammalang' => Http::response(['ok' => true], 200),
        ]);

        $this->deleteJson("/instagram/connections/{$conn->id}?delete_remote=1")
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseMissing('instagram_connections', ['id' => $conn->id]);

        $this->getJson('/api/accounts?refresh=1')
            ->assertOk()
            ->assertJsonCount(1, 'accounts')
            ->assertJsonPath('accounts.0.connections_count', 1)
            ->assertJsonPath('accounts.0.has_aiograpi_connection', false);
    }

    public function test_standalone_instagram_import_export_and_admin_only_server_sessions(): void
    {
        $regularUser = User::factory()->create(['role' => 'user']);
        $ws = Workspace::query()->create([
            'id' => 'ws-user-ig',
            'name' => 'WS User',
            'owner_id' => $regularUser->id,
            'is_default' => true,
        ]);
        $admin = User::factory()->admin()->create();

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_test_key',
        ]);

        Http::fake([
            'https://aiograpi.nams.my.id/api/session/list' => Http::response([
                'sessions' => ['ig_srv_1'],
                'loaded' => ['ig_srv_1'],
            ], 200),
            'https://aiograpi.nams.my.id/api/session/import' => Http::response([
                'ok' => true,
                'session_name' => 'ig_baru',
                'user_id' => 555111,
            ], 200),
            'https://aiograpi.nams.my.id/api/session/export*' => Http::response([
                'session_name' => 'ig_baru',
                'settings' => ['cookies' => ['sessionid' => 'imported-1']],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/account_info' => Http::response([
                'ok' => true,
                'result' => [
                    'pk' => '555111',
                    'username' => 'toko_baru',
                    'full_name' => 'Toko Baru IG',
                ],
            ], 200),
        ]);

        // Non-admin: UI hides Password, Nama Session, and Sesi Server; endpoints enforce 403/422
        $this->actingAs($regularUser);
        $this->session(['tebar_profile_id' => $ws->id]);
        $this->get('/akun')
            ->assertOk()
            ->assertDontSee('ig-session-name', false)
            ->assertDontSee('ig-panel-password', false)
            ->assertDontSee('data-ig-tab="server"', false);

        $this->getJson('/api/instagram/sessions')->assertForbidden();
        $this->postJson('/api/instagram/connect', [
            'mode' => 'server_session',
            'session_name' => 'ig_srv_1',
        ])->assertForbidden();

        // Password login mode is completely removed/rejected
        $this->postJson('/api/instagram/connect', [
            'mode' => 'password',
            'username' => 'toko_baru',
            'password' => 'secret',
        ])->assertStatus(422);

        // Import JSON works cleanly without Nama Session input
        $this->postJson('/api/instagram/connect', [
            'mode' => 'import_json',
            'settings_json' => json_encode(['session_name' => 'ig_baru', 'uuids' => ['a' => 1], 'cookies' => ['sessionid' => 'imported-1']]),
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('username', 'toko_baru');

        $this->getJson('/api/accounts?refresh=1')
            ->assertOk()
            ->assertJsonPath('source', 'local')
            ->assertJsonCount(1, 'accounts')
            ->assertJsonPath('accounts.0.provider', 'aiograpi_instagram')
            ->assertJsonPath('accounts.0.connections_count', 1)
            ->assertJsonPath('accounts.0.connections.0.label', 'Aiograpi')
            ->assertJsonPath('accounts.0.username', '@toko_baru');

        // Admin sees Sesi Server tab and can list & export server sessions directly
        $this->actingAs($admin);
        $this->get('/akun')
            ->assertOk()
            ->assertSee('data-ig-tab="server"', false)
            ->assertDontSee('ig-session-name', false)
            ->assertDontSee('ig-panel-password', false);

        $this->getJson('/api/instagram/sessions')
            ->assertOk()
            ->assertJsonPath('sessions.0.session_name', 'ig_srv_1')
            ->assertJsonPath('sessions.0.is_linked', false);

        $this->getJson('/api/instagram/sessions/ig_srv_1/export')
            ->assertOk()
            ->assertJsonPath('session_name', 'ig_srv_1')
            ->assertJsonPath('settings.cookies.sessionid', 'imported-1');

        // Attach ig_srv_1 to workspace A, verify it's marked linked & cannot be attached to workspace B
        $wsB = Workspace::query()->create([
            'id' => 'ws-other-ig',
            'name' => 'Workspace Lain',
            'owner_id' => $admin->id,
        ]);

        $this->postJson('/api/instagram/connect', [
            'mode' => 'server_session',
            'session_name' => 'ig_srv_1',
            'workspace_id' => $ws->id,
        ])->assertCreated()
            ->assertJsonPath('ok', true);

        $this->getJson('/api/instagram/sessions?workspace_id='.$ws->id)
            ->assertOk()
            ->assertJsonPath('sessions.0.is_linked', true)
            ->assertJsonPath('sessions.0.linked_in_active_workspace', true)
            ->assertJsonPath('sessions.0.linked_workspace_name', 'WS User');

        $this->getJson('/api/instagram/sessions?workspace_id='.$wsB->id)
            ->assertOk()
            ->assertJsonPath('sessions.0.is_linked', true)
            ->assertJsonPath('sessions.0.linked_in_active_workspace', false)
            ->assertJsonPath('sessions.0.linked_workspace_name', 'WS User');

        $this->postJson('/api/instagram/connect', [
            'mode' => 'server_session',
            'session_name' => 'ig_srv_1',
            'workspace_id' => $wsB->id,
        ])->assertStatus(422)
            ->assertJsonPath('ok', false);

        // Also reject duplicate attach in same workspace
        $this->postJson('/api/instagram/connect', [
            'mode' => 'server_session',
            'session_name' => 'ig_srv_1',
            'workspace_id' => $ws->id,
        ])->assertStatus(422)
            ->assertJsonPath('ok', false);
    }

    public function test_browser_login_ticket_and_connect_mode_work_for_workspace_user(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create([
            'id' => 'ws-browser-1',
            'name' => 'WS Browser',
            'owner_id' => $user->id,
        ]);
        $this->actingAs($user);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_secret_browser',
        ]);

        Http::fake([
            'https://aiograpi.nams.my.id/api/auth/browser-login/ticket' => Http::response([
                'ok' => true,
                'ticket' => 'tkt_abc123',
                'session_name' => 'ig_seragam',
                'expires_in' => 120,
            ], 200),
            'https://aiograpi.nams.my.id/api/session/export*' => Http::response([
                'session_name' => 'ig_seragam',
                'settings' => [
                    'uuids' => ['uuid' => 'u-browser'],
                    'cookies' => ['sessionid' => 'browser-sid-999'],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/account_info' => Http::response([
                'ok' => true,
                'method' => 'account_info',
                'result' => [
                    'pk' => '777888999',
                    'username' => 'seragam_live',
                    'full_name' => 'Seragam Live Browser',
                    'profile_pic_url' => 'https://cdn.example.com/browser-ig.jpg',
                ],
            ], 200),
        ]);

        // UI exposes Login Browser (Live) as recommended default tab, mandatory Incognito warnings & confirmations, and hides master API key
        $this->get('/akun')
            ->assertOk()
            ->assertSee('IG API Online')
            ->assertSee('data-ig-tab="browser"', false)
            ->assertSee('btn-ig-browser-start', false)
            ->assertSee('ig-sid-incognito-confirm', false)
            ->assertSee('dual-ig-sid-incognito-confirm', false)
            ->assertSee('Incognito / Private Browser', false)
            ->assertSee('GMT+07:00', false)
            ->assertDontSee('aio_secret_browser', false);

        // Chrome extension modal warns users to browse with a secondary/research IG account
        $this->get('/dm-automation/targets')
            ->assertOk()
            ->assertSee('akun Instagram riset/sekunder', false);

        // Request single-use WebSocket ticket
        $this->postJson('/api/instagram/browser-login/ticket', [
            'workspace_id' => $ws->id,
            'tebar_username' => '@seragam',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('ticket', 'tkt_abc123')
            ->assertJsonPath('session_name', 'ig_seragam')
            ->assertJsonPath('ws_url', 'wss://aiograpi.nams.my.id/api/auth/browser-login/ws?ticket=tkt_abc123&width=1024&height=768');

        // After WS sends login_success, connect endpoint attaches browser_login session to workspace
        $this->postJson('/api/instagram/connect', [
            'mode' => 'browser_login',
            'session_name' => 'ig_seragam',
            'workspace_id' => $ws->id,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('session_name', 'ig_seragam')
            ->assertJsonPath('username', 'seragam_live');

        $this->assertDatabaseHas('instagram_connections', [
            'session_name' => 'ig_seragam',
            'workspace_id' => $ws->id,
            'login_method' => 'browser_login',
            'username' => 'seragam_live',
            'status' => 'active',
        ]);
    }

    public function test_aiograpi_reel_attaches_custom_thumbnail_cover(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create([
            'id' => 'ws-reel-cover',
            'name' => 'WS Reel Cover',
            'owner_id' => $user->id,
        ]);
        $conn = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_reel_cover',
            'username' => 'seragammalang',
            'status' => 'active',
        ]);

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.test',
            'services.aiograpi.api_key' => 'aio_cover_key',
        ]);

        Storage::disk('local')->put('media-test/reel.mp4', 'FAKE_MP4_BYTES');
        $videoAsset = MediaAsset::recordAsset([
            'asset_id' => 'vid-1',
            'stored_file' => 'reel.mp4',
            'disk_path' => 'media-test/reel.mp4',
            'original_name' => 'reel.mp4',
            'renamed_name' => 'reel.mp4',
            'mime_type' => 'video/mp4',
            'file_size' => 14,
            'source_type' => 'manual_single',
        ], 'FAKE_MP4_BYTES');

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        Storage::disk('local')->put('media-test/cover.png', $pngBytes);
        $coverAsset = MediaAsset::recordAsset([
            'asset_id' => 'cov-1',
            'stored_file' => 'cover.png',
            'disk_path' => 'media-test/cover.png',
            'original_name' => 'cover.png',
            'renamed_name' => 'cover.png',
            'mime_type' => 'image/png',
            'file_size' => strlen($pngBytes),
            'width' => 1,
            'height' => 1,
            'source_type' => 'manual_single',
        ], $pngBytes);

        Http::fake([
            'https://aiograpi.test/api/upload/clip' => Http::response([
                'ok' => true,
                'result' => ['id' => 'clip_999', 'code' => 'C_COVER_999'],
            ], 200),
        ]);

        $this->actingAs($user);
        $this->session(['tebar_profile_id' => $ws->id]);

        $this->postJson('/api/posts', [
            'content' => 'Reel dengan Cover Kustom',
            'media_asset_ids' => [$videoAsset->id],
            'targets' => [[
                'account_id' => 'ig_priv:'.$conn->id,
                'publish_via' => 'aiograpi',
                'options' => [
                    'format' => 'feed',
                    'video_as' => 'clip',
                    'cover_media_asset_id' => $coverAsset->id,
                ],
            ]],
        ])->assertCreated()
            ->assertJsonPath('ok', true);

        Http::assertSent(function ($req) {
            return $req->url() === 'https://aiograpi.test/api/upload/clip'
                && $req->isMultipart()
                && collect($req->data())->contains(fn ($part) => ($part['name'] ?? '') === 'thumbnail' && ($part['filename'] ?? '') === 'cover.png');
        });
    }

    public function test_session_check_structured_errors_and_session_issue_webhook_and_admin_alerts(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $ws = Workspace::query()->create([
            'id' => 'ws-alerts-test',
            'name' => 'WS Alerts',
            'owner_id' => $admin->id,
        ]);

        $connRelogin = InstagramConnection::query()->create([
            'user_id' => $admin->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_expired_test',
            'username' => 'tokorelogin',
            'status' => 'active',
        ]);
        $connSuspended = InstagramConnection::query()->create([
            'user_id' => $admin->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_susp_test',
            'username' => 'tokosuspend',
            'status' => 'active',
        ]);

        $rule = \App\Models\IgAutomationRule::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $admin->id,
            'instagram_connection_id' => $connSuspended->id,
            'type' => \App\Models\IgAutomationRule::TYPE_SCROLL_LIKE,
            'is_enabled' => true,
            'webhook_secret' => 'wh_dummy',
        ]);

        $campaign = \App\Models\IgDmCampaign::query()->create([
            'user_id' => $admin->id,
            'workspace_id' => $ws->id,
            'sender_connection_id' => $connSuspended->id,
            'name' => 'Kampanye Test',
            'status' => 'running',
            'message_variants' => ['Halo'],
            'hourly_limit' => 5,
            'min_delay_seconds' => 60,
            'max_delay_seconds' => 120,
        ]);

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.test',
            'services.aiograpi.api_key' => 'aio_alerts_key',
        ]);

        Http::fake([
            'https://aiograpi.test/api/session/check*' => Http::response([
                'ok' => false,
                'valid' => false,
                'relogin_required' => true,
                'challenge_required' => false,
                'suspended' => false,
                'error_type' => 'LoginRequired',
                'detail' => 'LoginRequired: login_required',
                'session_name' => 'ig_expired_test',
            ], 200),
            'https://aiograpi.test/api/call/user_info*' => Http::response([
                'detail' => 'AccountSuspended: challenge_required',
                'error_type' => 'AccountSuspended',
                'relogin_required' => false,
                'challenge_required' => true,
                'suspended' => true,
            ], 403),
            'https://aiograpi.test/api/session/list' => Http::response([
                'sessions' => ['ig_expired_test', 'ig_susp_test'],
                'loaded' => ['ig_expired_test'],
            ], 200),
            'https://aiograpi.test/api/webhook/alerts/status' => Http::response([
                'config' => ['enabled' => false, 'check_interval_minutes' => 0],
                'runtime' => ['status' => 'stopped'],
            ], 200),
            'https://aiograpi.test/api/webhook/alerts/start' => Http::response([
                'ok' => true,
                'config' => ['enabled' => true],
            ], 200),
            'https://aiograpi.test/api/webhook/alerts/stop' => Http::response([
                'ok' => true,
                'config' => ['enabled' => false],
            ], 200),
            'https://aiograpi.test/api/webhook/realtime/stop' => Http::response(['ok' => true], 200),
            'https://aiograpi.test/api/webhook/followers/stop' => Http::response(['ok' => true], 200),
        ]);

        $this->actingAs($admin);
        $this->session(['tebar_profile_id' => $ws->id]);

        // 1. /api/instagram/{conn}/sync detects relogin_required via /api/session/check
        $this->postJson("/api/instagram/{$connRelogin->id}/sync")
            ->assertStatus(422)
            ->assertJsonPath('relogin_required', true)
            ->assertJsonPath('error_type', 'LoginRequired')
            ->assertJsonPath('status', 'expired');

        $this->assertDatabaseHas('instagram_connections', [
            'id' => $connRelogin->id,
            'status' => 'expired',
        ]);

        // 2. Structured HTTP 403 from /api/call/* marks connection suspended and auto-pauses campaign & rule
        /** @var \App\Services\AiograpiService $svc */
        $svc = app(\App\Services\AiograpiService::class);
        $callRes = $svc->callMethod('user_info', 'ig_susp_test', [], ['user_id' => '12345']);
        $this->assertFalse($callRes['ok']);
        $this->assertTrue($callRes['suspended']);

        $this->assertDatabaseHas('instagram_connections', [
            'id' => $connSuspended->id,
            'status' => 'suspended',
        ]);
        $this->assertDatabaseHas('ig_automation_rules', [
            'id' => $rule->id,
            'is_enabled' => false,
        ]);
        $this->assertDatabaseHas('ig_dm_campaigns', [
            'id' => $campaign->id,
            'status' => 'error_paused',
        ]);

        // 3. Admin can toggle alerts webhook on /admin/instagram
        $this->get('/admin/instagram')
            ->assertOk()
            ->assertSee('Webhook Alert Akun Bermasalah');

        $this->postJson('/admin/instagram/alerts/start', ['check_interval_minutes' => 60])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $secret = \App\Models\Setting::getValue('instagram.aiograpi.alerts_secret', '', 0);
        $this->assertNotEmpty($secret);

        // 4. Webhook `session.issue` validates HMAC signature and logs into IgAutomationLog
        $webhookPayload = [
            'event' => 'session.issue',
            'session_name' => 'ig_expired_test',
            'timestamp' => time(),
            'issue_type' => 'ChallengeRequired',
            'relogin_required' => false,
            'challenge_required' => true,
            'suspended' => false,
            'detail' => 'ChallengeRequired: checkpoint_required',
            'source' => 'api_call:account_info',
        ];
        $rawBody = json_encode($webhookPayload);

        // Bad signature rejected
        $this->postJson('/webhooks/aiograpi', $webhookPayload, [
            'X-Webhook-Signature' => 'sha256=badsignature',
            'X-Webhook-Event' => 'session.issue',
        ])->assertStatus(401);

        // Valid signature accepted
        $sig = 'sha256='.hash_hmac('sha256', (string) $rawBody, (string) $secret);
        $this->call(
            'POST',
            '/webhooks/aiograpi',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
                'HTTP_X_WEBHOOK_EVENT' => 'session.issue',
            ],
            (string) $rawBody
        )->assertOk()
            ->assertJsonPath('handled', true)
            ->assertJsonPath('status', 'expired');

        $this->assertDatabaseHas('ig_automation_logs', [
            'instagram_connection_id' => $connRelogin->id,
            'event_type' => 'session.issue',
            'status' => 'failed',
        ]);

        // 5. Stop alerts webhook
        $this->postJson('/admin/instagram/alerts/stop')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_logged_out_error_marks_expired_on_upload_and_sync_while_type_error_is_ignored_as_session_issue(): void
    {
        $admin = User::factory()->admin()->create();
        $ws = Workspace::query()->create([
            'id' => 'ws-logout-fix',
            'owner_id' => $admin->id,
            'name' => 'Workspace Logout Fix',
            'is_default' => true,
        ]);

        $connLoggedOut = InstagramConnection::query()->create([
            'user_id' => $admin->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_uah9pbna_test',
            'ig_user_id' => '99887766',
            'username' => 'konveksibajuimlek',
            'status' => 'active',
        ]);

        $connTypeErr = InstagramConnection::query()->create([
            'user_id' => $admin->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_typeerr_test',
            'ig_user_id' => '55443322',
            'username' => 'akun_stats_ok',
            'status' => 'active',
        ]);

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.test',
            'services.aiograpi.api_key' => 'aio_logout_key',
        ]);

        $tmpImg = tempnam(sys_get_temp_dir(), 'tbr_up_');
        $im = imagecreatetruecolor(40, 40);
        imagepng($im, $tmpImg);
        imagedestroy($im);

        Http::fake([
            'https://aiograpi.test/api/upload/photo' => Http::response([
                'ok' => false,
                'error_type' => 'PhotoNotUpload',
                'relogin_required' => false,
                'challenge_required' => false,
                'suspended' => false,
                'detail' => 'PhotoNotUpload: {"message":"user_has_logged_out","status":"fail","logout_reason":9}',
            ], 400),
            'https://aiograpi.test/api/session/check*ig_uah9pbna_test*' => Http::response([
                'ok' => false,
                'valid' => false,
                'relogin_required' => false,
                'challenge_required' => false,
                'suspended' => false,
                'error_type' => 'ClientForbiddenError',
                'detail' => 'ClientForbiddenError: {"message":"user_has_logged_out","status":"fail","logout_reason":9}',
            ], 200),
            'https://aiograpi.test/api/call/user_info' => Http::response([
                'ok' => false,
                'error_type' => 'TypeError',
                'relogin_required' => false,
                'challenge_required' => false,
                'suspended' => false,
                'detail' => "TypeError: UserMixin.user_info() got an unexpected keyword argument 'use_cache'",
            ], 400),
            'https://aiograpi.test/api/call/account_info' => Http::response([
                'ok' => true,
                'result' => ['pk' => '55443322', 'username' => 'akun_stats_ok', 'follower_count' => 120],
            ], 200),
            'https://aiograpi.test/api/call/user_medias*' => Http::response(['ok' => true, 'result' => []], 200),
            'https://aiograpi.test/api/call/user_stories*' => Http::response(['ok' => true, 'result' => []], 200),
            'https://aiograpi.test/api/webhook/realtime/stop' => Http::response(['ok' => true], 200),
            'https://aiograpi.test/api/webhook/followers/stop' => Http::response(['ok' => true], 200),
        ]);

        /** @var \App\Services\AiograpiService $svc */
        $svc = app(\App\Services\AiograpiService::class);

        // 1. PhotoNotUpload containing user_has_logged_out must mark connection expired (not leave it active)
        $upRes = $svc->publishMediaPost($connLoggedOut, $tmpImg, 'foto.png', 'image/png', 'Test');
        @unlink($tmpImg);
        $this->assertFalse($upRes['ok']);
        $this->assertSame('expired', $connLoggedOut->fresh()->status);

        // 2. Manual Sync when /api/session/check returns ClientForbiddenError:user_has_logged_out must return 422 & keep expired
        $connLoggedOut->update(['status' => 'active', 'cooldown_until' => null]);
        $this->actingAs($admin);
        $this->session(['tebar_profile_id' => $ws->id]);
        $this->postJson("/api/instagram/{$connLoggedOut->id}/sync")
            ->assertStatus(422)
            ->assertJsonPath('relogin_required', true)
            ->assertJsonPath('status', 'expired');
        $this->assertSame('expired', $connLoggedOut->fresh()->status);

        // 3. Python TypeError on user_info must NOT create false session.issue log or cooldown
        $svc->callMethod('user_info', 'ig_typeerr_test', [], ['user_id' => '55443322']);
        $this->assertSame('active', $connTypeErr->fresh()->status);
        $this->assertNull($connTypeErr->fresh()->cooldown_until);
        $this->assertDatabaseMissing('ig_automation_logs', [
            'instagram_connection_id' => $connTypeErr->id,
            'event_type' => 'session.issue',
        ]);

        // 4. IgStatisticsService::syncConnection does not pass unsupported `use_cache` kwarg to user_info
        app(\App\Services\IgStatisticsService::class)->syncConnection($connTypeErr, '7d');
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/api/call/user_info')
            && ! array_key_exists('use_cache', (array) ($req['kwargs'] ?? [])));
    }

    public function test_inactive_instagram_relogin_routes_directly_to_instagram_and_reuses_existing_session(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $ws = Workspace::query()->create([
            'id' => 'ws-ig-relogin',
            'name' => 'Seragam Malang',
            'is_default' => true,
        ]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_key',
            'services.tebar.profile_id' => $ws->id,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_test_key',
        ]);

        $conn = InstagramConnection::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $admin->id,
            'session_name' => 'ig_uah9pbna',
            'ig_user_id' => '40145064455',
            'username' => 'konveksibajuimlek',
            'display_name' => 'ig_uah9pbna',
            'proxy' => 'http://proxy-saved:8080',
            'status' => 'expired',
            'last_error' => 'PhotoNotUpload: user_has_logged_out (logout_reason=9)',
            'cooldown_until' => now()->addMinutes(15),
        ]);

        \App\Models\IgAutomationLog::query()->create([
            'instagram_connection_id' => $conn->id,
            'workspace_id' => $ws->id,
            'event_type' => 'session.issue',
            'actor_username' => 'konveksibajuimlek',
            'incoming_text' => 'upload:/api/upload/photo · PhotoNotUpload',
            'status' => 'failed',
            'error_message' => '[PhotoNotUpload] user_has_logged_out',
            'executed_at' => now(),
        ]);

        Http::fake([
            'https://api.tebar.app/v1/*' => Http::response(['data' => []], 200),
            'https://aiograpi.nams.my.id/api/auth/browser-login/ticket' => Http::response([
                'ok' => true,
                'ticket' => 'ticket-reuse-123',
                'session_name' => 'ig_uah9pbna',
                'expires_in' => 120,
            ], 200),
            'https://aiograpi.nams.my.id/api/auth/login_by_sessionid' => Http::response([
                'ok' => true,
                'session_name' => 'ig_uah9pbna',
                'user_id' => 40145064455,
            ], 200),
            'https://aiograpi.nams.my.id/api/session/export*' => Http::response([
                'session_name' => 'ig_uah9pbna',
                'settings' => [
                    'uuids' => ['uuid' => 'u-relogin'],
                    'cookies' => ['sessionid' => 'new-cookie-999'],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/account_info' => Http::response([
                'ok' => true,
                'method' => 'account_info',
                'result' => [
                    'pk' => '40145064455',
                    'username' => 'konveksibajuimlek',
                    'full_name' => 'Konveksi Baju Imlek',
                    'profile_pic_url' => 'https://cdn.example.com/imlek.jpg',
                ],
            ], 200),
        ]);

        $expectedReloginUrl = htmlspecialchars(
            route('akun.index', ['connect' => 'instagram', 'relogin' => 'konveksibajuimlek']),
            ENT_QUOTES,
            'UTF-8'
        );

        // 1. Direct /akun?connect=instagram&relogin=konveksibajuimlek + sidebar & table relogin hooks
        $this->get('/akun?connect=instagram&relogin=konveksibajuimlek')
            ->assertOk()
            ->assertSee('data-sidebar-relogin-ig="konveksibajuimlek"', false)
            ->assertSee('data-relogin-ig-handle="konveksibajuimlek"', false)
            ->assertSee('data-relogin-ig-session="ig_uah9pbna"', false)
            ->assertSee('data-relogin-url="'.$expectedReloginUrl.'"', false)
            ->assertSee('id="ig-relogin-banner"', false)
            ->assertSee('window.__TEBAR_OPEN_IG_RELOGIN__', false);

        // 2. /home and /logs badges also expose direct relogin URL & handle
        $this->get('/')
            ->assertOk()
            ->assertSee('data-relogin-ig-handle="konveksibajuimlek"', false)
            ->assertSee('data-relogin-url="'.$expectedReloginUrl.'"', false);

        $this->get('/logs')
            ->assertOk()
            ->assertSee('data-relogin-ig-handle="konveksibajuimlek"', false)
            ->assertSee('data-relogin-url="'.$expectedReloginUrl.'"', false);

        // 3. Browser login ticket reuses existing session_name & saved proxy
        $this->postJson('/api/instagram/browser-login/ticket', [
            'workspace_id' => $ws->id,
            'session_name' => 'ig_uah9pbna',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('session_name', 'ig_uah9pbna');

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/api/auth/browser-login/ticket')
            && $req['session_name'] === 'ig_uah9pbna'
            && $req['proxy'] === 'http://proxy-saved:8080');

        // 4. Re-connecting via sessionid updates existing row in place without duplication
        $this->postJson('/api/instagram/connect', [
            'mode' => 'sessionid',
            'sessionid' => '40145064455%3Anewsecret%3A2',
            'session_name' => 'ig_uah9pbna',
            'workspace_id' => $ws->id,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('session_name', 'ig_uah9pbna');

        $this->assertSame(1, InstagramConnection::query()->where('workspace_id', $ws->id)->count());
        $conn->refresh();
        $this->assertSame('active', $conn->status);
        $this->assertNull($conn->last_error);
        $this->assertNull($conn->cooldown_until);
        $this->assertSame('Konveksi Baju Imlek', $conn->display_name);
        $this->assertSame('new-cookie-999', $conn->session_settings['cookies']['sessionid'] ?? null);
    }
}
