<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarSsoAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_login_page_displays_erp_sso_button(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Masuk dengan ERP Damai Jaya')
            ->assertSee(route('sso.redirect'), false);
    }

    public function test_sso_redirect_follows_step_by_step_sso_request_url(): void
    {
        Setting::setMany([
            'sso_base_url' => 'https://app.damaijaya.my.id',
            'sso_client_id' => 'uuid-tebar-1234',
        ], 0);

        $this->get('/auth/sso/redirect')
            ->assertRedirect('https://app.damaijaya.my.id/auth/sso_request?app=uuid-tebar-1234');
    }

    public function test_sso_step_by_step_callback_verifies_token_auto_registers_and_maps_roles(): void
    {
        Setting::setMany([
            'sso_base_url' => 'https://app.damaijaya.my.id',
            'sso_client_id' => 'uuid-tebar-1234',
        ], 0);

        Http::fake([
            'https://app.damaijaya.my.id/api/auth/verify-sso' => Http::sequence()
                // Format 1: Api\AuthApiController { success: true, data: { user: ... } }
                ->push([
                    'success' => true,
                    'message' => 'Token verified.',
                    'data' => [
                        'user' => [
                            'id' => 91,
                            'name' => 'Rina Marketing',
                            'email' => 'rina@damaijaya.my.id',
                            'role_id' => 4,
                            'role' => 'Customer Service',
                            'is_active' => 1,
                        ],
                    ],
                ], 200)
                // Format 2: Auth\AuthApiController { status: 200, success: true, user: ... }
                ->push([
                    'status' => 200,
                    'success' => true,
                    'user' => [
                        'id' => 1,
                        'name' => 'Bos Damai Jaya',
                        'email' => 'owner@damaijaya.my.id',
                        'role_id' => 1,
                        'role' => 'Super Admin',
                        'is_active' => 1,
                    ],
                ], 200)
                // Format 3: Expired / invalid token
                ->push([
                    'success' => false,
                    'message' => 'Token expired.',
                ], 401),
        ]);

        // 1. Regular ERP staff -> auto-created as ROLE_USER
        $this->get('/auth/sso?token=tok_staff_1&email=rina@damaijaya.my.id')
            ->assertRedirect('/')
            ->assertSessionHas('toast', 'Login ERP berhasil. Selamat datang, Rina Marketing!');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'rina@damaijaya.my.id',
            'name' => 'Rina Marketing',
            'role' => User::ROLE_USER,
            'sso_provider' => 'damaijaya',
            'sso_id' => '91',
            'is_active' => 1,
        ]);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://app.damaijaya.my.id/api/auth/verify-sso'
                && $request['token'] === 'tok_staff_1'
                && $request['email'] === 'rina@damaijaya.my.id';
        });

        // 2. Super Admin ERP (role_id=1) -> auto-created as ROLE_ADMIN
        $this->get('/auth/sso?token=tok_admin_1&email=owner@damaijaya.my.id')
            ->assertRedirect('/');

        $this->assertAuthenticated();
        $this->assertSame('owner@damaijaya.my.id', auth()->user()->email);
        $this->assertDatabaseHas('users', [
            'email' => 'owner@damaijaya.my.id',
            'role' => User::ROLE_ADMIN,
            'sso_provider' => 'damaijaya',
            'sso_id' => '1',
        ]);

        auth()->logout();

        // 3. Invalid/expired token redirects back to /login with error message
        $this->get('/auth/sso?token=bad_tok&email=rina@damaijaya.my.id')
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Token expired.');
        $this->assertGuest();
    }

    public function test_sso_links_existing_user_preserving_role_and_blocks_inactive_users(): void
    {
        $existing = User::factory()->create([
            'name' => 'Nama Lama',
            'email' => 'karyawan@damaijaya.my.id',
            'role' => User::ROLE_USER,
            'is_active' => true,
        ]);

        Setting::setMany([
            'sso_base_url' => 'https://app.damaijaya.my.id',
            'sso_client_id' => 'uuid-tebar-1234',
        ], 0);

        Http::fake([
            'https://app.damaijaya.my.id/api/auth/verify-sso' => Http::response([
                'success' => true,
                'data' => [
                    'user' => [
                        'id' => 55,
                        'name' => 'Nama Baru ERP',
                        'email' => 'karyawan@damaijaya.my.id',
                        'role_id' => 1,
                        'is_active' => 1,
                    ],
                ],
            ], 200),
        ]);

        $this->get('/auth/sso?token=valid_tok&email=karyawan@damaijaya.my.id')
            ->assertRedirect('/');

        $existing->refresh();
        $this->assertSame('Nama Baru ERP', $existing->name);
        $this->assertSame('damaijaya', $existing->sso_provider);
        $this->assertSame('55', $existing->sso_id);
        $this->assertSame(User::ROLE_USER, $existing->role);

        auth()->logout();
        $existing->update(['is_active' => false]);

        $this->get('/auth/sso?token=valid_tok&email=karyawan@damaijaya.my.id')
            ->assertRedirect('/login')
            ->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_admin_can_configure_and_test_sso_at_admin_sso_while_regular_user_cannot(): void
    {
        $regularUser = User::factory()->create(['role' => User::ROLE_USER]);
        $adminUser = User::factory()->admin()->create();

        $this->actingAs($regularUser)->get('/admin/sso')->assertForbidden();
        $this->actingAs($regularUser)
            ->postJson('/admin/sso/test', ['base_url' => 'https://app.damaijaya.my.id'])
            ->assertForbidden();

        $this->actingAs($adminUser)
            ->get('/admin/sso')
            ->assertOk()
            ->assertSee('ERP Damai Jaya')
            ->assertSee('id="btn-test-erp"', false);

        $this->actingAs($adminUser)
            ->post('/admin/sso', [
                'base_url' => 'https://app.damaijaya.my.id/',
                'client_id' => 'uuid-prod-tebar',
                'client_secret' => 'sk_prod_secret',
                'api_key' => 'erp_key_123',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('settings', [
            'user_id' => null,
            'key' => 'sso_client_id',
            'value' => 'uuid-prod-tebar',
        ]);
        $this->assertDatabaseHas('settings', [
            'user_id' => null,
            'key' => 'sso.app_uuid',
            'value' => 'uuid-prod-tebar',
        ]);

        Http::fake([
            'https://app.damaijaya.my.id/api/v1/users*' => Http::response(['data' => []], 200),
        ]);

        $this->actingAs($adminUser)
            ->postJson('/admin/sso/test', ['base_url' => 'https://app.damaijaya.my.id'])
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_email_login_flashes_success_toast_and_home_exposes_it(): void
    {
        $user = User::factory()->create([
            'name' => 'Budi Santoso',
            'email' => 'budi@damaijaya.my.id',
            'password' => bcrypt('secret-pass-123'),
            'is_active' => true,
        ]);

        $res = $this->post('/login', [
            'email' => 'budi@damaijaya.my.id',
            'password' => 'secret-pass-123',
        ]);

        $res->assertRedirect('/')
            ->assertSessionHas('toast', 'Login berhasil. Selamat datang, Budi Santoso!');

        $this->actingAs($user)
            ->withSession(['toast' => 'Login ERP berhasil. Selamat datang, Budi Santoso!'])
            ->get('/')
            ->assertOk()
            ->assertSee('Login ERP berhasil. Selamat datang, Budi Santoso!', false);
    }
}
