<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappConnection;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_local_workspace_crud_and_switching_work_without_api_key(): void
    {
        config(['services.tebar.api_key' => null]);

        $this->get('/workspace')
            ->assertOk()
            ->assertSee('Pisahkan akun, post, dan media per klien atau brand.')
            ->assertSee('Buat workspace');

        $this->post('/workspace', [
            'name' => 'Kipallakes',
            'external_id' => 'client-kipallakes',
        ])->assertRedirect();

        $ws1 = Workspace::query()->where('name', 'Kipallakes')->firstOrFail();

        $this->post('/workspace', [
            'name' => 'Seragam Malang',
        ])->assertRedirect();

        $ws2 = Workspace::query()->where('name', 'Seragam Malang')->firstOrFail();

        // Both workspaces appear in /workspace with Bawaan / Belum ada akun / Hubungkan akun, and no "Semua Workspace"
        $this->get('/workspace')
            ->assertOk()
            ->assertSee('Kipallakes')
            ->assertSee('Seragam Malang')
            ->assertSee('Bawaan')
            ->assertSee('Belum ada akun')
            ->assertSee('Hubungkan akun')
            ->assertSee('Buat workspace')
            ->assertSee('Kelola workspace')
            ->assertSee('Kelola anggota')
            ->assertDontSee('Semua Workspace');

        // Switch active workspace
        $this->post('/workspace/switch', [
            'profile_id' => $ws1->id,
            'workspace_name' => $ws1->name,
        ])->assertRedirect();

        $this->assertEquals($ws1->id, session('tebar_profile_id'));

        // Rename ws2
        $this->patch('/workspace/'.$ws2->id, [
            'name' => 'Seragam Malang Baru',
        ])->assertRedirect();

        $this->assertDatabaseHas('workspaces', [
            'id' => $ws2->id,
            'name' => 'Seragam Malang Baru',
        ]);

        // Delete non-default ws2
        $this->delete('/workspace/'.$ws2->id)->assertRedirect();
        $this->assertDatabaseMissing('workspaces', ['id' => $ws2->id]);
    }

    public function test_live_workspaces_display_linked_accounts_and_scope_tebar_profile_header(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_owner_key',
            'services.tebar.profile_id' => '',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/profiles' => Http::response([
                'data' => [
                    [
                        'id' => 'prof-kipal',
                        'name' => 'Kipallakes',
                        'external_id' => 'kipal-1',
                        'is_default' => true,
                        'created_at' => '2026-10-01T00:00:00Z',
                    ],
                    [
                        'id' => 'prof-seragam',
                        'name' => 'Seragam Malang',
                        'external_id' => null,
                        'is_default' => false,
                        'created_at' => '2026-11-01T00:00:00Z',
                    ],
                ],
            ], 200),
            'https://api.tebar.app/v1/accounts' => Http::response([
                'data' => [
                    [
                        'id' => 'acc-kipal-1',
                        'profile_id' => 'prof-kipal',
                        'platform' => 'instagram',
                        'username' => 'kipallakes.id',
                        'display_name' => 'Kipallakes Official',
                        'avatar_url' => null,
                        'status' => 'active',
                        'scopes' => [],
                        'token_expires_at' => null,
                        'connected_at' => '2026-10-10T00:00:00Z',
                        'plan_suspended' => false,
                        'expired_at' => null,
                        'expired_reason' => null,
                        'permission_issues' => [],
                        'followers_count' => 1500,
                        'following_count' => null,
                        'media_count' => null,
                        'counts_updated_at' => null,
                    ],
                ],
            ], 200),
            'https://api.tebar.app/v1/accounts/acc-kipal-1/move' => Http::response(['moved' => true], 200),
        ]);

        // Linked account avatar stack renders inside Kipallakes workspace row
        $this->get('/workspace')
            ->assertOk()
            ->assertSee('Kipallakes')
            ->assertSee('Seragam Malang')
            ->assertSee('ws-avatar-stack')
            ->assertSee('Kipallakes Official (@kipallakes.id')
            ->assertSee('Belum ada akun');

        // Switching workspace scopes /api/accounts with Tebar-Profile header
        $this->withSession(['tebar_profile_id' => 'prof-kipal'])
            ->getJson('/api/accounts?refresh=1')
            ->assertOk();

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/v1/accounts') && $req->hasHeader('Tebar-Profile', 'prof-kipal'));

        // Moving account sends POST /v1/accounts/{id}/move
        $this->post('/workspace/move-account/acc-kipal-1', [
            'profile_id' => 'prof-seragam',
        ])->assertRedirect();

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/v1/accounts/acc-kipal-1/move') && $req['profile_id'] === 'prof-seragam');
    }

    public function test_home_scopes_accounts_to_default_workspace_when_no_profile_id_is_set(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_owner_key',
            'services.tebar.profile_id' => '',
        ]);

        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/v1/profiles')) {
                return Http::response([
                    'data' => [
                        [
                            'id' => 'prof-kipal',
                            'name' => 'KipaIlakes',
                            'external_id' => null,
                            'is_default' => true,
                            'created_at' => '2026-10-01T00:00:00Z',
                        ],
                        [
                            'id' => 'prof-seragam',
                            'name' => 'Seragam Malang',
                            'external_id' => null,
                            'is_default' => false,
                            'created_at' => '2026-11-01T00:00:00Z',
                        ],
                    ],
                ], 200);
            }

            if (str_ends_with($request->url(), '/v1/accounts')) {
                $header = $request->header('Tebar-Profile')[0] ?? '';

                if ($header === 'prof-kipal') {
                    return Http::response([
                        'data' => [[
                            'id' => 'acc-kipal-1',
                            'profile_id' => 'prof-kipal',
                            'platform' => 'facebook',
                            'username' => 'kipailakes.official',
                            'display_name' => 'Kipa Ilakes',
                            'status' => 'active',
                            'connected_at' => '2026-12-03T09:18:00Z',
                        ]],
                    ], 200);
                }

                if ($header === 'prof-seragam') {
                    return Http::response([
                        'data' => [[
                            'id' => 'acc-seragam-1',
                            'profile_id' => 'prof-seragam',
                            'platform' => 'instagram',
                            'username' => 'vendorseragamkerjakantor',
                            'display_name' => 'Vendor Seragam Kerja Kantor',
                            'status' => 'active',
                            'connected_at' => '2026-12-05T02:35:00Z',
                        ]],
                    ], 200);
                }

                return Http::response([
                    'data' => [
                        [
                            'id' => 'acc-kipal-1',
                            'profile_id' => 'prof-kipal',
                            'platform' => 'facebook',
                            'username' => 'kipailakes.official',
                            'display_name' => 'Kipa Ilakes',
                            'status' => 'active',
                            'connected_at' => '2026-12-03T09:18:00Z',
                        ],
                        [
                            'id' => 'acc-seragam-1',
                            'profile_id' => 'prof-seragam',
                            'platform' => 'instagram',
                            'username' => 'vendorseragamkerjakantor',
                            'display_name' => 'Vendor Seragam Kerja Kantor',
                            'status' => 'active',
                            'connected_at' => '2026-12-05T02:35:00Z',
                        ],
                    ],
                ], 200);
            }

            return Http::response([], 200);
        });

        // Default workspace (KipaIlakes) is active -> Beranda must ONLY show KipaIlakes accounts
        $this->get('/')
            ->assertOk()
            ->assertSee('KipaIlakes')
            ->assertSee('Kipa Ilakes')
            ->assertDontSee('Vendor Seragam Kerja Kantor');

        // Switching to Seragam Malang -> Beranda must ONLY show Seragam Malang accounts
        $this->post('/workspace/switch', [
            'profile_id' => 'prof-seragam',
            'workspace_name' => 'Seragam Malang',
        ])->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertSee('Vendor Seragam Kerja Kantor')
            ->assertDontSee('Kipa Ilakes');
    }

    public function test_local_workspaces_display_linked_whatsapp_accounts_without_api_key(): void
    {
        config(['services.tebar.api_key' => null]);

        $user = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $ws1 = Workspace::query()->create([
            'name' => 'KipaIlakes',
            'is_default' => true,
        ]);
        $ws2 = Workspace::query()->create([
            'name' => 'Jersey',
            'is_default' => false,
        ]);

        WhatsappConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws1->id,
            'device_id' => 'dev-kikes',
            'display_name' => 'Kikes',
            'phone' => '6285111363380',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->get('/workspace?refresh=1')
            ->assertOk()
            ->assertSee('KipaIlakes')
            ->assertSee('ws-avatar-stack')
            ->assertSee('Kikes (+6285111363380')
            ->assertSee('Jersey')
            ->assertSee('Belum ada akun');
    }

    public function test_sso_admin_inherits_workspace_owner_tebar_api_key_for_accounts(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => null,
            'services.tebar.profile_id' => '',
        ]);

        $owner = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $ssoAdmin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $ws = Workspace::query()->create([
            'name' => 'Seragam Malang',
            'owner_id' => $owner->id,
            'is_default' => true,
        ]);

        Setting::setMany([
            'tebar.base_url' => 'https://api.tebar.app/v1',
            'tebar.api_key' => 'tb_live_owner_key',
            'tebar.profile_id' => $ws->id,
        ], $owner->id);

        WhatsappConnection::query()->create([
            'user_id' => $ssoAdmin->id,
            'workspace_id' => $ws->id,
            'device_id' => 'dev-seragam',
            'display_name' => 'CS SeragamMalang.com',
            'phone' => '62341361789',
            'status' => 'active',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/profiles' => Http::response([
                'data' => [[
                    'id' => $ws->id,
                    'name' => 'Seragam Malang',
                    'is_default' => true,
                ]],
            ], 200),
            'https://api.tebar.app/v1/accounts' => Http::response([
                'data' => [[
                    'id' => 'ig-seragam-1',
                    'profile_id' => $ws->id,
                    'platform' => 'instagram',
                    'username' => 'seragammalang',
                    'display_name' => 'Vendor Seragam Malang Sejak 1994',
                    'status' => 'active',
                    'connected_at' => '2026-12-10T00:00:00Z',
                ]],
            ], 200),
        ]);

        $this->actingAs($ssoAdmin)
            ->withSession(['tebar_profile_id' => $ws->id])
            ->get('/akun/?refresh=1')
            ->assertOk()
            ->assertSee('Vendor Seragam Malang Sejak 1994')
            ->assertSee('CS SeragamMalang.com')
            ->assertSee('Live API');
    }

    public function test_workspace_access_restriction_and_user_settings_button_hidden(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => null,
            'services.tebar.profile_id' => '',
        ]);

        $owner = User::factory()->admin()->create(['email' => 'owner@tebar.test']);
        $staff = User::factory()->create(['email' => 'staff@tebar.test', 'role' => User::ROLE_USER]);

        $wsAllowed = Workspace::query()->create([
            'name' => 'KipaIlakes',
            'owner_id' => $owner->id,
            'is_default' => true,
        ]);
        $wsBlocked = Workspace::query()->create([
            'name' => 'Seragam Malang',
            'owner_id' => $owner->id,
            'is_default' => false,
        ]);

        Setting::setMany([
            'tebar.base_url' => 'https://api.tebar.app/v1',
            'tebar.api_key' => 'tb_live_owner_secret',
            'tebar.profile_id' => $wsAllowed->id,
        ], $owner->id);

        WhatsappConnection::query()->create([
            'user_id' => $owner->id,
            'workspace_id' => $wsAllowed->id,
            'device_id' => 'dev-kikes',
            'display_name' => 'Kikes WA',
            'phone' => '6285111363380',
            'status' => 'active',
        ]);
        WhatsappConnection::query()->create([
            'user_id' => $owner->id,
            'workspace_id' => $wsBlocked->id,
            'device_id' => 'dev-seragam',
            'display_name' => 'Seragam WA',
            'phone' => '62341361789',
            'status' => 'active',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/profiles' => Http::response([
                'data' => [
                    ['id' => $wsAllowed->id, 'name' => 'KipaIlakes', 'is_default' => true],
                    ['id' => $wsBlocked->id, 'name' => 'Seragam Malang', 'is_default' => false],
                ],
            ], 200),
            'https://api.tebar.app/v1/accounts' => Http::response(['data' => []], 200),
        ]);

        // 1. Regular user with NO assigned workspace sees NO workspaces, NO accounts, NO Pengaturan button, and 403 on /settings
        $this->actingAs($staff)
            ->get('/workspace')
            ->assertOk()
            ->assertDontSee($wsAllowed->id)
            ->assertDontSee($wsBlocked->id)
            ->assertDontSee('<span class="ws-row-name">Seragam Malang</span>', false)
            ->assertDontSee(route('settings.index'), false)
            ->assertDontSee('Tebar API Key')
            ->assertDontSee('Set API Key');

        $this->actingAs($staff)->get('/settings')->assertForbidden();
        $this->actingAs($staff)->get('/settings/ai')->assertForbidden();
        $this->actingAs($staff)->getJson('/api/accounts')->assertOk()->assertJsonCount(0, 'accounts');

        // Cannot switch into unauthorized workspace or update/delete it
        $this->actingAs($staff)->postJson('/workspace/switch', [
            'profile_id' => $wsAllowed->id,
        ])->assertForbidden();
        $this->actingAs($staff)->patch('/workspace/'.$wsAllowed->id, ['name' => 'Hacked'])->assertForbidden();

        // 2. Owner/Admin grants access ONLY to KipaIlakes
        $this->actingAs($owner)
            ->postJson('/workspace/'.$wsAllowed->id.'/members', [
                'email' => $staff->email,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(1, 'members');

        // Staff now sees KipaIlakes (and Kikes WA), still does NOT see Seragam Malang (or Seragam WA)
        $this->actingAs($staff)
            ->get('/workspace')
            ->assertOk()
            ->assertSee('<span class="ws-row-name">KipaIlakes</span>', false)
            ->assertDontSee($wsBlocked->id)
            ->assertDontSee('<span class="ws-row-name">Seragam Malang</span>', false)
            ->assertDontSee('Anggota (1)'); // Member cannot manage other members

        $this->actingAs($staff)
            ->getJson('/api/accounts?refresh=1')
            ->assertOk()
            ->assertJsonCount(1, 'accounts')
            ->assertJsonPath('accounts.0.display_name', 'Kikes WA');

        $this->actingAs($staff)->postJson('/workspace/switch', [
            'profile_id' => $wsBlocked->id,
        ])->assertForbidden();

        // 3. Owner revokes access -> staff immediately loses access again
        $this->actingAs($owner)
            ->deleteJson('/workspace/'.$wsAllowed->id.'/members/'.$staff->id)
            ->assertOk()
            ->assertJsonCount(0, 'members');

        $this->actingAs($staff)
            ->getJson('/api/accounts?refresh=1')
            ->assertOk()
            ->assertJsonCount(0, 'accounts');

        // 4. Admin still sees Pengaturan link
        $this->actingAs($owner)
            ->get('/workspace')
            ->assertOk()
            ->assertSee(route('settings.index'), false);
    }

    public function test_workspace_page_exposes_and_updates_workspace_business_details(): void
    {
        config(['services.tebar.api_key' => null]);

        $ws = Workspace::query()->create([
            'id' => 'ws-biz-ui',
            'name' => 'Seragam Malang',
            'is_default' => true,
        ]);

        // /workspace renders Detail Bisnis button, dedicated modal, and business fields inside Edit modal
        $this->get('/workspace')
            ->assertOk()
            ->assertSee('Detail Bisnis')
            ->assertSee('id="ws-business-modal"', false)
            ->assertSee('id="edit-ws-biz-industry"', false)
            ->assertSee('id="ws-biz-desc"', false);

        // Editing workspace via PATCH /workspace/{id} can also update business profile details
        $this->patch('/workspace/'.$ws->id, [
            'name' => 'Seragam Malang Utama',
            'business_name' => 'Seragam Malang 1994',
            'industry' => 'Konveksi Seragam',
            'business_description' => 'Produksi seragam kantor, sekolah, dan wearpack.',
            'ideal_audience' => 'Sekolah, HRD perusahaan, panitia acara',
            'avoid_audience' => 'Sesama konveksi',
            'target_locations' => 'Malang',
        ])->assertRedirect();

        $this->assertDatabaseHas('workspaces', [
            'id' => $ws->id,
            'name' => 'Seragam Malang Utama',
        ]);
        $this->assertDatabaseHas('workspace_business_profiles', [
            'workspace_id' => $ws->id,
            'business_name' => 'Seragam Malang 1994',
            'industry' => 'Konveksi Seragam',
            'target_locations' => 'Malang',
        ]);

        // Saving via /api/automations/workspace-profile with explicit workspace_id updates that specific workspace
        $ws2 = Workspace::query()->create(['id' => 'ws-biz-other', 'name' => 'Brand Kedua', 'is_default' => false]);
        $this->withSession(['tebar_profile_id' => $ws->id])
            ->postJson('/api/automations/workspace-profile', [
                'workspace_id' => $ws2->id,
                'business_name' => 'Brand Kedua Store',
                'industry' => 'Retail Apparel',
                'business_description' => 'Menjual kaos polo perusahaan.',
                'ideal_audience' => 'Komunitas dan kantor',
                'generate_ai' => false,
            ])->assertOk()
            ->assertJsonPath('profile.workspace_id', $ws2->id)
            ->assertJsonPath('profile.business_name', 'Brand Kedua Store');
    }
}
