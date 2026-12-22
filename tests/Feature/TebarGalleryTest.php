<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class TebarGalleryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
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

        // 4. Verify Gallery lists both images and shows exactly where image 1 was used
        $this->get('/gallery')
            ->assertOk()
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

        // 6. Verify /api/gallery JSON filtering (used, unused, in_use_ids) and picker buttons on /posts/create & /posts/bulk
        $this->getJson('/api/gallery?usage=used')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('stats.used', 1)
            ->assertJsonPath('stats.unused', 1)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.is_used', true);

        $this->getJson('/api/gallery?usage=unused')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $secondMediaAssetId)
            ->assertJsonPath('items.0.is_used', false);

        // Passing unused asset ID in `in_use_ids` marks it as in-use for current queue filtering
        $this->getJson('/api/gallery?usage=unused&in_use_ids='.$secondMediaAssetId)
            ->assertOk()
            ->assertJsonPath('stats.used', 2)
            ->assertJsonPath('stats.unused', 0)
            ->assertJsonCount(0, 'items');

        $this->get('/posts/create')
            ->assertOk()
            ->assertSee('id="btn-composer-pick-gallery"', false)
            ->assertSee('id="gallery-picker-modal"', false);

        // 7. Attach gallery image from /posts/create endpoint
        $this->postJson('/api/media/upload-from-gallery', [
            'media_asset_id' => $secondMediaAssetId,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('media.id', 'media-man-99')
            ->assertJsonPath('media_asset_id', $secondMediaAssetId);

        // 8. Delete unused asset
        $this->delete(route('gallery.destroy', $asset2))
            ->assertRedirect(route('gallery.index'));
        $this->assertDatabaseMissing('media_assets', ['id' => $asset2->id]);
    }

    public function test_multi_zip_upload_saves_all_images_to_gallery_and_use_gallery_images_prepares_them(): void
    {
        $im = imagecreatetruecolor(30, 30);
        ob_start();
        imagepng($im);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($im);

        $makeZip = function (array $names) use ($pngBytes): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'gal_zip_').'.zip';
            $z = new ZipArchive();
            $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            foreach ($names as $n) {
                $z->addFromString($n, $pngBytes);
            }
            $z->close();

            return new UploadedFile($path, basename($path), 'application/zip', null, true);
        };

        $zip1 = $makeZip(['a-1.png', 'a-2.png']);
        $zip2 = $makeZip(['b-1.png', 'b-2.png', 'b-3.png']);

        $up = $this->postJson('/api/bulk-posts/upload-manual-images', [
            'images' => [$zip1, $zip2],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('from_zip', true)
            ->assertJsonPath('count', 5);

        @unlink($zip1->getPathname());
        @unlink($zip2->getPathname());

        $ids = array_values(array_filter(array_map(fn ($it) => $it['media_asset_id'], $up->json('items'))));
        $this->assertCount(5, $ids);
        $this->assertSame(5, MediaAsset::query()->count());

        // Prepare selected gallery images for /posts/bulk
        $this->postJson('/api/bulk-posts/use-gallery-images', [
            'media_asset_ids' => array_slice($ids, 0, 2),
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('count', 2)
            ->assertJsonPath('items.0.media_asset_id', $ids[0])
            ->assertJsonPath('items.1.media_asset_id', $ids[1]);
    }
}
