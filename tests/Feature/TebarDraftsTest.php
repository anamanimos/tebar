<?php

namespace Tests\Feature;

use App\Models\LocalDraft;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarDraftsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_single_and_bulk_pages_render_local_draft_controls(): void
    {
        config(['services.tebar.api_key' => null]);

        $this->get('/posts')
            ->assertOk()
            ->assertSee('btn-posts-local-drafts', false)
            ->assertSee('Draft Lokal');

        $this->get('/posts/create')
            ->assertOk()
            ->assertSee('btn-composer-save-draft', false)
            ->assertSee('btn-composer-drafts', false)
            ->assertSee('Simpan Draft');

        $this->get('/posts/bulk')
            ->assertOk()
            ->assertSee('btn-bulk-save-draft', false)
            ->assertSee('btn-bulk-save-draft-step5', false)
            ->assertSee('btn-bulk-drafts', false)
            ->assertSee('Simpan Draft');
    }

    public function test_local_drafts_crud_persists_in_database_without_calling_tebar_api(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_key',
            'services.tebar.profile_id' => 'prof-kipal',
        ]);

        Http::fake();

        // 1. Create a single post local draft
        $singleRes = $this->postJson('/api/drafts', [
            'kind' => 'single',
            'payload' => [
                'selected_ids' => ['acc-1'],
                'master_content' => 'Draft caption satuan tersimpan lokal di aplikasi',
                'publish_mode' => 'now',
            ],
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('draft.kind', 'single')
            ->assertJsonPath('draft.title', 'Draft caption satuan tersimpan lokal di aplikasi');

        $singleId = $singleRes->json('draft.id');

        // 2. Create a bulk post local draft
        $bulkRes = $this->postJson('/api/drafts', [
            'kind' => 'bulk',
            'items_count' => 9,
            'payload' => [
                'current_step' => 5,
                'data_grid_rows' => [['Jersey Futsal', 'Malang']],
                'batch_items' => [
                    ['uid' => 'item-1', 'variables' => ['keyword' => 'Jersey Futsal'], 'caption' => 'Halo Malang'],
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('draft.kind', 'bulk')
            ->assertJsonPath('draft.items_count', 9)
            ->assertJsonPath('draft.title', 'Bulk 9 konten — Jersey Futsal');

        $bulkId = $bulkRes->json('draft.id');

        $this->assertDatabaseHas('local_drafts', [
            'id' => $singleId,
            'kind' => 'single',
            'profile_id' => 'prof-kipal',
        ]);
        $this->assertDatabaseHas('local_drafts', [
            'id' => $bulkId,
            'kind' => 'bulk',
            'profile_id' => 'prof-kipal',
        ]);

        // 3. Update existing single draft
        $this->postJson('/api/drafts', [
            'draft_id' => $singleId,
            'kind' => 'single',
            'payload' => [
                'selected_ids' => ['acc-1', 'acc-2'],
                'master_content' => 'Draft caption satuan versi revisi',
            ],
        ])->assertOk()
            ->assertJsonPath('draft.id', $singleId)
            ->assertJsonPath('draft.title', 'Draft caption satuan versi revisi');

        // 4. Filter list by kind and delete draft — zero HTTP calls sent to Tebar API
        $this->getJson('/api/drafts?kind=bulk')
            ->assertOk()
            ->assertJsonCount(1, 'drafts')
            ->assertJsonPath('drafts.0.id', $bulkId);

        $this->deleteJson('/api/drafts/'.$singleId)
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseMissing('local_drafts', ['id' => $singleId]);
        $this->assertSame(1, LocalDraft::query()->count());

        // Crucially: zero HTTP calls were sent to Tebar API during draft CRUD
        Http::assertNothingSent();

        // 5. Verify resume URLs hydrate initial draft state cleanly
        $this->get('/posts/bulk?draft='.$bulkId)
            ->assertOk()
            ->assertSee('Jersey Futsal');
    }

    public function test_drafts_are_strictly_isolated_across_workspaces_even_for_admin_and_owner(): void
    {
        config(['services.tebar.api_key' => null]);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $wsA = Workspace::query()->create(['id' => 'ws-seragam', 'name' => 'Seragam Malang', 'source' => 'local']);
        $wsB = Workspace::query()->create(['id' => 'ws-jersey', 'name' => 'Jersey', 'source' => 'local']);

        $bulkDraftA = LocalDraft::query()->create([
            'user_id' => $admin->id,
            'kind' => 'bulk',
            'profile_id' => $wsA->id,
            'title' => 'Draft Rahasia Seragam',
            'items_count' => 3,
            'payload' => ['data_grid_rows' => [['Seragam Kantor', 'Malang']]],
        ]);
        $singleDraftA = LocalDraft::query()->create([
            'user_id' => $bulkDraftA->user_id,
            'kind' => 'single',
            'profile_id' => $wsA->id,
            'title' => 'Single Draft Seragam',
            'items_count' => 1,
            'payload' => ['master_content' => 'Konten rahasia Seragam Malang'],
        ]);

        // Inside ws-seragam: accessible cleanly
        $this->withSession(['tebar_profile_id' => $wsA->id])
            ->getJson('/api/drafts')
            ->assertOk()
            ->assertJsonCount(2, 'drafts');

        $this->withSession(['tebar_profile_id' => $wsA->id])
            ->get('/posts/bulk?draft='.$bulkDraftA->id)
            ->assertOk()
            ->assertSee('Seragam Kantor');

        // Switched to ws-jersey: CANNOT list, load via URL, view API, update, or delete ws-seragam drafts
        $this->withSession(['tebar_profile_id' => $wsB->id])
            ->getJson('/api/drafts')
            ->assertOk()
            ->assertJsonCount(0, 'drafts');

        $this->withSession(['tebar_profile_id' => $wsB->id])
            ->get('/posts/bulk?draft='.$bulkDraftA->id)
            ->assertRedirect(route('posts.bulk'));

        $this->withSession(['tebar_profile_id' => $wsB->id])
            ->get('/posts/create?draft='.$singleDraftA->id)
            ->assertRedirect(route('posts.create'));

        $this->withSession(['tebar_profile_id' => $wsB->id])
            ->getJson('/api/drafts/'.$bulkDraftA->id)
            ->assertStatus(403);

        $this->withSession(['tebar_profile_id' => $wsB->id])
            ->postJson('/api/drafts', [
                'draft_id' => $bulkDraftA->id,
                'kind' => 'bulk',
                'payload' => ['data_grid_rows' => [['Dibajak']]],
            ])
            ->assertStatus(403);

        $this->withSession(['tebar_profile_id' => $wsB->id])
            ->deleteJson('/api/drafts/'.$bulkDraftA->id)
            ->assertStatus(403);

        $this->assertDatabaseHas('local_drafts', [
            'id' => $bulkDraftA->id,
            'profile_id' => $wsA->id,
            'title' => 'Draft Rahasia Seragam',
        ]);
    }

    public function test_cleanup_published_drafts_command_removes_completed_drafts_and_keeps_incomplete_ones(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_cleanup',
        ]);

        $ws = Workspace::query()->create([
            'id' => 'ws-cleanup-test',
            'name' => 'Seragam Cleanup Test',
            'slug' => 'seragam-cleanup-test',
            'is_active' => true,
        ]);

        Http::fake([
            'https://api.tebar.app/v1/posts*' => Http::response([
                'data' => [
                    [
                        'id' => 'post-101',
                        'content' => 'WA 0341-361789 Grosir Seragam Olahraga Sekolah Terbaik di Malang Raya',
                        'status' => 'scheduled',
                        'scheduled_at' => '2026-12-07T10:00:00Z',
                        'platforms' => [['platform' => 'instagram', 'status' => 'scheduled']],
                    ],
                ],
                'next_cursor' => null,
            ], 200),
            'https://api.tebar.app/v1/accounts*' => Http::response(['data' => []], 200),
        ]);

        $userId = User::query()->firstOrFail()->id;

        $draftAllPublished = LocalDraft::query()->create([
            'user_id' => $userId,
            'kind' => 'bulk',
            'profile_id' => $ws->id,
            'title' => 'Draft Selesai Semua Status Published',
            'items_count' => 2,
            'payload' => [
                'batch_items' => [
                    ['uid' => 'a1', 'status' => 'published', 'caption' => 'Caption 1'],
                    ['uid' => 'a2', 'status' => 'published', 'caption' => 'Caption 2'],
                ],
            ],
        ]);

        $draftMatchedInTebar = LocalDraft::query()->create([
            'user_id' => $userId,
            'kind' => 'bulk',
            'profile_id' => $ws->id,
            'title' => 'Draft Stale Tapi Sudah Terposting di Tebar',
            'items_count' => 2,
            'payload' => [
                'batch_items' => [
                    ['uid' => 'b1', 'status' => 'published', 'caption' => 'Caption Lama'],
                    [
                        'uid' => 'b2',
                        'status' => 'error',
                        'caption' => 'WA 0341-361789 Grosir Seragam Olahraga Sekolah Terbaik di Malang Raya #seragam',
                        'variables' => ['keyword' => 'Grosir Seragam Olahraga'],
                    ],
                ],
            ],
        ]);

        $draftStillPending = LocalDraft::query()->create([
            'user_id' => $userId,
            'kind' => 'bulk',
            'profile_id' => $ws->id,
            'title' => 'Draft Masih Belum Publish',
            'items_count' => 2,
            'payload' => [
                'batch_items' => [
                    ['uid' => 'c1', 'status' => 'published', 'caption' => 'Sudah terbit'],
                    [
                        'uid' => 'c2',
                        'status' => 'ready',
                        'caption' => 'Konten Baru Yang Belum Pernah Masuk Tebar Sama Sekali',
                        'variables' => ['keyword' => 'Seragam Batik Custom'],
                    ],
                ],
            ],
        ]);

        $this->artisan('tebar:cleanup-published-drafts')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('local_drafts', ['id' => $draftAllPublished->id]);
        $this->assertDatabaseMissing('local_drafts', ['id' => $draftMatchedInTebar->id]);
        $this->assertDatabaseHas('local_drafts', ['id' => $draftStillPending->id]);
    }
}
