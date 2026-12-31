<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_home_and_akun_pages_render_empty_state_without_dummy_data_when_unconfigured(): void
    {
        config(['services.tebar.api_key' => null]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Status jaringan akun')
            ->assertSee('Belum ada akun dimuat');

        $this->get('/akun')
            ->assertOk()
            ->assertSee('Daftar Akun Terhubung')
            ->assertSee('Belum ada koneksi Tebar API')
            ->assertDontSee('Tebar Official Media');

        $this->get('/akun/')
            ->assertOk()
            ->assertSee('Belum ada koneksi Tebar API');

        $this->getJson('/api/accounts')
            ->assertOk()
            ->assertJsonPath('source', 'unconfigured')
            ->assertJsonCount(0, 'accounts');
    }

    public function test_akun_fetches_live_accounts_from_tebar_v1_accounts_endpoint(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_test_key',
            'services.tebar.profile_id' => 'prof_123',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/accounts' => Http::response([
                'data' => [
                    [
                        'id' => '497f6eca-6276-4993-bfeb-53cbbbba6f08',
                        'profile_id' => 'bfcb6779-b1f9-41fc-92d7-88f8bc1d12e8',
                        'platform' => 'threads',
                        'username' => 'toko.kopi',
                        'display_name' => 'Toko Kopi Nusantara',
                        'avatar_url' => 'https://cdn.example.com/avatar.jpg',
                        'status' => 'active',
                        'scopes' => ['threads_basic'],
                        'token_expires_at' => '2027-01-01T00:00:00Z',
                        'connected_at' => '2026-11-15T10:00:00Z',
                        'plan_suspended' => false,
                        'expired_at' => null,
                        'expired_reason' => null,
                        'permission_issues' => [],
                        'followers_count' => 1250,
                        'following_count' => null,
                        'media_count' => null,
                        'counts_updated_at' => null,
                    ],
                    [
                        'id' => '497f6eca-6276-4993-bfeb-53cbbbba6f09',
                        'profile_id' => 'bfcb6779-b1f9-41fc-92d7-88f8bc1d12e8',
                        'platform' => 'instagram',
                        'username' => 'promo.ig',
                        'display_name' => 'Promo IG',
                        'avatar_url' => null,
                        'status' => 'expired',
                        'scopes' => [],
                        'token_expires_at' => null,
                        'connected_at' => '2026-10-01T05:30:00Z',
                        'plan_suspended' => false,
                        'expired_at' => '2026-12-01T00:00:00Z',
                        'expired_reason' => 'Token kedaluwarsa',
                        'permission_issues' => [],
                        'followers_count' => 420,
                        'following_count' => 10,
                        'media_count' => 15,
                        'counts_updated_at' => null,
                    ],
                ],
            ], 200),
        ]);

        $response = $this->getJson('/api/accounts?refresh=1');

        $response->assertOk()
            ->assertJsonPath('source', 'live')
            ->assertJsonCount(2, 'accounts')
            ->assertJsonPath('accounts.0.display_name', 'Toko Kopi Nusantara')
            ->assertJsonPath('accounts.0.username', '@toko.kopi')
            ->assertJsonPath('accounts.0.platform_label', 'Threads')
            ->assertJsonPath('accounts.0.status_label', 'Terhubung')
            ->assertJsonPath('accounts.1.status_label', 'Perlu Reauth');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.tebar.app/v1/accounts'
                && $request->hasHeader('Authorization', 'Bearer tb_live_test_key')
                && $request->hasHeader('Tebar-Profile', 'prof_123');
        });
    }

    public function test_api_error_response_is_surfaced_cleanly(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_invalid',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/accounts' => Http::response([
                'error' => [
                    'code' => 'invalid_api_key',
                    'message' => 'API key is invalid or revoked',
                ],
            ], 401),
        ]);

        $this->getJson('/api/accounts?refresh=1')
            ->assertOk()
            ->assertJsonPath('source', 'live_error')
            ->assertJsonPath('error.code', 'invalid_api_key')
            ->assertJsonCount(0, 'accounts');
    }

    public function test_csv_export_returns_downloadable_csv(): void
    {
        config(['services.tebar.api_key' => null]);

        $response = $this->get('/akun/export');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
    }

    public function test_sidebar_renders_accounts_section_with_settings_and_quick_connect_buttons(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_test_key',
            'services.tebar.profile_id' => 'prof_123',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/accounts' => Http::response([
                'data' => [
                    [
                        'id' => 'acc_threads_1',
                        'profile_id' => 'prof_123',
                        'platform' => 'threads',
                        'username' => 'toko.kopi',
                        'display_name' => 'Toko Kopi Nusantara',
                        'avatar_url' => 'https://cdn.example.com/avatar.jpg',
                        'status' => 'active',
                        'connected_at' => '2026-11-15T10:00:00Z',
                    ],
                    [
                        'id' => 'acc_ig_1',
                        'profile_id' => 'prof_123',
                        'platform' => 'instagram',
                        'username' => 'seragammalang',
                        'display_name' => 'Seragam Malang',
                        'avatar_url' => null,
                        'status' => 'active',
                        'connected_at' => '2026-10-01T05:30:00Z',
                    ],
                ],
            ], 200),
            'https://api.tebar.app/v1/profiles' => Http::response(['data' => []], 200),
        ]);

        $this->get('/akun')
            ->assertOk()
            ->assertSeeInOrder([
                'id="sidebar-interaksi-group"',
                'id="sidebar-accounts-section"',
                'id="btn-sidebar-account-settings"',
                'title="Pengaturan Akun"',
                'id="btn-sidebar-add-connection"',
                'title="Tambah Koneksi"',
                'id="sidebar-accounts-list"',
                'toko.kopi',
                'seragammalang',
            ], false)
            ->assertDontSee('Hubungkan akun lain')
            ->assertDontSee('sidebar-accounts-connect', false);
    }

    public function test_akun_connect_modal_displays_tebar_connect_platforms_without_instagram(): void
    {
        Http::fake([
            'https://api.tebar.app/v1/*' => Http::response(['data' => []], 200),
        ]);

        $this->get('/akun')
            ->assertOk()
            ->assertSee('id="btn-choose-ig-aiograpi"', false)
            ->assertSee('data-tebar-connect-platform="threads"', false)
            ->assertSee('data-tebar-connect-platform="facebook"', false)
            ->assertSee('data-tebar-connect-platform="tiktok"', false)
            ->assertSee('data-tebar-connect-platform="youtube"', false)
            ->assertSee('data-tebar-connect-platform="linkedin"', false)
            ->assertSee('data-tebar-connect-platform="x"', false)
            ->assertSee('data-tebar-connect-platform="pinterest"', false)
            ->assertSee('data-tebar-connect-platform="discord"', false)
            ->assertDontSee('data-tebar-connect-platform="instagram"', false)
            ->assertDontSee('data-tebar-chip="instagram"', false)
            ->assertDontSee('publish.tebar.app', false);
    }

    public function test_create_tebar_connect_link_registers_origin_and_excludes_instagram(): void
    {
        Http::fake([
            'https://api.tebar.app/v1/connect/redirect-origins' => Http::response(['origin' => 'http://localhost'], 201),
            'https://api.tebar.app/v1/profiles/prof-123/connect-links' => Http::response([
                'url' => 'https://connect.tebar.app/c/tok_abc123',
                'profile_id' => 'prof-123',
                'expires_at' => '2026-12-31T18:00:00Z',
            ], 201),
        ]);

        $response = $this->withSession([
            'tebar_api_key' => 'tb_owner_secret_key',
            'tebar_profile_id' => 'prof-123',
        ])->postJson('/api/accounts/connect-link', [
            'platforms' => ['threads', 'instagram', 'facebook'],
            'workspace_id' => 'prof-123',
        ]);

        $response->assertOk()
            ->assertJson([
                'ok' => true,
                'url' => 'https://connect.tebar.app/c/tok_abc123',
                'profile_id' => 'prof-123',
                'platforms' => ['threads', 'facebook'],
            ]);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.tebar.app/v1/connect/redirect-origins'
                && $request->method() === 'POST'
                && ! empty($request['origin']);
        });

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.tebar.app/v1/profiles/prof-123/connect-links'
                && $request->method() === 'POST'
                && $request['platforms'] === ['threads', 'facebook']
                && ! in_array('instagram', $request['platforms'], true)
                && str_contains((string) ($request['redirect_url'] ?? ''), '/akun/connect/callback')
                && ! empty($request['state']);
        });
    }

    public function test_create_tebar_connect_link_rejects_instagram_only_and_handles_owner_key_required(): void
    {
        Http::fake([
            'https://api.tebar.app/v1/connect/redirect-origins' => Http::response([
                'error' => [
                    'code' => 'owner_key_required',
                    'message' => 'Owner API key with write scope required.',
                ],
            ], 403),
        ]);

        $this->withSession([
            'tebar_api_key' => 'tb_profile_only_key',
            'tebar_profile_id' => 'prof-123',
        ])->postJson('/api/accounts/connect-link', [
            'platform' => 'instagram',
        ])->assertStatus(422)
            ->assertJson([
                'ok' => false,
                'code' => 'instagram_excluded',
            ]);

        Http::assertNothingSent();

        $this->withSession([
            'tebar_api_key' => 'tb_profile_only_key',
            'tebar_profile_id' => 'prof-123',
        ])->postJson('/api/accounts/connect-link', [
            'platform' => 'threads',
        ])->assertStatus(403)
            ->assertJson([
                'ok' => false,
                'code' => 'owner_key_required',
            ]);
    }

    public function test_tebar_connect_callback_clears_state_and_redirects_to_akun(): void
    {
        $this->withSession([
            'tebar_api_key' => 'tb_owner_secret_key',
            'tebar_profile_id' => 'prof-123',
            'tebar_connect_state' => 'state_xyz_123',
        ])->get('/akun/connect/callback?state=state_xyz_123')
            ->assertRedirect(route('akun.index', ['refresh' => 1]))
            ->assertSessionHas('tebar_connect_status')
            ->assertSessionMissing('tebar_connect_state');

        $this->withSession([
            'tebar_connect_state' => 'state_abc',
        ])->get('/akun/connect/callback?error=access_denied&error_description=Dibatalkan+oleh+pengguna')
            ->assertRedirect(route('akun.index', ['refresh' => 1]))
            ->assertSessionHas('tebar_connect_error', 'Dibatalkan oleh pengguna');
    }
}
