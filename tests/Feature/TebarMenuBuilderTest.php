<?php

namespace Tests\Feature;

use App\Models\CompanionMenu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TebarMenuBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_admin_can_build_save_and_delete_nested_menu_and_public_json_is_open_with_cors(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $regularUser = User::factory()->create(['role' => User::ROLE_USER]);

        // Non-admin cannot access /admin/menus
        $this->actingAs($regularUser)
            ->get('/admin/menus')
            ->assertStatus(403);

        $this->actingAs($admin);

        // /admin redirects to /admin/sso and /admin/menus renders builder
        $this->get('/admin')->assertRedirect('/admin/sso');
        $this->get('/admin/menus')
            ->assertOk()
            ->assertSee('Menu Builder JSON')
            ->assertSee('Struktur Menu (Drag &amp; Drop)', false)
            ->assertSee('/api/public/menus');

        $nestedItems = [
            [
                'id' => 'm_home',
                'label' => 'Beranda',
                'url' => '/',
                'icon' => 'home',
                'target' => '_self',
                'badge' => '',
                'classes' => '',
                'children' => [],
            ],
            [
                'id' => 'm_prod',
                'label' => 'Produk',
                'url' => '/produk',
                'icon' => 'box',
                'target' => '_self',
                'badge' => 'Baru',
                'classes' => 'highlight',
                'children' => [
                    [
                        'id' => 'm_seragam',
                        'label' => 'Seragam Sekolah',
                        'url' => '/produk/seragam',
                        'icon' => '',
                        'target' => '_blank',
                        'badge' => '',
                        'classes' => '',
                        'children' => [],
                    ],
                ],
            ],
        ];

        $this->postJson('/api/admin/menus', [
            'slug' => 'portal utama',
            'name' => 'Portal Utama',
            'description' => 'Menu aplikasi katalog pendamping',
            'is_public' => true,
            'items' => $nestedItems,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('menu.slug', 'portal-utama')
            ->assertJsonPath('menu.items.1.children.0.label', 'Seragam Sekolah');

        $this->assertDatabaseHas('companion_menus', [
            'slug' => 'portal-utama',
            'name' => 'Portal Utama',
            'is_public' => 1,
        ]);

        // Unauthenticated public JSON access works with CORS header
        auth()->logout();
        $pubShow = $this->getJson('/api/public/menus/portal-utama')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('ok', true)
            ->assertJsonPath('slug', 'portal-utama')
            ->assertJsonPath('items.1.children.0.label', 'Seragam Sekolah');

        $this->assertSame('Baru', $pubShow->json('items.1.badge'));

        // Raw array format (?raw=1)
        $this->getJson('/api/public/menus/portal-utama?raw=1')
            ->assertOk()
            ->assertJsonPath('0.label', 'Beranda')
            ->assertJsonPath('1.children.0.label', 'Seragam Sekolah');

        // Public list endpoint
        $this->getJson('/api/public/menus')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('menus.0.slug', 'portal-utama');

        // Admin can toggle menu private (hides from public endpoint) and delete
        $this->actingAs($admin);
        $this->postJson('/api/admin/menus', [
            'original_slug' => 'portal-utama',
            'slug' => 'portal-utama',
            'name' => 'Portal Utama',
            'is_public' => false,
            'items' => $nestedItems,
        ])->assertOk();

        auth()->logout();
        $this->getJson('/api/public/menus/portal-utama')->assertNotFound();

        $this->actingAs($admin);
        $this->deleteJson('/api/admin/menus/portal-utama')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertNull(CompanionMenu::query()->where('slug', 'portal-utama')->first());
    }
}
