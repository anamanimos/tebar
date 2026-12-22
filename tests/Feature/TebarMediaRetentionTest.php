<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TebarMediaRetentionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        Storage::fake('local');
    }

    public function test_settings_and_post_pages_render_auto_delete_policy_options(): void
    {
        Setting::setMany([
            'storage.auto_delete_policy' => '7d',
        ], $this->admin->id);

        $this->get('/settings')
            ->assertOk()
            ->assertSee('storage_auto_delete_policy', false)
            ->assertSee('Langsung hapus setelah terupload')
            ->assertSee('Hapus otomatis setelah 1 hari')
            ->assertSee('Hapus otomatis setelah 3 hari')
            ->assertSee('Hapus otomatis setelah 7 hari')
            ->assertSee('Hapus otomatis setelah 30 hari');

        $this->get('/posts/bulk')
            ->assertOk()
            ->assertSee('bulk-auto-delete-policy', false)
            ->assertSee('window.__TEBAR_AUTO_DELETE_POLICY__ = "7d"', false);

        $this->get('/posts/create')
            ->assertOk()
            ->assertSee('composer-auto-delete-policy', false)
            ->assertSee('window.__TEBAR_AUTO_DELETE_POLICY__ = "7d"', false);
    }

    public function test_settings_update_persists_auto_delete_policy(): void
    {
        $this->post('/settings', [
            'ai_provider' => 'openai',
            'storage_driver' => 'telegram_hybrid',
            'storage_auto_delete_policy' => '3d',
        ])->assertRedirect(route('settings.index'));

        $this->assertSame('3d', Setting::getValue('storage.auto_delete_policy', null, $this->admin->id));
    }

    public function test_bulk_publish_after_upload_deletes_local_and_telegram_media_and_supports_defer(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_key',
            'services.tebar.profile_id' => 'prof-ret',
        ]);

        Setting::setMany([
            'storage.driver' => 'telegram_hybrid',
            'storage.telegram.bot_token' => '123456:ABC-DEF',
            'storage.telegram.chat_id' => '-100999888',
        ], $this->admin->id);

        Http::fake([
            'https://api.tebar.app/v1/media/upload*' => Http::response([
                'data' => ['id' => 'med-999'],
            ], 201),
            'https://api.tebar.app/v1/posts*' => Http::response([
                'data' => ['id' => 'post-999'],
            ], 201),
            'https://api.telegram.org/bot123456:ABC-DEF/deleteMessage*' => Http::response([
                'ok' => true,
                'result' => true,
            ], 200),
        ]);

        $assetId = (string) Str::uuid();
        $diskPath = "bulk_assets/{$assetId}/shared.png";
        Storage::disk('local')->put($diskPath, 'fake-png-bytes');

        $asset = MediaAsset::query()->create([
            'user_id' => $this->admin->id,
            'workspace_id' => 'prof-ret',
            'asset_id' => $assetId,
            'stored_file' => 'shared.png',
            'disk_path' => $diskPath,
            'original_name' => 'shared.png',
            'source_type' => 'manual_single',
            'storage_driver' => 'telegram_hybrid',
            'telegram_file_id' => 'tg-file-1',
            'telegram_message_id' => 4455,
            'telegram_chat_id' => '-100999888',
        ]);

        // First item defers cleanup because another queued item still needs the same image
        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => 'shared.png',
            'media_asset_id' => $asset->id,
            'filename' => 'shared-a.png',
            'caption' => 'Caption item pertama',
            'account_id' => 'acc-1',
            'platform' => 'instagram',
            'auto_delete_policy' => 'after_upload',
            'defer_auto_delete' => true,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('asset_deleted', false);

        Storage::disk('local')->assertExists($diskPath);
        $this->assertDatabaseHas('media_assets', ['id' => $asset->id]);

        // Final item deletes immediately after upload
        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => 'shared.png',
            'media_asset_id' => $asset->id,
            'filename' => 'shared-b.png',
            'caption' => 'Caption item kedua',
            'account_id' => 'acc-2',
            'platform' => 'threads',
            'auto_delete_policy' => 'after_upload',
            'defer_auto_delete' => false,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('asset_deleted', true);

        Storage::disk('local')->assertMissing($diskPath);
        $this->assertDatabaseMissing('media_assets', ['id' => $asset->id]);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'deleteMessage')
            && (int) ($req['message_id'] ?? 0) === 4455);
    }

    public function test_interval_retention_policies_and_prune_command(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_key',
            'services.tebar.profile_id' => 'prof-int',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/media/upload*' => Http::response(['data' => ['id' => 'med-777']], 201),
            'https://api.tebar.app/v1/posts*' => Http::response(['data' => ['id' => 'post-777']], 201),
            'https://api.tebar.app/v1/accounts*' => Http::response(['data' => []], 200),
        ]);

        foreach (['1d' => 1, '3d' => 3, '7d' => 7, '30d' => 30] as $policy => $days) {
            $assetId = (string) Str::uuid();
            $diskPath = "bulk_assets/{$assetId}/file_{$policy}.png";
            Storage::disk('local')->put($diskPath, 'bytes');

            $asset = MediaAsset::query()->create([
                'user_id' => $this->admin->id,
                'workspace_id' => 'prof-int',
                'asset_id' => $assetId,
                'stored_file' => "file_{$policy}.png",
                'disk_path' => $diskPath,
                'original_name' => "file_{$policy}.png",
                'source_type' => 'manual_single',
            ]);

            $this->postJson('/api/bulk-posts/publish-item', [
                'asset_id' => $assetId,
                'generated_file' => "file_{$policy}.png",
                'media_asset_id' => $asset->id,
                'filename' => "file_{$policy}.png",
                'caption' => "Caption {$policy}",
                'account_id' => 'acc-1',
                'platform' => 'instagram',
                'auto_delete_policy' => $policy,
            ])->assertCreated()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('asset_deleted', false)
                ->assertJsonPath('retention_policy', $policy);

            $asset->refresh();
            $this->assertSame($policy, $asset->retention_policy);
            $this->assertNotNull($asset->delete_after_at);
            $diffDays = now()->diffInDays($asset->delete_after_at, false);
            $this->assertGreaterThanOrEqual($days - 1, $diffDays);
            $this->assertLessThanOrEqual($days + 1, $diffDays);
        }

        // Single post composer applies retention on uploaded media_ids too
        Storage::disk('local')->put('gallery_uploads/single.png', 'single-bytes');
        $singleAsset = MediaAsset::query()->create([
            'user_id' => $this->admin->id,
            'workspace_id' => 'prof-int',
            'stored_file' => 'single.png',
            'disk_path' => 'gallery_uploads/single.png',
            'original_name' => 'single.png',
            'source_type' => 'composer_upload',
            'tebar_media_id' => 'med-single-1',
        ]);

        $this->postJson('/api/posts', [
            'content' => 'Post satuan dengan auto-delete 7 hari',
            'account_ids' => ['acc-1'],
            'media_ids' => ['med-single-1'],
            'auto_delete_policy' => '7d',
        ])->assertCreated()->assertJsonPath('ok', true);

        $singleAsset->refresh();
        $this->assertSame('7d', $singleAsset->retention_policy);
        $this->assertNotNull($singleAsset->delete_after_at);

        // Create 1 expired asset and run prune command + manual prune endpoint
        Storage::disk('local')->put('gallery_uploads/expired.png', 'old-bytes');
        $expiredAsset = MediaAsset::query()->create([
            'user_id' => $this->admin->id,
            'workspace_id' => 'prof-int',
            'stored_file' => 'expired.png',
            'disk_path' => 'gallery_uploads/expired.png',
            'original_name' => 'expired.png',
            'source_type' => 'manual_single',
            'retention_policy' => '1d',
            'delete_after_at' => now()->subHour(),
        ]);

        $this->artisan('tebar:prune-expired-media')->assertExitCode(0);

        Storage::disk('local')->assertMissing('gallery_uploads/expired.png');
        $this->assertDatabaseMissing('media_assets', ['id' => $expiredAsset->id]);
        $this->assertDatabaseHas('media_assets', ['id' => $singleAsset->id]);
        Storage::disk('local')->assertExists('gallery_uploads/single.png');

        // Also test settings manual prune endpoint on a newly expired asset
        Storage::disk('local')->put('gallery_uploads/expired2.png', 'old-bytes-2');
        $expiredAsset2 = MediaAsset::query()->create([
            'user_id' => $this->admin->id,
            'workspace_id' => 'prof-int',
            'stored_file' => 'expired2.png',
            'disk_path' => 'gallery_uploads/expired2.png',
            'original_name' => 'expired2.png',
            'source_type' => 'manual_single',
            'retention_policy' => '3d',
            'delete_after_at' => now()->subMinutes(5),
        ]);

        $this->postJson('/settings/media-prune')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('deleted_count', 1);

        Storage::disk('local')->assertMissing('gallery_uploads/expired2.png');
        $this->assertDatabaseMissing('media_assets', ['id' => $expiredAsset2->id]);
    }
}
