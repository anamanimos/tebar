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

    public function test_login_page_displays_sso_button_when_enabled_and_hides_when_disabled(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Masuk dengan SSO Damai Jaya')
            ->assertSee(route('sso.redirect'), false);

        Setting::setMany(['sso.enabled' => '0'], 0);

        $this->get('/login')
            ->assertOk()
            ->assertDontSee('id="btn-sso-login"', false);

        $this->get('/auth/sso/redirect')
            ->assertRedirect('/login')
            ->assertSessionHas('error');
    }

    public function test_sso_redirect_supports_custom_token_and_oidc_modes(): void
    {
        Setting::setMany([
            'sso.enabled' => '1',
            'sso.url' => 'https://app.damaijaya.my.id',
            'sso.app_uuid' => 'uuid-tebar-1234',
            'sso.mode' => 'token',
        ], 0);

        $this->get('/auth/sso/redirect')
            ->assertRedirect('https://app.damaijaya.my.id/auth/sso_request?app=uuid-tebar-1234');

        Setting::setMany(['sso.mode' => 'oidc'], 0);

        $res = $this->get('/auth/sso/redirect');
        $res->assertRedirect();
        $location = (string) $res->headers->get('Location');
        $this->assertStringStartsWith('https://app.damaijaya.my.id/oauth/authorize?', $location);
        $this->assertStringContainsString('client_id=uuid-tebar-1234', $location);
        $this->assertStringContainsString('response_type=code', $location);
        $this->assertNotEmpty(session('sso_oidc_state'));
    }

    public function test_sso_custom_token_callback_verifies_auto_registers_and_maps_roles(): void
    {
        Setting::setMany([
            'sso.enabled' => '1',
            'sso.url' => 'https://app.damaijaya.my.id',
            'sso.app_uuid' => 'uuid-tebar-1234',
            'sso.mode' => 'token',
        ], 0);

        Http::fake([
            'https://app.damaijaya.my.id/api/auth/verify-sso' => Http::sequence()
                ->push([
                    'status' => 200,
                    'success' => true,
                    'user' => [
                        'id' => 91,
                        'name' => 'Rina Marketing',
                        'email' => 'rina@damaijaya.my.id',
                        'role_id' => 4,
                        'role' => 'Customer Service',
                    ],
                ], 200)
                ->push([
                    'status' => 200,
                    'success' => true,
                    'user' => [
                        'id' => 1,
                        'name' => 'Bos Damai Jaya',
                        'email' => 'owner@damaijaya.my.id',
                        'role_id' => 1,
                        'role' => 'Super Admin',
                    ],
                ], 200)
                ->push([
                    'status' => 401,
                    'success' => false,
                    'message' => 'Token expired.',
                ], 401),
        ]);

        // 1. Regular ERP employee -> auto-created as ROLE_USER
        $this->get('/auth/sso?token=tok_staff_1&email=rina@damaijaya.my.id')
            ->assertRedirect('/');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'rina@damaijaya.my.id',
            'name' => 'Rina Marketing',
            'role' => User::ROLE_USER,
            'sso_provider' => 'damaijaya',
            'sso_id' => '91',
            'is_active' => 1,
        ]);

        // 2. Super Admin ERP (role_id=1) can launch directly even while another session is active -> auto-created as ROLE_ADMIN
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

        // 3. Invalid/expired token rejects login cleanly back to /login with error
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
            'sso.enabled' => '1',
            'sso.url' => 'https://app.damaijaya.my.id',
            'sso.app_uuid' => 'uuid-tebar-1234',
        ], 0);

        Http::fake([
            'https://app.damaijaya.my.id/api/auth/verify-sso' => Http::response([
                'status' => 200,
                'success' => true,
                'user' => [
                    'id' => 55,
                    'name' => 'Nama Baru ERP',
                    'email' => 'karyawan@damaijaya.my.id',
                    'role_id' => 1, // Even if ERP has role_id 1, existing user's explicit TEBAR role stays preserved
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

    public function test_sso_oidc_callback_verifies_state_code_and_userinfo(): void
    {
        Setting::setMany([
            'sso.enabled' => '1',
            'sso.url' => 'https://app.damaijaya.my.id',
            'sso.app_uuid' => 'uuid-oidc-1',
            'sso.client_secret' => 'sk_secret_oidc',
            'sso.mode' => 'oidc',
        ], 0);

        Http::fake([
            'https://app.damaijaya.my.id/oauth/token' => Http::response([
                'access_token' => 'acc_tok_xyz',
                'token_type' => 'Bearer',
                'expires_in' => 3600,
            ], 200),
            'https://app.damaijaya.my.id/oauth/userinfo' => Http::response([
                'sub' => 77,
                'name' => 'OIDC Admin',
                'email' => 'oidc-admin@damaijaya.my.id',
                'role' => 'Administrator',
            ], 200),
        ]);

        // Mismatched state is rejected
        $this->withSession(['sso_oidc_state' => 'expected-state'])
            ->get('/auth/sso/callback?code=auth_code_1&state=wrong-state')
            ->assertRedirect('/login')
            ->assertSessionHas('error');
        $this->assertGuest();

        // Matching state succeeds
        $this->withSession(['sso_oidc_state' => 'good-state'])
            ->get('/auth/sso/callback?code=auth_code_1&state=good-state')
            ->assertRedirect('/');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'oidc-admin@damaijaya.my.id',
            'role' => User::ROLE_ADMIN,
            'sso_provider' => 'damaijaya',
            'sso_id' => '77',
        ]);
    }

    public function test_admin_can_configure_and_test_sso_at_admin_sso_while_regular_user_cannot(): void
    {
        $regularUser = User::factory()->create(['role' => User::ROLE_USER]);
        $adminUser = User::factory()->create(['role' => User::ROLE_ADMIN]);

        // Non-admin does not see separated Administrator nav and cannot access /admin/sso*
        $this->actingAs($regularUser)
            ->get('/settings')
            ->assertOk()
            ->assertDontSee('id="sidebar-admin-nav"', false);

        $this->actingAs($regularUser)->get('/admin/sso')->assertForbidden();
        $this->actingAs($regularUser)
            ->postJson('/admin/sso/test', ['sso_url' => 'https://app.damaijaya.my.id'])
            ->assertForbidden();

        // Admin sees separated Administrator nav + dedicated /admin/sso page, saves global SSO config, and tests connection
        $this->actingAs($adminUser)
            ->get('/admin/sso')
            ->assertOk()
            ->assertSee('id="sidebar-admin-nav"', false)
            ->assertSee('id="admin-sso-form"', false)
            ->assertSee('id="btn-test-sso"', false);

        $this->actingAs($adminUser)
            ->postJson('/admin/sso', [
                'sso_enabled' => '1',
                'sso_url' => 'https://app.damaijaya.my.id/',
                'sso_mode' => 'token',
                'sso_app_uuid' => 'uuid-prod-tebar',
                'sso_client_secret' => 'sk_prod_secret',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('settings', [
            'user_id' => null,
            'key' => 'sso.app_uuid',
            'value' => 'uuid-prod-tebar',
        ]);
        $this->assertDatabaseHas('settings', [
            'user_id' => null,
            'key' => 'sso.url',
            'value' => 'https://app.damaijaya.my.id',
        ]);

        Http::fake([
            'https://app.damaijaya.my.id/oauth/.well-known/openid-configuration' => Http::response([
                'issuer' => 'https://app.damaijaya.my.id',
                'authorization_endpoint' => 'https://app.damaijaya.my.id/oauth/authorize',
            ], 200),
        ]);

        $this->actingAs($adminUser)
            ->postJson('/admin/sso/test', ['sso_url' => 'https://app.damaijaya.my.id'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('issuer', 'https://app.damaijaya.my.id');
    }
}
