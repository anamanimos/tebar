<?php

namespace Tests\Feature;

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarAuthAndRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_guests_are_redirected_to_login_and_can_register_as_user_role(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/settings')->assertRedirect('/login');
        $this->getJson('/api/drafts')->assertUnauthorized();

        $this->get('/login')->assertOk()->assertSee('Masuk ke TEBAR');
        $this->get('/register')->assertOk()->assertSee('Daftar Akun TEBAR');

        // Public registration always assigns `user` role, even if someone submits `role=admin`
        $this->postJson('/register', [
            'name' => 'Budi Pemilik',
            'email' => 'budi@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'role' => 'admin',
        ])
            ->assertCreated()
            ->assertJsonPath('ok', true);

        $budi = User::query()->where('email', 'budi@example.com')->firstOrFail();
        $this->assertSame(User::ROLE_USER, $budi->role);
        $this->assertAuthenticatedAs($budi);

        // Logout works via JSON
        $this->postJson('/logout')->assertOk()->assertJsonPath('ok', true);
        $this->assertGuest();

        // Login via JSON
        $this->postJson('/login', [
            'email' => 'budi@example.com',
            'password' => 'secret123',
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertAuthenticatedAs($budi);
    }

    public function test_inactive_user_cannot_login_or_access_app(): void
    {
        User::factory()->create([
            'email' => 'nonaktif@example.com',
            'password' => 'secret123',
            'is_active' => false,
        ]);

        $this->postJson('/login', [
            'email' => 'nonaktif@example.com',
            'password' => 'secret123',
        ])->assertStatus(403)->assertJsonPath('ok', false);

        $this->assertGuest();
    }

    public function test_each_user_has_isolated_personal_settings_page(): void
    {
        $userA = User::factory()->create(['name' => 'Pemilik A', 'email' => 'a@example.com']);
        $userB = User::factory()->create(['name' => 'User B', 'email' => 'b@example.com']);

        // User A saves their personal Tebar API, AI, and Telegram settings
        $this->actingAs($userA)
            ->postJson('/settings', [
                'tebar_base_url' => 'https://api-a.tebar.test/v1',
                'tebar_api_key' => 'tb_live_user_a_key',
                'ai_provider' => 'openai',
                'openai_api_key' => 'sk-user-a',
                'storage_driver' => 'telegram_hybrid',
                'telegram_bot_token' => '111:BOT_A',
                'telegram_chat_id' => '-100111',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('settings', [
            'user_id' => $userA->id,
            'key' => 'tebar.api_key',
            'value' => 'tb_live_user_a_key',
        ]);

        // User B opens /settings and sees their own empty settings, NOT User A's URL or keys
        $this->actingAs($userB)
            ->get('/settings')
            ->assertOk()
            ->assertDontSee('https://api-a.tebar.test/v1')
            ->assertDontSee('-100111')
            ->assertSee('Belum Terhubung');

        // User B saves their own Telegram Channel without affecting User A
        $this->actingAs($userB)
            ->postJson('/settings', [
                'tebar_base_url' => 'https://api-b.tebar.test/v1',
                'tebar_api_key' => 'tb_live_user_b_key',
                'ai_provider' => 'cloudflare',
                'cloudflare_account_id' => 'cf-b',
                'storage_driver' => 'local',
                'telegram_chat_id' => '-100222',
            ])
            ->assertOk();

        $this->assertSame('tb_live_user_a_key', Setting::getValue('tebar.api_key', null, $userA->id));
        $this->assertSame('tb_live_user_b_key', Setting::getValue('tebar.api_key', null, $userB->id));
        $this->assertSame('-100111', Setting::getValue('storage.telegram.chat_id', null, $userA->id));
        $this->assertSame('-100222', Setting::getValue('storage.telegram.chat_id', null, $userB->id));
    }

    public function test_only_admin_can_access_user_management_and_crud_users(): void
    {
        $regularUser = User::factory()->create(['role' => User::ROLE_USER]);
        $admin = User::factory()->admin()->create();

        // Regular user is forbidden from /admin/* and /users, and does NOT see Administrator nav
        $this->actingAs($regularUser)
            ->get('/settings')
            ->assertOk()
            ->assertDontSee('id="sidebar-admin-nav"', false);

        $this->actingAs($regularUser)->get('/users')->assertForbidden();
        $this->actingAs($regularUser)->get('/admin/users')->assertForbidden();
        $this->actingAs($regularUser)->postJson('/admin/users', [
            'name' => 'Hack',
            'email' => 'hack@example.com',
            'password' => '123456',
            'role' => 'admin',
        ])->assertForbidden();

        // Legacy /users redirects Admin to /admin/users, and Admin sees separated Administrator nav
        $this->actingAs($admin)->get('/users')->assertRedirect('/admin/users');

        $this->actingAs($admin)->get('/admin/users')
            ->assertOk()
            ->assertSee('Manajemen User')
            ->assertSee('id="sidebar-admin-nav"', false)
            ->assertSee(route('admin.sso.index'), false)
            ->assertSee('id="btn-open-merge-user"', false);

        $createRes = $this->actingAs($admin)->postJson('/admin/users', [
            'name' => 'Karyawan Baru',
            'email' => 'karyawan@example.com',
            'password' => 'secret123',
            'role' => 'user',
            'is_active' => true,
        ])->assertCreated()->assertJsonPath('ok', true);

        $newId = (int) $createRes->json('user.id');

        $this->actingAs($admin)->patchJson("/admin/users/{$newId}", [
            'name' => 'Karyawan Senior',
            'email' => 'karyawan@example.com',
            'role' => 'admin',
            'is_active' => true,
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertDatabaseHas('users', [
            'id' => $newId,
            'name' => 'Karyawan Senior',
            'role' => 'admin',
        ]);

        // Admin cannot delete themselves
        $this->actingAs($admin)->deleteJson("/admin/users/{$admin->id}")->assertStatus(422);

        $this->actingAs($admin)->deleteJson("/admin/users/{$newId}")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $newId]);
    }

    public function test_admin_can_merge_source_user_into_target_user_transferring_all_data(): void
    {
        $admin = User::factory()->admin()->create();
        $source = User::factory()->create([
            'name' => 'Akun Lama SSO',
            'email' => 'lama@damaijaya.my.id',
            'sso_provider' => 'damaijaya',
            'sso_id' => '998',
        ]);
        $target = User::factory()->create([
            'name' => 'Akun Utama',
            'email' => 'utama@damaijaya.my.id',
        ]);

        // Workspaces: 1 owned by source (target is employee), 1 workspace where source is employee
        $wsOwnedBySource = Workspace::query()->create([
            'id' => 'ws-src-owned',
            'name' => 'Toko Sumber',
            'owner_id' => $source->id,
        ]);
        $wsOwnedBySource->members()->attach($target->id, ['role' => 'employee', 'added_by' => $source->id]);

        $wsOwnedByAdmin = Workspace::query()->create([
            'id' => 'ws-admin-shared',
            'name' => 'Toko Bersama',
            'owner_id' => $admin->id,
        ]);
        $wsOwnedByAdmin->members()->attach($source->id, ['role' => 'employee', 'added_by' => $admin->id]);

        // Media asset, bulk draft & personal settings owned by source
        $asset = MediaAsset::query()->create([
            'user_id' => $source->id,
            'workspace_id' => $wsOwnedBySource->id,
            'source_type' => 'manual_single',
            'stored_file' => 'src.png',
            'disk_path' => 'manual_single/src.png',
            'mime_type' => 'image/png',
            'file_size' => 128,
        ]);

        $draft = LocalDraft::query()->create([
            'user_id' => $source->id,
            'kind' => 'bulk',
            'profile_id' => $wsOwnedBySource->id,
            'title' => 'Draft Sumber',
            'items_count' => 0,
            'payload' => ['rows' => []],
        ]);

        Setting::setMany([
            'tebar.api_key' => 'tb_target_existing',
        ], $target->id);
        Setting::setMany([
            'tebar.api_key' => 'tb_source_ignored',
            'storage.telegram.chat_id' => '-100999888',
        ], $source->id);

        // Cannot merge currently logged-in admin as source
        $this->actingAs($admin)
            ->postJson('/admin/users/merge', [
                'source_user_id' => $admin->id,
                'target_user_id' => $target->id,
            ])
            ->assertStatus(422);

        // Perform merge source -> target
        $this->actingAs($admin)
            ->postJson('/admin/users/merge', [
                'source_user_id' => $source->id,
                'target_user_id' => $target->id,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('summary.moved_owned_workspaces', 1)
            ->assertJsonPath('summary.moved_memberships', 1)
            ->assertJsonPath('summary.moved_media', 1)
            ->assertJsonPath('summary.moved_drafts', 1);

        $this->assertDatabaseMissing('users', ['id' => $source->id]);

        // Target inherits ownership, membership, media, draft, non-conflicting setting, and SSO link
        $this->assertDatabaseHas('workspaces', ['id' => 'ws-src-owned', 'owner_id' => $target->id]);
        $this->assertDatabaseMissing('workspace_user', ['workspace_id' => 'ws-src-owned', 'user_id' => $target->id]);
        $this->assertDatabaseHas('workspace_user', ['workspace_id' => 'ws-admin-shared', 'user_id' => $target->id]);
        $this->assertDatabaseHas('media_assets', ['id' => $asset->id, 'user_id' => $target->id]);
        $this->assertDatabaseHas('local_drafts', ['id' => $draft->id, 'user_id' => $target->id]);

        $this->assertSame('tb_target_existing', Setting::getValue('tebar.api_key', null, $target->id));
        $this->assertSame('-100999888', Setting::getValue('storage.telegram.chat_id', null, $target->id));

        $target->refresh();
        $this->assertSame('damaijaya', $target->sso_provider);
        $this->assertSame('998', $target->sso_id);
    }

    public function test_admin_can_fetch_and_import_users_from_app_damaijaya(): void
    {
        $regularUser = User::factory()->create(['role' => User::ROLE_USER]);
        $admin = User::factory()->admin()->create();
        $already = User::factory()->create([
            'name' => 'Staf Existing',
            'email' => 'existing@damaijaya.my.id',
            'role' => User::ROLE_USER,
        ]);

        // Non-admin forbidden
        $this->actingAs($regularUser)->postJson('/admin/users/erp')->assertForbidden();
        $this->actingAs($regularUser)->postJson('/admin/users/import-erp', [
            'users' => [['name' => 'X', 'email' => 'x@damaijaya.my.id', 'role' => 'user']],
        ])->assertForbidden();

        // /admin/users renders modal & trigger button
        $this->actingAs($admin)
            ->get('/admin/users')
            ->assertOk()
            ->assertSee('id="btn-open-erp-users"', false)
            ->assertSee('id="erp-user-import-modal"', false);

        // Missing API key prompts cleanly with needs_api_key=true
        $this->actingAs($admin)
            ->postJson('/admin/users/erp')
            ->assertStatus(422)
            ->assertJsonPath('needs_api_key', true);

        Setting::setMany(['sso.url' => 'https://app.damaijaya.my.id'], 0);

        Http::fake([
            'https://app.damaijaya.my.id/api/v1/users*' => function ($req) {
                if (($req->header('X-API-Key')[0] ?? '') !== 'erp_key_secret_99') {
                    return Http::response(['success' => false, 'message' => 'Invalid API key'], 401);
                }

                return Http::response([
                    'success' => true,
                    'data' => [
                        ['id' => 201, 'name' => 'Dewi CS', 'email' => 'dewi@damaijaya.my.id', 'role_id' => 4, 'role_name' => 'Customer Service'],
                        ['id' => 202, 'name' => 'Manager App', 'email' => 'manager@damaijaya.my.id', 'role_id' => 1, 'role_name' => 'Super Admin'],
                        ['id' => 203, 'name' => 'Staf Existing', 'email' => 'existing@damaijaya.my.id', 'role_id' => 4, 'role_name' => 'Staff'],
                    ],
                    'pagination' => ['total' => 3, 'current_page' => 1],
                ], 200);
            },
        ]);

        // Admin passes erp_api_key & saves it
        $fetchRes = $this->actingAs($admin)
            ->postJson('/admin/users/erp', [
                'search' => '',
                'erp_api_key' => 'erp_key_secret_99',
                'save_api_key' => true,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(3, 'users')
            ->assertJsonPath('users.0.suggested_role', 'user')
            ->assertJsonPath('users.0.already_exists', false)
            ->assertJsonPath('users.1.suggested_role', 'admin')
            ->assertJsonPath('users.2.already_exists', true);

        $this->assertSame('erp_key_secret_99', Setting::getValue('sso.api_key', null, 0));

        // Import selected users (2 new + 1 existing link)
        $this->actingAs($admin)
            ->postJson('/admin/users/import-erp', [
                'users' => [
                    ['erp_id' => '201', 'name' => 'Dewi CS', 'email' => 'dewi@damaijaya.my.id', 'role' => 'user'],
                    ['erp_id' => '202', 'name' => 'Manager App', 'email' => 'manager@damaijaya.my.id', 'role' => 'admin'],
                    ['erp_id' => '203', 'name' => 'Staf Existing', 'email' => 'existing@damaijaya.my.id', 'role' => 'admin'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('created_count', 2)
            ->assertJsonPath('linked_count', 1);

        $this->assertDatabaseHas('users', [
            'email' => 'dewi@damaijaya.my.id',
            'role' => User::ROLE_USER,
            'sso_provider' => 'damaijaya',
            'sso_id' => '201',
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'manager@damaijaya.my.id',
            'role' => User::ROLE_ADMIN,
            'sso_provider' => 'damaijaya',
            'sso_id' => '202',
        ]);

        // Existing user keeps their existing TEBAR role while getting SSO linked
        $already->refresh();
        $this->assertSame(User::ROLE_USER, $already->role);
        $this->assertSame('damaijaya', $already->sso_provider);
        $this->assertSame('203', $already->sso_id);
    }

    public function test_workspace_owner_can_add_employee_who_can_operate_but_cannot_manage_workspace(): void
    {
        config(['services.tebar.api_key' => null]);

        $owner = User::factory()->create(['name' => 'Bos Toko', 'email' => 'bos@example.com']);
        $employee = User::factory()->create(['name' => 'Staf Sosmed', 'email' => 'staf@example.com']);
        $outsider = User::factory()->create(['name' => 'Orang Luar', 'email' => 'luar@example.com']);

        // Owner sets personal Tebar API key
        Setting::setMany([
            'tebar.base_url' => 'https://api.tebar.app/v1',
            'tebar.api_key' => 'tb_live_bos_key',
        ], $owner->id);

        Http::fake([
            'https://api.tebar.app/v1/profiles' => function ($req) {
                if ($req->method() === 'POST') {
                    return Http::response([
                        'data' => [
                            'id' => 'ws-toko-1',
                            'name' => 'Toko Bos',
                            'external_id' => 'toko-bos',
                            'is_default' => true,
                        ],
                    ], 201);
                }

                return Http::response([
                    'data' => [[
                        'id' => 'ws-toko-1',
                        'name' => 'Toko Bos',
                        'external_id' => 'toko-bos',
                        'is_default' => true,
                    ]],
                ], 200);
            },
            'https://api.tebar.app/v1/accounts*' => Http::response([
                'data' => [[
                    'id' => 'acc-bos-1',
                    'profile_id' => 'ws-toko-1',
                    'platform' => 'instagram',
                    'username' => 'tokobos.ig',
                    'display_name' => 'Toko Bos IG',
                    'status' => 'active',
                    'connected_at' => '2026-12-06T08:00:00Z',
                ]],
            ], 200),
        ]);

        // Owner creates workspace
        $this->actingAs($owner)
            ->postJson('/workspace', ['name' => 'Toko Bos', 'external_id' => 'toko-bos'])
            ->assertCreated()
            ->assertJsonPath('ok', true);

        $ws = Workspace::query()->findOrFail('ws-toko-1');
        $this->assertSame($owner->id, (int) $ws->owner_id);

        // Owner adds employee as Karyawan to workspace
        $this->actingAs($owner)
            ->postJson("/workspace/{$ws->id}/members", ['email' => 'staf@example.com'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(1, 'members');

        // Owner adds a gallery image scoped to Toko Bos
        $asset = MediaAsset::query()->create([
            'user_id' => $owner->id,
            'workspace_id' => $ws->id,
            'source_type' => 'manual_single',
            'original_name' => 'banner-bos.png',
            'stored_file' => 'banner-bos.png',
            'disk_path' => 'manual_single/banner-bos.png',
            'mime_type' => 'image/png',
            'file_size' => 256,
            'usages' => [],
        ]);

        // Employee sees Toko Bos as "Karyawan" and can switch + see owner's accounts & gallery in that workspace
        $this->actingAs($employee)
            ->get('/workspace')
            ->assertOk()
            ->assertSee('Toko Bos')
            ->assertSee('Karyawan')
            ->assertSee('Pemilik: Bos Toko');

        $this->actingAs($employee)
            ->postJson('/workspace/switch', [
                'profile_id' => $ws->id,
                'workspace_name' => 'Toko Bos',
            ])
            ->assertOk();

        $this->actingAs($employee)
            ->withSession(['tebar_profile_id' => $ws->id])
            ->get('/akun')
            ->assertOk()
            ->assertSee('Toko Bos IG');

        $this->actingAs($employee)
            ->get('/gallery')
            ->assertOk()
            ->assertSee('banner-bos.png');

        // Employee CANNOT edit, delete, or manage members of Toko Bos
        $this->actingAs($employee)
            ->patchJson("/workspace/{$ws->id}", ['name' => 'Diubah Karyawan'])
            ->assertForbidden();

        $this->actingAs($employee)
            ->deleteJson("/workspace/{$ws->id}")
            ->assertForbidden();

        $this->actingAs($employee)
            ->postJson("/workspace/{$ws->id}/members", ['email' => 'luar@example.com'])
            ->assertForbidden();

        // Outsider CANNOT see, switch to, or delete asset in Toko Bos
        $this->actingAs($outsider)
            ->postJson('/workspace/switch', ['profile_id' => $ws->id])
            ->assertForbidden();

        $this->actingAs($outsider)
            ->deleteJson(route('gallery.destroy', $asset))
            ->assertForbidden();

        // Owner can remove employee
        $this->actingAs($owner)
            ->deleteJson("/workspace/{$ws->id}/members/{$employee->id}")
            ->assertOk()
            ->assertJsonCount(0, 'members');
    }

    public function test_settings_stay_owner_bound_and_employee_gallery_upload_saves_to_selected_workspace(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        config([
            'services.tebar.api_key' => null,
            'services.ai.openai.api_key' => null,
            'services.telegram_storage.bot_token' => '',
            'services.telegram_storage.chat_id' => '',
        ]);

        $owner = User::factory()->create(['name' => 'Pemilik Utama', 'email' => 'pemilik@example.com']);
        $employee = User::factory()->create(['name' => 'Karyawan Galeri', 'email' => 'karyawan.gal@example.com']);
        $outsider = User::factory()->create(['name' => 'Pihak Luar', 'email' => 'outsider@example.com']);

        // Owner configures personal Tebar API, AI Provider, and Telegram Hybrid storage
        Setting::setMany([
            'tebar.base_url' => 'https://api-owner.tebar.test/v1',
            'tebar.api_key' => 'tb_live_owner_secret',
            'ai.provider' => 'openai',
            'ai.openai.base_url' => 'https://ai-owner.example.com/v1',
            'ai.openai.api_key' => 'sk_owner_ai_secret',
            'ai.openai.text_model' => 'gpt-4o-mini',
            'storage.driver' => 'telegram_hybrid',
            'storage.telegram.bot_token' => '777:OWNER_BOT',
            'storage.telegram.chat_id' => '-100555444333',
        ], $owner->id);

        $wsOne = Workspace::query()->create(['id' => 'ws-owner-1', 'name' => 'Workshop Satu', 'owner_id' => $owner->id]);
        $wsTwo = Workspace::query()->create(['id' => 'ws-owner-2', 'name' => 'Workshop Dua', 'owner_id' => $owner->id]);
        $wsOne->members()->attach($employee->id, ['role' => 'employee', 'added_by' => $owner->id]);

        // Employee's /settings remains completely empty (cannot see Owner's keys) & cannot mutate Owner's bulk AI config
        $this->actingAs($employee)
            ->get('/settings')
            ->assertOk()
            ->assertDontSee('-100555444333')
            ->assertDontSee('tb_live_owner_secret');

        $this->actingAs($employee)
            ->withSession(['tebar_profile_id' => $wsOne->id])
            ->postJson('/api/bulk-posts/ai-config', ['provider' => 'openai'])
            ->assertForbidden();

        Http::fake([
            'https://api.telegram.org/bot777:OWNER_BOT/sendDocument' => Http::response([
                'ok' => true,
                'result' => [
                    'message_id' => 881,
                    'document' => ['file_id' => 'BQAC_OWNER_EMP_001', 'file_name' => 'foto-karyawan.png'],
                ],
            ], 200),
            'https://ai-owner.example.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => json_encode(['caption' => 'Caption pakai AI pemilik', 'filename' => 'foto-ai'])]]],
            ], 200),
            'https://api-owner.tebar.test/v1/accounts*' => Http::response(['data' => []], 200),
        ]);

        // Outsider cannot upload into owner's workspace
        $fileOut = \Illuminate\Http\UploadedFile::fake()->image('hack.png', 80, 80);
        $this->actingAs($outsider)
            ->postJson('/gallery/upload', [
                'workspace_id' => $wsOne->id,
                'images' => [$fileOut],
            ])
            ->assertForbidden();

        // Employee uploads directly to /gallery while Workshop Satu is selected -> uses Owner's Telegram & saves to ws-owner-1
        $fileEmp = \Illuminate\Http\UploadedFile::fake()->image('foto-karyawan.png', 100, 100);
        $this->actingAs($employee)
            ->withSession(['tebar_profile_id' => $wsOne->id])
            ->postJson('/gallery/upload', [
                'workspace_id' => $wsOne->id,
                'images' => [$fileEmp],
            ])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('workspace_id', $wsOne->id)
            ->assertJsonPath('uploaded_count', 1);

        $this->assertDatabaseHas('media_assets', [
            'user_id' => $employee->id,
            'workspace_id' => $wsOne->id,
            'original_name' => 'foto-karyawan.png',
            'telegram_file_id' => 'BQAC_OWNER_EMP_001',
            'telegram_chat_id' => '-100555444333',
        ]);

        // Both Employee and Owner see the image inside Workshop Satu gallery, while Workshop Dua remains isolated
        $this->actingAs($employee)
            ->withSession(['tebar_profile_id' => $wsOne->id])
            ->get('/gallery')
            ->assertOk()
            ->assertSee('Workshop Satu')
            ->assertSee('foto-karyawan.png');

        $this->actingAs($owner)
            ->withSession(['tebar_profile_id' => $wsOne->id])
            ->get('/gallery')
            ->assertOk()
            ->assertSee('foto-karyawan.png');

        $this->actingAs($owner)
            ->withSession(['tebar_profile_id' => $wsTwo->id])
            ->get('/gallery')
            ->assertOk()
            ->assertSee('Workshop Dua')
            ->assertDontSee('foto-karyawan.png');

        // Employee operating inside Workshop Satu uses Owner's Telegram & AI Provider automatically
        $bulkImg = \Illuminate\Http\UploadedFile::fake()->image('kemeja.png', 100, 100);
        $bulkUp = $this->actingAs($employee)
            ->withSession(['tebar_profile_id' => $wsOne->id])
            ->postJson('/api/bulk-posts/upload-manual-images', [
                'source_type' => 'manual_single',
                'images' => [$bulkImg],
            ])
            ->assertOk();

        $this->actingAs($employee)
            ->withSession(['tebar_profile_id' => $wsOne->id])
            ->postJson('/api/bulk-posts/generate-item', [
                'asset_id' => $bulkUp->json('asset_id'),
                'manual_file' => $bulkUp->json('items.0.stored_file'),
                'index' => 1,
                'platform' => 'instagram',
                'variables' => ['produk' => 'Kemeja'],
                'caption_prompt' => 'Buat caption {produk}',
                'filename_prompt' => 'kemeja-{index}',
                'image_mode' => 'option_a',
                'use_ai_text' => true,
                'use_ai_image' => false,
            ])
            ->assertOk()
            ->assertJsonPath('caption', 'Caption pakai AI pemilik');
    }

    public function test_header_has_user_dropdown_and_removes_api_cards_fab_and_sidebar_footer(): void
    {
        $user = User::factory()->create(['name' => 'Hariadi', 'email' => 'hariadi@example.com']);

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('id="topbar-user-menu"', false)
            ->assertSee('id="btn-user-menu"', false)
            ->assertSee('id="user-menu-popover"', false)
            ->assertSee('id="btn-logout"', false)
            ->assertSee('Hariadi')
            ->assertDontSee('class="sidebar-ai-card"', false)
            ->assertDontSee('class="sidebar-footer"', false)
            ->assertDontSee('class="topbar-ai-btn"', false)
            ->assertDontSee('class="fab-ai"', false);
    }

    public function test_saving_draft_backfills_workspace_on_legacy_media_so_employee_sees_them_in_gallery(): void
    {
        $owner = User::factory()->create();
        $employee = User::factory()->create();
        $ws = Workspace::query()->create(['id' => 'ws-seragam', 'name' => 'Seragam Malang', 'owner_id' => $owner->id]);
        $ws->members()->attach($employee->id, ['role' => 'employee', 'added_by' => $owner->id]);

        // Simulate legacy asset uploaded without workspace_id (e.g. before workspace binding existed)
        $legacyAsset = MediaAsset::query()->create([
            'user_id' => $owner->id,
            'workspace_id' => null,
            'asset_id' => '107ca0d4-7188-4014-8035-94cec89dfd0a',
            'source_type' => 'manual_bulk',
            'original_name' => 'seragam-legacy.png',
            'stored_file' => 'manual_001_abc.png',
            'disk_path' => 'bulk_assets/107ca0d4-7188-4014-8035-94cec89dfd0a/manual_001_abc.png',
            'mime_type' => 'image/png',
            'file_size' => 120,
        ]);

        // Before draft sync, employee in Seragam Malang doesn't see un-scoped asset
        $this->actingAs($employee)
            ->withSession(['tebar_profile_id' => $ws->id])
            ->get('/gallery')
            ->assertOk()
            ->assertDontSee('seragam-legacy.png');

        // Saving draft inside Seragam Malang automatically binds referenced assets to Seragam Malang
        $this->actingAs($owner)
            ->withSession(['tebar_profile_id' => $ws->id])
            ->postJson('/api/drafts', [
                'kind' => 'bulk',
                'title' => 'Draft Seragam',
                'items_count' => 1,
                'payload' => [
                    'manual_asset_id' => '107ca0d4-7188-4014-8035-94cec89dfd0a',
                    'batch_items' => [
                        ['asset_id' => '107ca0d4-7188-4014-8035-94cec89dfd0a', 'media_asset_id' => $legacyAsset->id],
                    ],
                ],
            ])
            ->assertCreated();

        $legacyAsset->refresh();
        $this->assertSame($ws->id, $legacyAsset->workspace_id);

        // Now employee inside Seragam Malang sees the image in /gallery
        $this->actingAs($employee)
            ->withSession(['tebar_profile_id' => $ws->id])
            ->get('/gallery')
            ->assertOk()
            ->assertSee('seragam-legacy.png');
    }
}
