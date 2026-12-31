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
                'Hubungkan akun lain',
                'data-sidebar-connect="threads"',
                'data-sidebar-connect="facebook"',
                'data-sidebar-connect="tiktok"',
                'data-sidebar-connect="instagram"',
                'data-sidebar-connect="whatsapp"',
                'data-sidebar-connect="1"',
            ], false);
    }
}
