<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserApiKey;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarPublicApiV1Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_profile_dropdown_shows_api_menu_and_user_can_manage_api_keys(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $other = User::factory()->create(['role' => User::ROLE_USER]);

        $ws = Workspace::query()->create([
            'id' => 'ws-user-1',
            'name' => 'Toko User',
            'owner_id' => $user->id,
            'is_default' => true,
        ]);
        $otherWs = Workspace::query()->create([
            'id' => 'ws-other-1',
            'name' => 'Toko Orang Lain',
            'owner_id' => $other->id,
        ]);

        $this->actingAs($user);

        // Profile menu link & API Guide page render cleanly for non-admin users too
        $this->get('/')
            ->assertOk()
            ->assertSee(route('profile.api'), false)
            ->assertSee('API Keys &amp; Panduan', false);

        $this->get('/profile/api?tab=guide')
            ->assertOk()
            ->assertSee('TEBAR Public API v1')
            ->assertSee('Spesifikasi Siap Pakai untuk AI Agent &amp; LLM', false)
            ->assertSee('Alur Kerja (Workflow Recipes) &amp; Kontrak Error JSON', false)
            ->assertSee('/api/v1/posts')
            ->assertSee('Playground Uji Coba');

        // Authenticated AI downloads include user workspace IDs (and exclude admin routes for regular user)
        $this->get('/profile/api/llms.txt')
            ->assertOk()
            ->assertSee('# TEBAR Public API v1', false)
            ->assertSee($ws->id, false)
            ->assertDontSee('/api/v1/admin/users', false);

        $this->getJson('/profile/api/openapi.json')
            ->assertOk()
            ->assertJsonPath('openapi', '3.0.3')
            ->assertJsonPath('paths./api/v1/posts.get.tags.0', 'posts');

        // Reject issuing key locked to another user's workspace
        $this->postJson('/profile/api/keys', [
            'name' => 'Illegal WS Key',
            'default_workspace_id' => $otherWs->id,
            'scopes' => ['posts'],
        ])->assertStatus(403);

        // Issue key; `admin` scope is automatically stripped for non-admin users
        $createRes = $this->postJson('/profile/api/keys', [
            'name' => 'n8n Integration',
            'default_workspace_id' => $ws->id,
            'scopes' => ['posts', 'contacts', 'admin'],
            'expires_in_days' => 30,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('api_key.name', 'n8n Integration')
            ->assertJsonPath('api_key.scopes', ['posts', 'contacts']);

        $plainKey = (string) $createRes->json('plain_key');
        $keyId = (int) $createRes->json('api_key.id');
        $this->assertStringStartsWith('tbr_live_', $plainKey);

        // Another user cannot toggle or delete this key
        $this->actingAs($other);
        $this->postJson("/profile/api/keys/{$keyId}/toggle")->assertStatus(403);
        $this->deleteJson("/profile/api/keys/{$keyId}")->assertStatus(403);

        // Owner can toggle inactive and delete
        $this->actingAs($user);
        $this->postJson("/profile/api/keys/{$keyId}/toggle")
            ->assertOk()
            ->assertJsonPath('api_key.is_active', false);

        $this->deleteJson("/profile/api/keys/{$keyId}")
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_api_v1_key_auth_scopes_workspace_isolation_and_crud_endpoints(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $other = User::factory()->create(['role' => User::ROLE_USER]);
        $admin = User::factory()->admin()->create();

        $ws = Workspace::query()->create([
            'id' => 'ws-api-1',
            'name' => 'Workspace API',
            'owner_id' => $user->id,
            'is_default' => true,
        ]);
        $forbiddenWs = Workspace::query()->create([
            'id' => 'ws-api-forbidden',
            'name' => 'Workspace Rahasia',
            'owner_id' => $other->id,
        ]);

        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_key',
            'services.tebar.profile_id' => $ws->id,
        ]);

        Http::fake([
            'https://api.tebar.app/v1/accounts*' => Http::response([
                'data' => [[
                    'id' => 'acc-1',
                    'profile_id' => $ws->id,
                    'platform' => 'instagram',
                    'username' => 'toko_api',
                    'display_name' => 'Toko API',
                    'status' => 'active',
                ]],
            ], 200),
            'https://api.tebar.app/v1/posts*' => Http::response([
                'data' => [],
            ], 200),
        ]);

        $issuedScoped = UserApiKey::issue($user, [
            'name' => 'Contacts Only',
            'default_workspace_id' => $ws->id,
            'scopes' => ['contacts'],
        ]);
        $scopedKey = $issuedScoped['plain_key'];

        $issuedFullUser = UserApiKey::issue($user, [
            'name' => 'Full User Key',
            'default_workspace_id' => $ws->id,
            'scopes' => ['*'],
        ]);
        $fullUserKey = $issuedFullUser['plain_key'];

        $issuedExpired = UserApiKey::issue($user, [
            'name' => 'Expired Key',
            'scopes' => ['*'],
            'expires_at' => now()->subMinute(),
        ]);

        // 0. Public AI-ready specs are readable without auth & never leak tenant workspace IDs or admin routes
        $this->get('/api/v1/llms.txt')
            ->assertOk()
            ->assertSee('# TEBAR Public API v1', false)
            ->assertSee('/api/v1/posts', false)
            ->assertDontSee($ws->id, false)
            ->assertDontSee('/api/v1/admin/users', false);

        $this->get('/api/v1/openapi.json')
            ->assertOk()
            ->assertJsonPath('openapi', '3.0.3')
            ->assertJsonPath('paths./api/v1/posts.get.tags.0', 'posts');

        // 1. Missing, invalid, or expired keys return 401 JSON
        $this->get('/api/v1/me')->assertStatus(401)->assertJsonPath('error', 'api_key_required');
        $this->withHeader('Authorization', 'Bearer invalid_token')
            ->get('/api/v1/me')
            ->assertStatus(401)
            ->assertJsonPath('error', 'invalid_api_key');
        $this->withHeader('X-API-Key', $issuedExpired['plain_key'])
            ->get('/api/v1/me')
            ->assertStatus(401)
            ->assertJsonPath('error', 'invalid_api_key');

        // 2. Scope enforcement: `contacts` key allowed on contacts, rejected on posts
        $this->flushHeaders();
        $this->withHeader('Authorization', "Bearer {$scopedKey}")
            ->get('/api/v1/posts')
            ->assertStatus(403)
            ->assertJsonPath('error', 'insufficient_scope');

        // Contact CRUD via X-API-Key (without Authorization header)
        $this->flushHeaders();
        $contactCreate = $this->withHeader('X-API-Key', $scopedKey)
            ->post('/api/v1/contacts', [
                'name' => 'Pelanggan API',
                'phone' => '081234567890',
                'tags' => 'vip,api',
            ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('contact.name', 'Pelanggan API');

        $contactId = (int) $contactCreate->json('contact.id');

        $this->withHeader('X-API-Key', $scopedKey)
            ->get('/api/v1/contacts?q=Pelanggan')
            ->assertOk()
            ->assertJsonPath('count', 1);

        $this->withHeader('X-API-Key', $scopedKey)
            ->patch("/api/v1/contacts/{$contactId}", [
                'name' => 'Pelanggan VIP',
                'phone' => '081234567890',
            ])->assertOk()
            ->assertJsonPath('contact.name', 'Pelanggan VIP');

        $this->withHeader('X-API-Key', $scopedKey)
            ->delete("/api/v1/contacts/{$contactId}")
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->flushHeaders();
        $this->withHeaders([
            'Authorization' => "Bearer {$fullUserKey}",
            'X-Workspace-Id' => $forbiddenWs->id,
        ])->get('/api/v1/me')
            ->assertStatus(403)
            ->assertJsonPath('error', 'workspace_forbidden');

        // 4. Non-admin full key denied on admin endpoints, allowed across all standard modules
        $this->flushHeaders();
        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/admin/users')
            ->assertStatus(403)
            ->assertJsonPath('error', 'admin_required');

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('active_workspace_id', $ws->id)
            ->assertJsonPath('user.id', $user->id);

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/schema')
            ->assertOk()
            ->assertJsonPath('version', 'v1');

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/accounts')
            ->assertOk()
            ->assertJsonCount(1, 'accounts');

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/posts')
            ->assertOk();

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/gallery')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->post('/api/v1/ideas', ['content' => 'Ide Konten via API'])
            ->assertCreated()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/ideas')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $tplRes = $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->post('/api/v1/templates', [
                'name' => 'Promo API',
                'variants' => ['Halo {nama}'],
            ])->assertOk()
            ->assertJsonPath('ok', true);

        $tplId = (int) $tplRes->json('template.id');
        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->post("/api/v1/templates/{$tplId}/roll", ['vars' => ['nama' => 'Budi']])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->post('/api/v1/agents', ['name' => 'Agent API'])
            ->assertCreated()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/agents/knowledge')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/automations/status')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/dm-automation/stats')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/dm-automation/targets/groups')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/dm-automation/campaigns')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/statistics')
            ->assertOk();

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/logs')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', "Bearer {$fullUserKey}")
            ->get('/api/v1/menus')
            ->assertOk();

        // 5. Admin API Key can access admin endpoints
        $this->flushHeaders();
        $adminKey = UserApiKey::issue($admin, [
            'name' => 'Admin Automation',
            'scopes' => ['*'],
        ])['plain_key'];

        $this->withHeader('Authorization', "Bearer {$adminKey}")
            ->get('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', "Bearer {$adminKey}")
            ->get('/api/v1/admin/settings')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }
}
