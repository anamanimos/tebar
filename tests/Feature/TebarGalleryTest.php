<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TebarGalleryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_gallery_page_renders_empty_state_cleanly(): void
    {
        config(['services.tebar.api_key' => null]);

        $this->get('/gallery')
            ->assertOk()
            ->assertSee('Galeri Gambar &amp; Riwayat Pemakaian', false)
            ->assertSee('Belum ada gambar tersimpan di galeri')
            ->assertSee('Buka Bulk Post Generator');
    }

    public function test_manual_bulk_upload_rename_publish_and_gallery_usage_tracking(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_gallery_key',
            'services.tebar.profile_id' => 'prof-gal',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/accounts*' => Http::response(['data' => []], 200),
            'https://api.tebar.app/v1/media/upload*' => Http::response(['id' => 'media-man-99'], 201),
            'https://api.tebar.app/v1/posts*' => Http::response(['id' => 'post-man-777'], 201),
        ]);

        // 1. Upload 2 manual images in bulk
        $img1 = UploadedFile::fake()->image('produk-satu.jpg', 120, 120);
        $img2 = UploadedFile::fake()->image('produk-dua.png', 120, 120);

        $upRes = $this->postJson('/api/bulk-posts/upload-manual-images', [
            'source_type' => 'manual_bulk',
            'images' => [$img1, $img2],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(2, 'items');

        $assetId = $upRes->json('asset_id');
        $firstStored = $upRes->json('items.0.stored_file');
        $secondMediaAssetId = $upRes->json('items.1.media_asset_id');

        // 2. Rename + caption generation using manual_file without AI image call
        $genRes = $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => $assetId,
            'manual_file' => $firstStored,
            'index' => 1,
            'platform' => 'default',
            'variables' => ['kata_kunci' => 'Seragam Kerja', 'kota' => 'Malang'],
            'caption_prompt' => 'Promo {kata_kunci} di {kota} WA 081234567890',
            'filename_prompt' => 'promo-{kata_kunci}-{kota}-{index}',
            'image_mode' => 'option_a',
            'use_ai_text' => false,
            'use_ai_image' => false,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('generated_file', $firstStored)
            ->assertJsonPath('filename', 'promo-seragam-kerja-malang-01.jpg');

        // 3. Publish manual renamed image to 2 platforms simultaneously
        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => $firstStored,
            'filename' => $genRes->json('filename'),
            'caption' => $genRes->json('caption'),
            'keyword' => 'Seragam Kerja',
            'targets' => [
                [
                    'account_id' => 'acc-ig-1',
                    'platform' => 'instagram',
                    'platform_label' => 'Instagram',
                    'account_name' => 'Kipa Ilakes IG',
                ],
                [
                    'account_id' => 'acc-th-1',
                    'platform' => 'threads',
                    'platform_label' => 'Threads',
                    'account_name' => 'Kipa Ilakes Threads',
                ],
            ],
            'scheduled_at' => '2026-12-06T15:00',
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('uploaded_name', 'promo-seragam-kerja-malang-01.jpg');

        // 4. Verify Gallery lists both images and shows standardized /posts filter toolbar, Google Drive Grid/List views and usage
        $this->get('/gallery')
            ->assertOk()
            ->assertSee('btn-open-filter')
            ->assertSee('multiselect-filter-modal')
            ->assertSee('search-gallery')
            ->assertSee('gallery-count-pill')
            ->assertSee('gallery-ratio-text')
            ->assertSee('data-gallery-view="grid"', false)
            ->assertSee('data-gallery-view="list"', false)
            ->assertSee('drive-grid')
            ->assertSee('drive-list-table')
            ->assertSee('promo-seragam-kerja-malang-01.jpg')
            ->assertSee('Kipa Ilakes IG')
            ->assertSee('Kipa Ilakes Threads')
            ->assertSee('Seragam Kerja')
            ->assertSee('2026-12-06 15:00 WIB')
            ->assertSee('Dipakai 2&times;', false)
            ->assertSee('produk-dua.png')
            ->assertSee('Belum Dipublish');

        // 5. Filter by used / unused & preview endpoint
        $this->get('/gallery?usage=used')
            ->assertOk()
            ->assertSee('promo-seragam-kerja-malang-01.jpg')
            ->assertDontSee('produk-dua.png');

        $this->get('/gallery?usage=unused')
            ->assertOk()
            ->assertSee('produk-dua.png')
            ->assertDontSee('promo-seragam-kerja-malang-01.jpg');

        $asset2 = MediaAsset::query()->findOrFail($secondMediaAssetId);
        $this->get(route('gallery.preview', $asset2))
            ->assertOk();

        // 6. Delete unused asset
        $this->delete(route('gallery.destroy', $asset2))
            ->assertRedirect(route('gallery.index'));
        $this->assertDatabaseMissing('media_assets', ['id' => $asset2->id]);
    }

    public function test_gallery_destroy_returns_json_when_requested_via_ajax(): void
    {
        $asset = MediaAsset::query()->create([
            'source_type' => 'manual_single',
            'original_name' => 'ajax-hapus.png',
            'stored_file' => 'ajax-hapus.png',
            'disk_path' => 'manual_single/ajax-hapus.png',
            'mime_type' => 'image/png',
            'file_size' => 123,
            'usages' => [],
        ]);

        $this->deleteJson(route('gallery.destroy', $asset))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'message']);

        $this->assertDatabaseMissing('media_assets', ['id' => $asset->id]);
    }
}
