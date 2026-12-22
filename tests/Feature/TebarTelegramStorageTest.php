<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TebarTelegramStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_settings_can_save_and_test_telegram_storage_credentials(): void
    {
        Http::fake([
            'https://api.telegram.org/bot123456:TEST_TOKEN/getMe' => Http::response([
                'ok' => true,
                'result' => ['id' => 123456, 'is_bot' => true, 'username' => 'tebar_drive_bot'],
            ], 200),
            'https://api.telegram.org/bot123456:TEST_TOKEN/getChat*' => Http::response([
                'ok' => true,
                'result' => ['id' => -100999888777, 'title' => 'TEBAR Media Vault', 'type' => 'channel'],
            ], 200),
        ]);

        $this->post('/settings', [
            'tebar_base_url' => 'https://api.tebar.app/v1',
            'ai_provider' => 'openai',
            'storage_driver' => 'telegram',
            'telegram_bot_token' => '123456:TEST_TOKEN',
            'telegram_chat_id' => '-100999888777',
        ])->assertRedirect('/settings');

        $this->assertDatabaseHas('settings', ['key' => 'storage.driver', 'value' => 'telegram']);
        $this->assertDatabaseHas('settings', ['key' => 'storage.telegram.bot_token', 'value' => '123456:TEST_TOKEN']);
        $this->assertDatabaseHas('settings', ['key' => 'storage.telegram.chat_id', 'value' => '-100999888777']);

        $this->postJson('/settings/telegram-test')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('bot_username', '@tebar_drive_bot')
            ->assertJsonPath('chat_title', 'TEBAR Media Vault');
    }

    public function test_telegram_only_storage_uploads_previews_generates_publishes_and_deletes_via_bot_api(): void
    {
        Setting::setMany([
            'storage.driver' => 'telegram',
            'storage.telegram.bot_token' => '999:TG_BOT',
            'storage.telegram.chat_id' => '-10011223344',
        ]);

        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_tg_key',
            'services.tebar.profile_id' => 'prof-tg',
        ]);

        // Create a real tiny PNG payload
        $im = imagecreatetruecolor(40, 40);
        ob_start();
        imagepng($im);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($im);

        Http::fake([
            'https://api.telegram.org/bot999:TG_BOT/sendDocument' => Http::response([
                'ok' => true,
                'result' => [
                    'message_id' => 451,
                    'document' => [
                        'file_id' => 'BQACAgUAAxkBAAIB001',
                        'file_name' => 'produk-tg.png',
                    ],
                ],
            ], 200),
            'https://api.telegram.org/bot999:TG_BOT/getFile*' => Http::response([
                'ok' => true,
                'result' => [
                    'file_id' => 'BQACAgUAAxkBAAIB001',
                    'file_path' => 'documents/file_451.png',
                ],
            ], 200),
            'https://api.telegram.org/file/bot999:TG_BOT/documents/file_451.png' => Http::response($pngBytes, 200, [
                'Content-Type' => 'image/png',
            ]),
            'https://api.telegram.org/bot999:TG_BOT/deleteMessage' => Http::response([
                'ok' => true,
                'result' => true,
            ], 200),
            'https://api.tebar.app/v1/accounts*' => Http::response(['data' => []], 200),
            'https://api.tebar.app/v1/media/upload*' => Http::response(['id' => 'tebar-media-tg-1'], 201),
            'https://api.tebar.app/v1/posts*' => Http::response(['id' => 'tebar-post-tg-1'], 201),
        ]);

        $file = UploadedFile::fake()->createWithContent('produk-tg.png', $pngBytes);

        // 1. Upload manual bulk image -> stored ONLY on Telegram, NOT on local disk
        $upRes = $this->postJson('/api/bulk-posts/upload-manual-images', [
            'source_type' => 'manual_single',
            'images' => [$file],
        ])->assertOk()
            ->assertJsonPath('ok', true);

        $assetId = $upRes->json('asset_id');
        $storedFile = $upRes->json('items.0.stored_file');
        $mediaAssetId = $upRes->json('items.0.media_asset_id');

        $asset = MediaAsset::query()->findOrFail($mediaAssetId);
        $this->assertSame('telegram', $asset->storage_driver);
        $this->assertSame('BQACAgUAAxkBAAIB001', $asset->telegram_file_id);
        $this->assertSame(451, $asset->telegram_message_id);
        $this->assertSame('-10011223344', $asset->telegram_chat_id);
        Storage::disk('local')->assertMissing($asset->disk_path);

        // 2. Preview endpoints fetch bytes transparently from Telegram
        $this->get(route('api.bulk.preview', ['assetId' => $assetId, 'file' => $storedFile]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->get(route('gallery.preview', $asset))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        // 3. Generate item & publish to Tebar using bytes fetched from Telegram
        $genRes = $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => $assetId,
            'manual_file' => $storedFile,
            'index' => 1,
            'platform' => 'instagram',
            'variables' => ['kata_kunci' => 'Jersey Kipa'],
            'caption_prompt' => 'Promo {kata_kunci}',
            'filename_prompt' => 'promo-{kata_kunci}-{index}',
            'image_mode' => 'option_a',
            'use_ai_text' => false,
            'use_ai_image' => false,
        ])->assertOk()
            ->assertJsonPath('filename', 'promo-jersey-kipa-01.png');

        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => $storedFile,
            'filename' => $genRes->json('filename'),
            'caption' => $genRes->json('caption'),
            'account_id' => 'acc-1',
            'platform' => 'instagram',
        ])->assertCreated()
            ->assertJsonPath('ok', true);

        // 4. Gallery shows Telegram badge and deleting triggers Telegram deleteMessage
        $this->get('/gallery')
            ->assertOk()
            ->assertSee('Telegram');

        $this->delete(route('gallery.destroy', $asset))
            ->assertRedirect(route('gallery.index'));

        $this->assertDatabaseMissing('media_assets', ['id' => $asset->id]);
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/deleteMessage') && $req['message_id'] === 451);
    }

    public function test_sync_local_assets_endpoint_migrates_local_files_to_telegram(): void
    {
        Setting::setMany([
            'storage.driver' => 'telegram_hybrid',
            'storage.telegram.bot_token' => '777:SYNC_BOT',
            'storage.telegram.chat_id' => '-100555666',
        ]);

        Storage::disk('local')->put('gallery_uploads/local_only.png', 'fake-png-bytes');
        $asset = MediaAsset::recordAsset([
            'stored_file' => 'local_only.png',
            'disk_path' => 'gallery_uploads/local_only.png',
            'original_name' => 'local_only.png',
            'renamed_name' => 'local_only.png',
            'source_type' => 'composer_upload',
        ], 'fake-png-bytes');

        Http::fake([
            'https://api.telegram.org/bot777:SYNC_BOT/sendDocument' => Http::response([
                'ok' => true,
                'result' => [
                    'message_id' => 888,
                    'document' => ['file_id' => 'FILE_ID_SYNCED'],
                ],
            ], 200),
        ]);

        $this->postJson('/settings/telegram-sync')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('migrated', 1)
            ->assertJsonPath('remaining_unsynced', 0);

        $asset->refresh();
        $this->assertSame('telegram_hybrid', $asset->storage_driver);
        $this->assertSame('FILE_ID_SYNCED', $asset->telegram_file_id);
        $this->assertSame(888, $asset->telegram_message_id);
    }

    public function test_bulk_upload_always_stages_to_local_disk_without_hitting_telegram_and_queues_to_instagram(): void
    {
        Setting::setMany([
            'storage.driver' => 'telegram',
            'storage.telegram.bot_token' => '999:TG_BOT',
            'storage.telegram.chat_id' => '-10011223344',
        ]);

        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_tg_key',
            'services.tebar.profile_id' => 'prof-tg',
        ]);

        $im = imagecreatetruecolor(40, 40);
        ob_start();
        imagepng($im);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($im);

        Http::fake([
            'https://api.telegram.org/*' => Http::response([
                'ok' => false,
                'error_code' => 429,
                'description' => 'Too Many Requests: retry after 16',
            ], 429),
            'https://api.tebar.app/v1/media/upload*' => Http::response(['id' => 'tebar-media-local-1'], 201),
            'https://api.tebar.app/v1/posts*' => Http::response(['id' => 'tebar-post-local-1'], 201),
        ]);

        $file1 = UploadedFile::fake()->createWithContent('batch-1.png', $pngBytes);
        $file2 = UploadedFile::fake()->createWithContent('batch-2.png', $pngBytes);

        $upRes = $this->postJson('/api/bulk-posts/upload-manual-images', [
            'source_type' => 'manual_bulk',
            'images' => [$file1, $file2],
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('storage_mode', 'local')
            ->assertJsonCount(2, 'items');

        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'api.telegram.org'));

        $assetId = $upRes->json('asset_id');
        $storedFile = $upRes->json('items.0.stored_file');
        $mediaAssetId = $upRes->json('items.0.media_asset_id');

        $asset = MediaAsset::query()->findOrFail($mediaAssetId);
        $this->assertSame('local', $asset->storage_driver);
        Storage::disk('local')->assertExists($asset->disk_path);

        // Generate & queue to Instagram directly from local staging
        $genRes = $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => $assetId,
            'manual_file' => $storedFile,
            'index' => 1,
            'platform' => 'instagram',
            'variables' => ['kata_kunci' => 'Seragam Kantor'],
            'caption_prompt' => 'Promo {kata_kunci}',
            'filename_prompt' => 'promo-{kata_kunci}-{index}',
            'image_mode' => 'option_a',
            'use_ai_text' => false,
            'use_ai_image' => false,
        ])->assertOk();

        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => $storedFile,
            'filename' => $genRes->json('filename'),
            'caption' => $genRes->json('caption'),
            'account_id' => 'acc-ig-1',
            'platform' => 'instagram',
            'scheduled_at' => '2026-12-08T10:00:00+07:00',
        ])->assertCreated()
            ->assertJsonPath('ok', true);
    }

    public function test_single_upload_falls_back_to_local_when_telegram_returns_429_rate_limit(): void
    {
        Setting::setMany([
            'storage.driver' => 'telegram',
            'storage.telegram.bot_token' => '999:TG_BOT',
            'storage.telegram.chat_id' => '-10011223344',
        ]);

        Http::fake([
            'https://api.telegram.org/bot999:TG_BOT/sendDocument' => Http::response([
                'ok' => false,
                'error_code' => 429,
                'description' => 'Too Many Requests: retry after 16',
                'parameters' => ['retry_after' => 16],
            ], 429),
        ]);

        $file = UploadedFile::fake()->createWithContent('single-fallback.png', 'fake-image-bytes');

        $res = $this->postJson('/api/bulk-posts/upload-manual-images', [
            'source_type' => 'manual_single',
            'images' => [$file],
        ])->assertOk()
            ->assertJsonPath('ok', true);

        $asset = MediaAsset::query()->findOrFail($res->json('items.0.media_asset_id'));
        $this->assertSame('local', $asset->storage_driver);
        $this->assertNull($asset->telegram_file_id);
        Storage::disk('local')->assertExists($asset->disk_path);
    }
}
