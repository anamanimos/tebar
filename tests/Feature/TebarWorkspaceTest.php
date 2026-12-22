<?php

namespace Tests\Feature;

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Models\User;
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

    public function test_workspace_crud_and_switch_return_json_when_requested_via_ajax(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_owner_key',
            'services.tebar.profile_id' => '',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/profiles' => Http::response([
                'data' => [
                    'id' => 'prof-ajax-1',
                    'name' => 'Brand AJAX',
                    'external_id' => 'ext-ajax',
                ],
            ], 201),
            'https://api.tebar.app/v1/profiles/prof-ajax-1' => function ($req) {
                if ($req->method() === 'PATCH') {
                    return Http::response(['data' => ['id' => 'prof-ajax-1', 'name' => 'Brand AJAX Edited']], 200);
                }

                return Http::response(['deleted' => true], 200);
            },
        ]);

        $this->postJson('/workspace', [
            'name' => 'Brand AJAX',
            'external_id' => 'ext-ajax',
        ])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('workspace.id', 'prof-ajax-1');

        $this->postJson('/workspace/switch', [
            'profile_id' => 'prof-ajax-1',
            'workspace_name' => 'Brand AJAX',
            'redirect_to' => 'akun',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'message', 'redirect']);

        $this->patchJson('/workspace/prof-ajax-1', [
            'name' => 'Brand AJAX Edited',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->deleteJson('/workspace/prof-ajax-1')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_workspace_sync_returns_422_when_tebar_api_key_is_unconfigured(): void
    {
        config(['services.tebar.api_key' => null]);

        $this->get('/workspace')
            ->assertOk()
            ->assertSee('Sinkronkan API Tebar');

        $this->postJson('/workspace/sync')
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'unconfigured');
    }

    public function test_workspace_sync_pushes_local_relinks_matching_and_pulls_remote_profiles(): void
    {
        $owner = User::factory()->create();
        $employee = User::factory()->create();
        $this->actingAs($owner);

        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_sync_key',
            'services.tebar.profile_id' => '',
        ]);

        // Local-only workspace that matches an existing remote profile by name (should relink without duplicate POST)
        $localMatching = Workspace::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Kipallakes',
            'source' => 'local',
        ]);
        $localMatching->members()->attach($employee->id, ['role' => 'member', 'added_by' => $owner->id]);

        // Local-only workspace not yet in Tebar API (should be pushed via POST /profiles and relinked)
        $localToPush = Workspace::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Brand Lokal Baru',
            'external_id' => 'ext-lokal',
            'source' => 'local',
        ]);

        $draft = LocalDraft::query()->create([
            'user_id' => $owner->id,
            'kind' => 'bulk',
            'profile_id' => $localToPush->id,
            'title' => 'Draft Lokal',
            'items_count' => 0,
            'payload' => [],
        ]);

        $media = MediaAsset::query()->create([
            'user_id' => $owner->id,
            'workspace_id' => $localToPush->id,
            'asset_id' => 'asset-test-1',
            'stored_file' => 'test.jpg',
            'disk_path' => 'gallery/test.jpg',
            'original_name' => 'test.jpg',
        ]);

        // Stale tebar workspace no longer present on Tebar server (should be removed)
        Workspace::query()->create([
            'id' => 'prof-stale',
            'owner_id' => $owner->id,
            'name' => 'Stale Remote',
            'source' => 'tebar',
        ]);

        Http::fake(function ($req) {
            if (str_ends_with($req->url(), '/v1/profiles') && $req->method() === 'GET') {
                return Http::response([
                    'data' => [
                        [
                            'id' => 'prof-kipal',
                            'name' => 'Kipallakes',
                            'external_id' => 'kipal-ext',
                            'is_default' => true,
                        ],
                        [
                            'id' => 'prof-baru-tebar',
                            'name' => 'Brand Dari Tebar',
                            'external_id' => null,
                            'is_default' => false,
                        ],
                    ],
                ], 200);
            }

            if (str_ends_with($req->url(), '/v1/profiles') && $req->method() === 'POST') {
                return Http::response([
                    'data' => [
                        'id' => 'prof-pushed-1',
                        'name' => $req['name'],
                        'external_id' => $req['external_id'] ?? null,
                        'is_default' => false,
                    ],
                ], 201);
            }

            if (str_ends_with($req->url(), '/v1/accounts') && $req->method() === 'GET') {
                return Http::response([
                    'data' => [
                        [
                            'id' => 'acc-1',
                            'profile_id' => 'prof-kipal',
                            'platform' => 'instagram',
                            'username' => 'kipal.ig',
                            'display_name' => 'Kipal IG',
                            'status' => 'active',
                            'connected_at' => '2026-12-06T00:00:00Z',
                        ],
                    ],
                ], 200);
            }

            return Http::response([], 200);
        });

        $this->withSession(['tebar_profile_id' => $localToPush->id])
            ->postJson('/workspace/sync')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('stats.pushed', 1)
            ->assertJsonPath('stats.linked', 1)
            ->assertJsonPath('stats.removed', 1)
            ->assertJsonPath('stats.accounts', 1);

        // Session active workspace switched automatically from local UUID to pushed Tebar ID
        $this->assertEquals('prof-pushed-1', session('tebar_profile_id'));

        // Old local rows and stale remote removed; synced tebar rows exist
        $this->assertDatabaseMissing('workspaces', ['id' => $localMatching->id]);
        $this->assertDatabaseMissing('workspaces', ['id' => $localToPush->id]);
        $this->assertDatabaseMissing('workspaces', ['id' => 'prof-stale']);
        $this->assertDatabaseHas('workspaces', ['id' => 'prof-kipal', 'source' => 'tebar', 'owner_id' => $owner->id]);
        $this->assertDatabaseHas('workspaces', ['id' => 'prof-baru-tebar', 'source' => 'tebar', 'owner_id' => $owner->id]);
        $this->assertDatabaseHas('workspaces', ['id' => 'prof-pushed-1', 'source' => 'tebar', 'owner_id' => $owner->id]);

        // Employee membership, drafts, and gallery assets migrated cleanly
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => 'prof-kipal',
            'user_id' => $employee->id,
        ]);
        $this->assertDatabaseHas('local_drafts', [
            'id' => $draft->id,
            'profile_id' => 'prof-pushed-1',
        ]);
        $this->assertDatabaseHas('media_assets', [
            'id' => $media->id,
            'workspace_id' => 'prof-pushed-1',
        ]);
    }

    public function test_workspace_members_requires_manual_email_without_exposing_user_list(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create([
            'name' => 'Rahasia Karyawan',
            'email' => 'karyawan.rahasia@example.com',
        ]);
        $this->actingAs($owner);

        $ws = Workspace::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Workspace Privat',
            'source' => 'local',
        ]);

        // View must not render user datalist
        $this->get('/workspace')
            ->assertOk()
            ->assertDontSee('ws-member-candidates');

        // Members API must not expose non-member users list / candidates
        $this->getJson("/workspace/{$ws->id}/members")
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonMissingPath('candidates')
            ->assertDontSee('karyawan.rahasia@example.com');

        // Adding member by exact email (case-insensitive) succeeds
        $this->postJson("/workspace/{$ws->id}/members", [
            'email' => '  Karyawan.Rahasia@Example.COM ',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonMissingPath('candidates')
            ->assertJsonCount(1, 'members')
            ->assertJsonPath('members.0.email', 'karyawan.rahasia@example.com');

        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $ws->id,
            'user_id' => $otherUser->id,
        ]);
    }
}
