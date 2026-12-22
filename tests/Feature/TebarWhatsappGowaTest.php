<?php

namespace Tests\Feature;

use App\Models\ConnectInvite;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappConnection;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarWhatsappGowaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    public function test_admin_whatsapp_page_is_admin_only_and_checks_server_status(): void
    {
        Http::fake([
            'https://wag.nams.my.id/devices' => Http::response([
                'code' => 'SUCCESS',
                'results' => [
                    'data' => [
                        ['id' => 'dev-1', 'state' => 'logged_in'],
                        ['id' => 'dev-2', 'state' => 'logged_in'],
                        ['id' => 'dev-3', 'state' => 'disconnected'],
                    ],
                    'pagination' => ['limit' => 0, 'offset' => 0, 'total' => 3],
                ],
            ], 200),
        ]);

        $this->get('/admin/whatsapp')
            ->assertOk()
            ->assertSee('Server WhatsApp (GOWA)')
            ->assertSee('Server Online')
            ->assertSee('3 device');

        $this->post('/admin/whatsapp', [
            'gowa_base_url' => 'https://wag.nams.my.id',
            'gowa_username' => 'gowa_admin',
            'gowa_password' => 'rahasia123',
        ])->assertRedirect(route('admin.whatsapp.index'));

        $this->assertSame('https://wag.nams.my.id', Setting::getValue('whatsapp.gowa.base_url', null, 0));
        $this->assertSame('gowa_admin', Setting::getValue('whatsapp.gowa.username', null, 0));
        $this->assertSame('rahasia123', Setting::getValue('whatsapp.gowa.password', null, 0));

        $this->postJson('/admin/whatsapp/test', [
            'gowa_base_url' => 'https://wag.nams.my.id',
            'gowa_username' => 'gowa_admin',
            'gowa_password' => 'rahasia123',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('devices_count', 3);

        $employee = User::factory()->create(['role' => User::ROLE_USER]);
        $this->actingAs($employee)->get('/admin/whatsapp')->assertForbidden();
        $this->actingAs($employee)->post('/admin/whatsapp', ['gowa_base_url' => 'https://evil.test'])->assertForbidden();
    }

    public function test_connect_whatsapp_qr_pairing_status_and_disconnect_scoped_to_workspace(): void
    {
        config(['services.tebar.api_key' => null]);

        Setting::setMany([
            'whatsapp.gowa.base_url' => 'https://wag.nams.my.id',
            'whatsapp.gowa.username' => 'gowa_admin',
            'whatsapp.gowa.password' => 'rahasia123',
        ], 0);

        $ws = Workspace::query()->create([
            'id' => 'ws-wa-1',
            'name' => 'Seragam Malang',
            'slug' => 'seragam-malang',
            'owner_id' => $this->admin->id,
        ]);

        Http::fake([
            'https://wag.nams.my.id/devices' => Http::response([
                'code' => 'SUCCESS',
                'results' => ['device_id' => 'tebar_wa_01'],
            ], 200),
            'https://wag.nams.my.id/devices/tebar_wa_01/login' => Http::response([
                'code' => 'SUCCESS',
                'results' => [
                    'device_id' => 'tebar_wa_01',
                    'qr_link' => '/statics/images/qrcode/scan-qr-test.png',
                    'qr_duration' => 30,
                ],
            ], 200),
            'https://wag.nams.my.id/devices/tebar_wa_01/login/code*' => Http::response([
                'code' => 'SUCCESS',
                'results' => ['pair_code' => 'ABCD-1234'],
            ], 200),
            'https://wag.nams.my.id/devices/tebar_wa_01/status' => Http::response([
                'code' => 'SUCCESS',
                'results' => [
                    'is_logged_in' => true,
                    'jid' => '628123456789@s.whatsapp.net',
                    'name' => 'CS Seragam',
                ],
            ], 200),
            'https://wag.nams.my.id/devices/tebar_wa_01/logout' => Http::response(['code' => 'SUCCESS'], 200),
        ]);

        $start = $this->withSession(['tebar_profile_id' => $ws->id])
            ->postJson('/api/whatsapp/connect', ['label' => 'CS Seragam'])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('qr_link', 'https://wag.nams.my.id/statics/images/qrcode/scan-qr-test.png');

        $connId = (int) $start->json('connection_id');

        $this->postJson("/api/whatsapp/{$connId}/pair", ['phone' => '08123456789'])
            ->assertOk()
            ->assertJsonPath('pair_code', 'ABCD-1234');

        $this->getJson("/api/whatsapp/{$connId}/status")
            ->assertOk()
            ->assertJsonPath('connected', true)
            ->assertJsonPath('phone', '628123456789');

        $this->withSession(['tebar_profile_id' => $ws->id])
            ->get('/akun')
            ->assertOk()
            ->assertSee('CS Seragam')
            ->assertSee('+628123456789');

        $this->deleteJson("/whatsapp/connections/{$connId}")
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseMissing('whatsapp_connections', ['id' => $connId]);
    }

    public function test_remote_connect_invite_link_works_without_tebar_login(): void
    {
        Setting::setMany([
            'whatsapp.gowa.base_url' => 'https://wag.nams.my.id',
        ], 0);

        $ws = Workspace::query()->create([
            'id' => 'ws-remote-wa',
            'name' => 'Kipallakes',
            'slug' => 'kipallakes',
            'owner_id' => $this->admin->id,
        ]);

        $inviteRes = $this->withSession(['tebar_profile_id' => $ws->id])
            ->postJson('/api/connect-invites', ['platform' => 'whatsapp'])
            ->assertCreated()
            ->assertJsonPath('ok', true);

        $token = (string) $inviteRes->json('token');
        $this->assertNotSame('', $token);

        // Simulate client opening the link on another computer without logging into Tebar
        auth()->logout();

        $this->get('/connect/'.$token)
            ->assertOk()
            ->assertSee('Workspace: Kipallakes')
            ->assertSee('Hubungkan WhatsApp');

        Http::fake([
            'https://wag.nams.my.id/devices' => Http::response([
                'code' => 'SUCCESS',
                'results' => ['device_id' => 'tebar_remote_1'],
            ], 200),
            'https://wag.nams.my.id/devices/tebar_remote_1/login' => Http::response([
                'code' => 'SUCCESS',
                'results' => ['qr_link' => 'https://wag.nams.my.id/qr/remote.png', 'qr_duration' => 30],
            ], 200),
            'https://wag.nams.my.id/devices/tebar_remote_1/status' => Http::response([
                'code' => 'SUCCESS',
                'results' => ['is_logged_in' => true, 'jid' => '628999888777@s.whatsapp.net'],
            ], 200),
        ]);

        $this->postJson("/connect/{$token}/start", ['label' => 'HP Klien'])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('qr_link', 'https://wag.nams.my.id/qr/remote.png');

        $this->getJson("/connect/{$token}/status")
            ->assertOk()
            ->assertJsonPath('connected', true)
            ->assertJsonPath('phone', '628999888777');

        $this->assertDatabaseHas('whatsapp_connections', [
            'workspace_id' => $ws->id,
            'device_id' => 'tebar_remote_1',
            'status' => 'active',
            'phone' => '628999888777',
        ]);
        $this->assertSame('connected', ConnectInvite::query()->where('token', $token)->firstOrFail()->status);
    }

    public function test_admin_can_pick_existing_gowa_device_and_new_device_defaults_to_workspace_name(): void
    {
        config(['services.tebar.api_key' => null]);

        Setting::setMany([
            'whatsapp.gowa.base_url' => 'https://wag.nams.my.id',
            'whatsapp.gowa.username' => 'gowa_admin',
            'whatsapp.gowa.password' => 'rahasia123',
        ], 0);

        $ws = Workspace::query()->create([
            'id' => 'ws-pick-wa',
            'name' => 'Kipa Ilakes',
            'slug' => 'kipa-ilakes',
            'owner_id' => $this->admin->id,
        ]);

        Http::fake([
            'https://wag.nams.my.id/devices' => Http::sequence()
                ->push([
                    'code' => 'SUCCESS',
                    'results' => [
                        'data' => [
                            ['id' => 'erp-damaijaya', 'phone_number' => '62881082706878', 'display_name' => 'Sevencols', 'state' => 'logged_in', 'jid' => '62881082706878@s.whatsapp.net'],
                        ],
                    ],
                ], 200)
                ->push([
                    'code' => 'SUCCESS',
                    'results' => [
                        'data' => [
                            ['id' => 'erp-damaijaya', 'phone_number' => '62881082706878', 'display_name' => 'Sevencols', 'state' => 'logged_in', 'jid' => '62881082706878@s.whatsapp.net'],
                        ],
                    ],
                ], 200)
                ->push([
                    'code' => 'SUCCESS',
                    'results' => ['device_id' => 'tebar_ws_name_1'],
                ], 200),
            'https://wag.nams.my.id/devices/tebar_ws_name_1/login' => Http::response([
                'code' => 'SUCCESS',
                'results' => ['qr_link' => 'https://wag.nams.my.id/qr/ws.png', 'qr_duration' => 30],
            ], 200),
        ]);

        // Admin lists existing GOWA devices and attaches one
        $this->getJson('/api/whatsapp/gowa-devices')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('devices.0.device_id', 'erp-damaijaya');

        $this->withSession(['tebar_profile_id' => $ws->id])
            ->postJson('/api/whatsapp/attach-existing', ['device_id' => 'erp-damaijaya'])
            ->assertCreated()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('whatsapp_connections', [
            'workspace_id' => $ws->id,
            'device_id' => 'erp-damaijaya',
            'display_name' => 'Sevencols',
            'phone' => '62881082706878',
            'status' => 'active',
        ]);

        // Creating new device without label uses Workspace name ("Kipa Ilakes")
        $this->withSession(['tebar_profile_id' => $ws->id])
            ->postJson('/api/whatsapp/connect', [])
            ->assertCreated()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('whatsapp_connections', [
            'workspace_id' => $ws->id,
            'device_id' => 'tebar_ws_name_1',
            'display_name' => 'Kipa Ilakes',
        ]);

        // Non-admin cannot list or attach existing GOWA devices
        $employee = User::factory()->create(['role' => User::ROLE_USER]);
        $this->actingAs($employee)->getJson('/api/whatsapp/gowa-devices')->assertForbidden();
        $this->actingAs($employee)->postJson('/api/whatsapp/attach-existing', ['device_id' => 'erp-damaijaya'])->assertForbidden();
    }
}
