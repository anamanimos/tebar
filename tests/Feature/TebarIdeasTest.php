<?php

namespace Tests\Feature;

use App\Models\Idea;
use App\Models\IdeaColumn;
use App\Models\MediaAsset;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TebarIdeasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.tebar.api_key' => null]);
    }

    public function test_ideas_kanban_board_creates_default_columns_and_manages_columns_and_cards(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create([
            'id' => 'ws-ideas-1',
            'name' => 'Seragam Malang',
            'owner_id' => $user->id,
        ]);
        $this->actingAs($user);
        $this->session(['tebar_profile_id' => $ws->id]);

        // 1. Visiting /ideas seeds 3 default columns: Ide, Dikerjakan, Siap
        $this->get('/ideas')
            ->assertOk()
            ->assertSee('Ide')
            ->assertSee('Dikerjakan')
            ->assertSee('Siap')
            ->assertSee('+ Catat ide')
            ->assertSee('+ Kolom')
            ->assertSee('idea-editor-modal', false);

        $this->assertDatabaseHas('idea_columns', ['workspace_id' => $ws->id, 'name' => 'Ide']);
        $this->assertDatabaseHas('idea_columns', ['workspace_id' => $ws->id, 'name' => 'Dikerjakan']);
        $this->assertDatabaseHas('idea_columns', ['workspace_id' => $ws->id, 'name' => 'Siap', 'is_ready_column' => 1]);

        $colIde = IdeaColumn::query()->where('workspace_id', $ws->id)->where('name', 'Ide')->firstOrFail();
        $colSiap = IdeaColumn::query()->where('workspace_id', $ws->id)->where('name', 'Siap')->firstOrFail();

        // Create a local media asset to attach
        Storage::disk('local')->put('gallery_uploads/idea-img.jpg', 'img-bytes');
        $asset = MediaAsset::query()->create([
            'workspace_id' => $ws->id,
            'source' => 'composer_upload',
            'original_name' => 'idea-img.jpg',
            'stored_file' => 'idea-img.jpg',
            'disk_path' => 'gallery_uploads/idea-img.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 9,
        ]);

        // 2. Create 2 ideas and test reordering (Naik / Turun) + moving across columns (Pindah ke)
        $res1 = $this->postJson('/api/ideas', [
            'column_id' => $colIde->id,
            'content' => 'Ide Konten Pertama',
            'media_asset_ids' => [$asset->id],
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('idea.content', 'Ide Konten Pertama')
            ->assertJsonPath('idea.media_asset_ids.0', $asset->id);

        $res2 = $this->postJson('/api/ideas', [
            'column_id' => $colIde->id,
            'content' => 'Ide Konten Kedua',
        ])->assertCreated();

        $id1 = (int) $res1->json('idea.id');
        $id2 = (int) $res2->json('idea.id');

        // Move Idea 2 up (Naik)
        $this->postJson("/api/ideas/{$id2}/move", ['direction' => 'up'])->assertOk();
        $this->assertLessThan(
            Idea::query()->findOrFail($id1)->sort_order,
            Idea::query()->findOrFail($id2)->sort_order
        );

        // Update Idea 1 content and move to Siap column
        $this->patchJson("/api/ideas/{$id1}", [
            'content' => 'Draf caption seragam sekolah siap upload',
            'column_id' => $colSiap->id,
            'media_asset_ids' => [$asset->id],
        ])->assertOk()
            ->assertJsonPath('idea.column_id', $colSiap->id);

        $this->postJson("/api/ideas/{$id2}/move", ['target_column_id' => $colSiap->id])->assertOk();
        $this->assertSame($colSiap->id, Idea::query()->findOrFail($id2)->column_id);

        // 3. Converting Idea -> /posts/create?idea={id} prefills composer caption & media
        $this->get('/posts/create?idea='.$id1)
            ->assertOk()
            ->assertSee('Draf caption seragam sekolah siap upload', false)
            ->assertSee('"media_asset_id":'.$asset->id, false);

        $this->assertNotNull(Idea::query()->findOrFail($id1)->converted_post_at);

        // 4. Add, rename, and delete custom column; deleting moves its cards cleanly
        $colRes = $this->postJson('/api/ideas/columns', ['name' => 'Reels'])->assertCreated();
        $customColId = (int) $colRes->json('column.id');
        $this->patchJson("/api/ideas/columns/{$customColId}", ['name' => 'Video Reels'])->assertOk();
        $this->assertDatabaseHas('idea_columns', ['id' => $customColId, 'name' => 'Video Reels']);
        $this->deleteJson("/api/ideas/columns/{$customColId}")->assertOk();
        $this->assertNull(IdeaColumn::query()->find($customColId));

        // 5. Delete an idea
        $this->deleteJson("/api/ideas/{$id2}")->assertOk();
        $this->assertNull(Idea::query()->find($id2));
    }

    public function test_ideas_enforce_workspace_access_control(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_USER]);
        $other = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create([
            'id' => 'ws-ideas-priv',
            'name' => 'Private WS',
            'owner_id' => $owner->id,
        ]);

        $col = IdeaColumn::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $owner->id,
            'name' => 'Ide',
            'sort_order' => 1,
        ]);
        $idea = Idea::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $owner->id,
            'column_id' => $col->id,
            'content' => 'Rahasia',
            'sort_order' => 1,
        ]);

        $this->actingAs($other);
        $this->patchJson("/api/ideas/{$idea->id}", ['content' => 'Hack'])->assertForbidden();
        $this->deleteJson("/api/ideas/{$idea->id}")->assertForbidden();
        $this->patchJson("/api/ideas/columns/{$col->id}", ['name' => 'Hack'])->assertForbidden();
    }

    public function test_external_gemini_canvas_ideas_api_supports_base64_multipart_and_cors(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create([
            'id' => 'ws-canvas-1',
            'name' => 'Canvas Studio',
            'owner_id' => $user->id,
        ]);
        $otherWs = Workspace::query()->create([
            'id' => 'ws-canvas-locked',
            'name' => 'Locked WS',
            'owner_id' => User::factory()->create()->id,
        ]);

        // Ensure /ideas renders the Gemini Canvas integration modal
        $this->actingAs($user)->get('/ideas')
            ->assertOk()
            ->assertSee('btn-open-canvas-api-modal', false)
            ->assertSee('idea-canvas-modal', false);

        // Unauthenticated / invalid bearer returns 401 with CORS header
        $this->getJson('/api/ext/ideas/context')
            ->assertStatus(401)
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $tokenRes = $this->actingAs($user)->postJson('/api/dm-automation/extension/tokens', [
            'name' => 'Gemini Canvas Key',
        ])->assertCreated();
        $headers = ['Authorization' => 'Bearer '.$tokenRes->json('token')];

        // Preflight OPTIONS with browser preview Origin & Authorization/Content-Type headers succeeds cleanly
        $this->withHeaders([
            'Origin' => 'https://preview-abc.scf.usercontent.goog',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'authorization, content-type',
        ])->options('/api/ext/ideas')
            ->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', '*');

        // 1. Fetch context (workspaces with per-workspace columns + active columns with workspace_id)
        $ctxRes = $this->getJson('/api/ext/ideas/context', $headers)
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('ok', true)
            ->assertJsonPath('active_workspace_id', $ws->id)
            ->assertJsonPath('workspaces.0.id', $ws->id)
            ->assertJsonPath('workspaces.0.columns.0.workspace_id', $ws->id)
            ->assertJsonPath('workspaces.0.columns.2.name', 'Siap')
            ->assertJsonPath('columns.0.workspace_id', $ws->id)
            ->assertJsonPath('columns.0.name', 'Ide')
            ->assertJsonPath('columns.2.name', 'Siap');

        $ctxColId = (int) $ctxRes->json('columns.0.id');

        // Validation error (422) from preview origin MUST include CORS headers
        $previewHeaders = array_merge($headers, ['Origin' => 'https://preview-abc.scf.usercontent.goog']);
        $this->postJson('/api/ext/ideas', [
            'workspace_id' => $ws->id,
            'image_url' => 'not-a-valid-url',
        ], $previewHeaders)
            ->assertStatus(422)
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type, X-Extension-Token, X-API-Key, Accept, Origin, X-Requested-With');

        // Admin token without explicit workspace_id uses the exact same default workspace in context() and store()
        $admin = User::factory()->admin()->create();
        $adminTokenRes = $this->actingAs($admin)->postJson('/api/dm-automation/extension/tokens', [
            'name' => 'Admin Canvas Key',
        ])->assertCreated();
        $adminHeaders = [
            'Authorization' => 'Bearer '.$adminTokenRes->json('token'),
            'Origin' => 'https://gemini.google.com',
        ];
        $adminCtx = $this->getJson('/api/ext/ideas/context', $adminHeaders)
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $adminActiveWs = (string) $adminCtx->json('active_workspace_id');
        $adminColId = (int) $adminCtx->json('columns.0.id');
        $this->assertNotSame('', $adminActiveWs);
        $this->assertSame($adminActiveWs, $adminCtx->json('columns.0.workspace_id'));

        // Posting with column_id from context() and omitted workspace_id resolves identically
        $this->postJson('/api/ext/ideas', [
            'column_id' => $adminColId,
            'content' => 'Admin Canvas Omitted Workspace Sync',
        ], $adminHeaders)
            ->assertCreated()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('idea.workspace_id', $adminActiveWs)
            ->assertJsonPath('idea.column_id', $adminColId);

        // Posting with mismatched workspace_id (otherWs) + column_id (ctxColId from ws) is rejected cleanly with CORS
        $otherWs->update(['owner_id' => $admin->id]);
        $this->postJson('/api/ext/ideas', [
            'workspace_id' => $otherWs->id,
            'column_id' => $ctxColId,
            'content' => 'Mismatched Workspace Column',
        ], $adminHeaders)
            ->assertStatus(404)
            ->assertHeader('Access-Control-Allow-Origin', '*');

        // Forbidden workspace returns 403
        $this->postJson('/api/ext/ideas', [
            'workspace_id' => $otherWs->id,
            'content' => 'Blocked',
        ], $headers)->assertForbidden();

        // Empty payload without content or image returns 422
        $this->postJson('/api/ext/ideas', [
            'workspace_id' => $ws->id,
        ], $headers)->assertStatus(422);

        // 2. Save idea with base64 image Data URI into "Siap" column by name
        $tinyPngBase64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=';
        $b64Res = $this->postJson('/api/ext/ideas', [
            'workspace_id' => $ws->id,
            'column_name' => 'Siap',
            'content' => 'Caption promo dari Gemini Canvas',
            'images_base64' => [$tinyPngBase64],
        ], $headers);

        $b64Res->assertCreated()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('ok', true)
            ->assertJsonPath('idea.column_name', 'Siap')
            ->assertJsonPath('idea.content', 'Caption promo dari Gemini Canvas')
            ->assertJsonCount(1, 'idea.media_asset_ids');

        $b64AssetId = (int) $b64Res->json('idea.media_asset_ids.0');
        $b64Asset = MediaAsset::query()->findOrFail($b64AssetId);
        $this->assertSame('gemini_canvas', $b64Asset->source_type);
        Storage::disk('local')->assertExists($b64Asset->disk_path);

        // 3. Save idea via multipart/form-data file upload
        $file = UploadedFile::fake()->image('poster-seragam.png', 400, 400);
        $mpRes = $this->post('/api/ext/ideas', [
            'workspace_id' => $ws->id,
            'caption' => 'Poster Upload Multipart Canvas',
            'images' => [$file],
        ], array_merge($headers, ['Accept' => 'application/json']));

        $mpRes->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('idea.column_name', 'Ide')
            ->assertJsonPath('idea.content', 'Poster Upload Multipart Canvas')
            ->assertJsonCount(1, 'idea.media_asset_ids');

        $this->assertDatabaseHas('ideas', [
            'workspace_id' => $ws->id,
            'content' => 'Poster Upload Multipart Canvas',
        ]);
    }
}
