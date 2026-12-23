<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\User;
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
        $this->actingAs(User::factory()->create());
    }

    public function test_gallery_page_renders_empty_state_cleanly(): void
    {
        config(['services.tebar.api_key' => null]);

        $this->get('/gallery')
            ->assertOk()
            ->assertSee('Media')
            ->assertSee('Penyimpanan')
            ->assertSee('Belum ada media tersimpan di galeri')
            ->assertSee('Unggah Media')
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

    public function test_gallery_infinite_scroll_list_view_toggle_and_bulk_delete_work(): void
    {
        config(['services.tebar.api_key' => null]);

        $createdIds = [];
        for ($i = 1; $i <= 30; $i++) {
            $path = "gallery-test/item-{$i}.png";
            Storage::disk('local')->put($path, 'png-bytes-'.$i);
            $asset = MediaAsset::query()->create([
                'asset_id' => 'bulk-uuid-'.$i,
                'stored_file' => "item-{$i}.png",
                'disk_path' => $path,
                'original_name' => "produk-{$i}.png",
                'mime_type' => 'image/png',
                'file_size' => 1024 * $i,
                'source_type' => 'manual_bulk',
                'usages' => [],
            ]);
            $createdIds[] = $asset->id;
        }

        // Page 1 renders first 24 newest items (item-30 down to item-7), plus view switcher & bulk controls
        $this->get('/gallery')
            ->assertOk()
            ->assertSee('data-gallery-view="grid"', false)
            ->assertSee('data-gallery-view="list"', false)
            ->assertSee('id="btn-gallery-bulk-delete"', false)
            ->assertSee('id="gallery-scroll-sentinel"', false)
            ->assertSee('produk-30.png')
            ->assertSee('produk-7.png')
            ->assertDontSee('produk-1.png');

        // Page 2 via /api/gallery returns the remaining 6 items (item-6 down to item-1)
        $this->getJson('/api/gallery?page=2&per_page=24&require_file=0')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(6, 'items')
            ->assertJsonPath('items.0.display_name', 'produk-6.png')
            ->assertJsonPath('items.5.display_name', 'produk-1.png')
            ->assertJsonPath('pagination.has_more', false)
            ->assertJsonPath('pagination.filtered_total', 30);

        // Bulk delete 3 selected items removes both DB records and local files
        $deleteTargetIds = array_slice($createdIds, 0, 3);
        $this->deleteJson(route('gallery.bulk-destroy'), [
            'ids' => $deleteTargetIds,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('deleted_count', 3)
            ->assertJsonPath('stats.total', 27);

        foreach ($deleteTargetIds as $idx => $id) {
            $this->assertDatabaseMissing('media_assets', ['id' => $id]);
            $itemNum = $idx + 1;
            $this->assertFalse(Storage::disk('local')->exists("gallery-test/item-{$itemNum}.png"));
        }
    }

    public function test_gallery_supports_direct_video_upload_type_filters_and_video_playback(): void
    {
        config(['services.tebar.api_key' => null]);

        $photo = UploadedFile::fake()->image('katalog.png', 100, 100);
        $video = UploadedFile::fake()->create('demo-kemeja.mp4', 2048, 'video/mp4');

        $this->postJson(route('gallery.upload'), ['file' => $photo])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('item.is_video', false)
            ->assertJsonPath('item.media_kind', 'image');

        $vidRes = $this->postJson(route('gallery.upload'), ['file' => $video])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('item.is_video', true)
            ->assertJsonPath('item.media_kind', 'video')
            ->assertJsonPath('stats.videos', 1)
            ->assertJsonPath('stats.images', 1);

        $videoId = (int) $vidRes->json('item.id');
        $videoAsset = MediaAsset::query()->findOrFail($videoId);

        // Video renders <video> element + player modal hooks on /gallery, and filters by type=video|image
        $this->get('/gallery?type=video')
            ->assertOk()
            ->assertSee('<video src="', false)
            ->assertSee('id="gallery-player-modal"', false)
            ->assertSee('demo-kemeja.mp4')
            ->assertDontSee('katalog.png');

        $this->get('/gallery?type=image')
            ->assertOk()
            ->assertSee('katalog.png')
            ->assertDontSee('demo-kemeja.mp4');

        $this->getJson('/api/gallery?type=video')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $videoId)
            ->assertJsonPath('items.0.is_video', true);

        // Video preview streams with video/mp4 Content-Type
        $this->get(route('gallery.preview', $videoAsset))
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp4');
    }
}
