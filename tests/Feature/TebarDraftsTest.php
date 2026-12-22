<?php

namespace Tests\Feature;

use App\Models\LocalDraft;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarDraftsTest extends TestCase
{
    use RefreshDatabase;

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
}
