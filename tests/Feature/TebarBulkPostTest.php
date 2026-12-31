<?php

namespace Tests\Feature;

use App\Models\InstagramConnection;
use App\Models\RecurringPostSchedule;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappConnection;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class TebarBulkPostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_posts_page_has_bulk_button_and_bulk_page_renders(): void
    {
        config(['services.tebar.api_key' => null]);

        $this->get('/posts')
            ->assertOk()
            ->assertSee('Bulk Post')
            ->assertSee('/posts/bulk');

        $this->get('/posts/bulk')
            ->assertOk()
            ->assertSee('Bulk Post Generator')
            ->assertSee('id="bulk-wizard-hud"', false)
            ->assertSee('id="hud-total-contents"', false)
            ->assertSee('data-bulk-step-btn="1"', false)
            ->assertSee('data-bulk-step-btn="4"', false)
            ->assertDontSee('data-bulk-step-btn="5"', false)
            ->assertSee('data-bulk-step-panel="1"', false)
            ->assertSee('data-bulk-step-panel="4"', false)
            ->assertDontSee('data-bulk-step-panel="5"', false)
            ->assertDontSee('3. Gambar Acuan')
            ->assertSee('id="bulk-wizard-footer"', false)
            ->assertSee('Generator Caption, Judul + Artikel')
            ->assertSee('Estimasi Total Konten Terjadwal')
            ->assertSee('Format Nama File')
            ->assertSee('id="bulk-filename-prompt"', false)
            ->assertSee('3. Penjadwalan Bertahap')
            ->assertSee('4. Preview Batch')
            ->assertSee('id="bulk-interval-val"', false)
            ->assertSee('id="bulk-interval-max"', false)
            ->assertSee('id="btn-bulk-recalc-schedule"', false)
            ->assertSee('id="bulk-past-schedule-modal"', false)
            ->assertSee('id="bulk-row-action-menu"', false)
            ->assertSee('>Aksi</th>', false)
            ->assertSee('Pengaturan API &amp; AI', false)
            ->assertSee('id="btn-bulk-prepare"', false)
            ->assertSee('id="btn-bulk-upload-images"', false)
            ->assertSee('Upload Gambar Bulk')
            ->assertSee('id="btn-bulk-pick-gallery"', false)
            ->assertSee('id="btn-bulk-google-canvas"', false)
            ->assertSee('Tambahkan Gambar lewat Google Canvas')
            ->assertSee('id="bulk-google-canvas-modal"', false)
            ->assertSee('id="gallery-picker-modal"', false)
            ->assertSee('https://share.gemini.google/KDmZIiXytLbB')
            ->assertSee('id="bulk-hud-gemini-count"', false)
            ->assertSee('id="bulk-step5-gemini-count"', false)
            ->assertSee('accept="image/*,.zip,application/zip"', false)
            ->assertSee('id="bulk-platform-image-mode"', false)
            ->assertSee('Beda platform gambar sama')
            ->assertSee('Beda platform beda gambar')
            ->assertDontSee('id="btn-bulk-generate"', false)
            ->assertSee('id="bulk-step5-status-bar"', false)
            ->assertSee('data-bulk-filter="error"', false)
            ->assertSee('id="btn-bulk-retry-errors"', false)
            ->assertSee('id="bulk-autosave-indicator"', false)
            ->assertSee('Tebar API')
            ->assertSee('Aiograpi')
            ->assertSee('GOWA')
            ->assertSee('Jadwalkan Semua');
    }

    public function test_excel_and_csv_parser_endpoints_extract_columns_and_rows(): void
    {
        $csvContent = "Kata Kunci;Kota;Info WA\nJersey Futsal;Malang;081234567890\nSeragam Kantor;Surabaya;081234567890\n";
        $csvFile = UploadedFile::fake()->createWithContent('keywords.csv', $csvContent);

        $this->postJson('/api/bulk-posts/parse-excel', ['file' => $csvFile])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('columns_count', 3)
            ->assertJsonPath('total_rows', 3)
            ->assertJsonPath('raw_rows.1.0', 'Jersey Futsal')
            ->assertJsonPath('raw_rows.2.1', 'Surabaya');

        // Build a minimal real .xlsx archive with ZipArchive to verify native XLSX parsing
        $xlsxTemp = tempnam(sys_get_temp_dir(), 'xlsx_test_').'.xlsx';
        $zip = new ZipArchive();
        $zip->open($xlsxTemp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Keyword</t></si><si><t>Kota</t></si><si><t>Kaos Polo</t></si><si><t>Bandung</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row><row r="2"><c r="A2" t="s"><v>2</v></c><c r="B2" t="s"><v>3</v></c></row></sheetData></worksheet>');
        $zip->close();

        $xlsxUpload = new UploadedFile($xlsxTemp, 'data.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->postJson('/api/bulk-posts/parse-excel', ['file' => $xlsxUpload])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('columns_count', 2)
            ->assertJsonPath('total_rows', 2)
            ->assertJsonPath('raw_rows.0.0', 'Keyword')
            ->assertJsonPath('raw_rows.1.0', 'Kaos Polo')
            ->assertJsonPath('raw_rows.1.1', 'Bandung');

        @unlink($xlsxTemp);

        // Verify plain .txt single-column line-by-line import keeps commas inside a keyword line
        $txtFile = UploadedFile::fake()->createWithContent('list.txt', "Jersey Futsal, Paket Hemat\nKaos Event\n");
        $this->postJson('/api/bulk-posts/parse-excel', ['file' => $txtFile])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('columns_count', 1)
            ->assertJsonPath('total_rows', 2)
            ->assertJsonPath('raw_rows.0.0', 'Jersey Futsal, Paket Hemat')
            ->assertJsonPath('raw_rows.1.0', 'Kaos Event');
    }

    public function test_bulk_ai_generate_supports_openai_and_cloudflare_with_option_a_b_and_publish(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_bulk_key',
            'services.tebar.profile_id' => 'prof-1',
        ]);

        // Create a real tiny 120x120 PNG binary for GD Opsi B testing
        $im = imagecreatetruecolor(120, 120);
        ob_start();
        imagepng($im);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($im);
        $pngB64 = base64_encode($pngBytes);

        Http::fake([
            'https://custom.openai.test/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'caption' => 'Promo Jersey Futsal Malang! Hubungi WA 081234567890 sekarang.',
                            'filename' => 'Promo Jersey Futsal Malang 01!',
                        ]),
                    ],
                ]],
            ], 200),
            'https://custom.openai.test/v1/images/edits' => Http::response([
                'data' => [[
                    'b64_json' => $pngB64,
                ]],
            ], 200),
            'https://api.cloudflare.com/client/v4/accounts/cf-acc-123/ai/run/@cf/meta/*' => Http::response([
                'result' => [
                    'response' => json_encode([
                        'caption' => 'Caption Cloudflare Seragam Surabaya WA 081234567890',
                        'filename' => 'seragam-kantor-surabaya-02',
                    ]),
                ],
                'success' => true,
            ], 200),
            'https://api.cloudflare.com/client/v4/accounts/cf-acc-123/ai/run/@cf/runwayml/*' => Http::response($pngBytes, 200, [
                'Content-Type' => 'image/png',
            ]),
            'https://api.tebar.app/v1/media/upload*' => Http::response([
                'id' => 'media-bulk-1',
                'type' => 'image',
            ], 201),
            'https://api.tebar.app/v1/posts*' => Http::response([
                'id' => 'post-bulk-1',
            ], 201),
        ]);

        // 1. Upload 1 reference image
        $refFile = UploadedFile::fake()->image('ref.png', 120, 120);
        $assetRes = $this->postJson('/api/bulk-posts/upload-assets', [
            'reference_image' => $refFile,
        ])->assertOk()->assertJsonPath('ok', true);

        $assetId = $assetRes->json('asset_id');
        $refStored = $assetRes->json('reference_file');

        // 2. Test OpenAI Standard + Option A + Open Filename Prompt
        $genOpenAi = $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => $assetId,
            'reference_file' => $refStored,
            'index' => 1,
            'variables' => ['keyword' => 'Jersey Futsal', 'col_2' => 'Malang'],
            'caption_prompt' => 'Buat caption {keyword} {col_2}',
            'filename_prompt' => 'Slug huruf kecil pakai strip dari {keyword} {col_2}',
            'image_mode' => 'option_a',
            'use_ai_text' => true,
            'use_ai_image' => true,
            'fixed_rules' => 'WA 081234567890 tidak boleh berubah',
            'ai_override' => [
                'provider' => 'openai',
                'openai_base_url' => 'https://custom.openai.test/v1',
                'openai_api_key' => 'sk-test-123',
                'openai_text_model' => 'gpt-4o-mini',
                'openai_image_model' => 'gpt-image-1',
            ],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('filename', 'promo-jersey-futsal-malang-01.png')
            ->assertJsonPath('caption', 'Promo Jersey Futsal Malang! Hubungi WA 081234567890 sekarang.');

        // 3. Test Cloudflare Workers AI + Option B (GD Hybrid Banner Overlay)
        $genCf = $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => $assetId,
            'reference_file' => $refStored,
            'index' => 2,
            'variables' => ['keyword' => 'Seragam Kantor', 'col_2' => 'Surabaya'],
            'caption_prompt' => 'Buat caption {keyword}',
            'filename_prompt' => 'Slug SEO {keyword} {col_2}',
            'image_mode' => 'option_b',
            'use_ai_text' => true,
            'use_ai_image' => true,
            'banner_text' => 'WA: 081234567890',
            'banner_position' => 'bottom',
            'ai_override' => [
                'provider' => 'cloudflare',
                'cloudflare_account_id' => 'cf-acc-123',
                'cloudflare_api_token' => 'cf-tok-999',
                'cloudflare_text_model' => '@cf/meta/llama-3.3-70b-instruct-fp8-fast',
                'cloudflare_image_model' => '@cf/runwayml/stable-diffusion-v1-5-img2img',
            ],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('filename', 'seragam-kantor-surabaya-02.png')
            ->assertJsonPath('caption', 'Caption Cloudflare Seragam Surabaya WA 081234567890');

        $storedGenerated = $genCf->json('generated_file');

        // Verify preview endpoint serves valid PNG
        $this->get('/api/bulk-posts/preview/'.$assetId.'/'.$storedGenerated)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        // 4. Publish scheduled item with renamed filename -> Tebar media/upload & posts
        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => $storedGenerated,
            'filename' => $genOpenAi->json('filename'),
            'caption' => $genOpenAi->json('caption'),
            'account_id' => 'acc-ig-1',
            'platform' => 'instagram',
            'scheduled_at' => '2026-12-06T10:00',
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('uploaded_name', 'promo-jersey-futsal-malang-01.png');

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_contains($req->url(), '/v1/media/upload?name=promo-jersey-futsal-malang-01.png'));

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_ends_with($req->url(), '/v1/posts')
            && $req['media_ids'] === ['media-bulk-1']
            && $req['targets'][0]['account_id'] === 'acc-ig-1');
    }

    public function test_spintax_and_platform_aware_title_article_generation(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_bulk_key',
            'services.tebar.profile_id' => 'prof-1',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/media/upload*' => Http::response(['id' => 'media-yt-1'], 201),
            'https://api.tebar.app/v1/posts*' => Http::response(['id' => 'post-yt-1'], 201),
        ]);

        $refFile = UploadedFile::fake()->image('ref.png', 100, 100);
        $assetRes = $this->postJson('/api/bulk-posts/upload-assets', [
            'reference_image' => $refFile,
        ])->assertOk();

        $assetId = $assetRes->json('asset_id');
        $refStored = $assetRes->json('reference_file');

        // Test fast deterministic Spintax mode (use_ai_text: false, use_ai_image: false) on YouTube
        $spinRes = $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => $assetId,
            'reference_file' => $refStored,
            'index' => 1,
            'platform' => 'youtube',
            'variables' => ['kata_kunci' => 'Jersey Custom', 'kota' => 'Malang'],
            'title_template' => '{Promo|Diskon} {kata_kunci} {kota}',
            'caption_prompt' => '{Halo {Kak|Bro}|Hai}! Info {kata_kunci} di {kota} WA 081234567890.',
            'hashtag_template' => '#{kata_kunci} #{promo|diskon}',
            'filename_prompt' => 'promo-{kata_kunci}-{kota}-{index}',
            'image_mode' => 'option_b',
            'banner_text' => 'WA 081234567890',
            'use_ai_text' => false,
            'use_ai_image' => false,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('filename', 'promo-jersey-custom-malang-01.png');

        $title = (string) $spinRes->json('title');
        $caption = (string) $spinRes->json('caption');
        $this->assertMatchesRegularExpression('/^(Promo|Diskon) Jersey Custom Malang$/', $title);
        $this->assertStringContainsString('WA 081234567890', $caption);
        $this->assertStringNotContainsString('{', $caption);
        $this->assertStringNotContainsString('|', $caption);

        // Publish to YouTube -> must map title into targets[0].options.title
        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => $spinRes->json('generated_file'),
            'filename' => $spinRes->json('filename'),
            'title' => $title,
            'caption' => $caption,
            'account_id' => 'acc-yt-1',
            'platform' => 'youtube',
            'scheduled_at' => '2026-12-06T12:00',
        ])->assertCreated()->assertJsonPath('ok', true);

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_ends_with($req->url(), '/v1/posts')
            && $req['targets'][0]['account_id'] === 'acc-yt-1'
            && $req['targets'][0]['options']['title'] === $title
            && $req['targets'][0]['options']['made_for_kids'] === false);

        // Verify X platform strictly enforces max 280 chars & max 3 hashtags + normalizes multi-word hashtag
        $xRes = $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => $assetId,
            'reference_file' => $refStored,
            'index' => 2,
            'platform' => 'x',
            'variables' => ['kata_kunci' => 'Jersey Custom', 'kota' => 'Malang'],
            'title_template' => 'Promo {kata_kunci}',
            'caption_prompt' => str_repeat('Kata promosi sangat menarik untuk produk ini. ', 8),
            'hashtag_template' => '#{kata_kunci} #{kota} #promo #diskon #terbaru #murah',
            'filename_prompt' => 'x-post-{index}',
            'image_mode' => 'option_a',
            'use_ai_text' => false,
            'use_ai_image' => false,
        ])->assertOk();

        $this->assertLessThanOrEqual(280, mb_strlen((string) $xRes->json('caption')));
        $this->assertSame('#JerseyCustom #Malang #promo', $xRes->json('hashtags'));

        // Verify 1 generated image + 1 long caption can publish simultaneously to multiple platform targets
        $longCaption = str_repeat('Promo Jersey Custom berkualitas tinggi siap kirim seluruh Indonesia. ', 6);
        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => $spinRes->json('generated_file'),
            'filename' => 'multi-platform-promo.png',
            'title' => $title,
            'caption' => $longCaption,
            'targets' => [
                ['account_id' => 'acc-ig-1', 'platform' => 'instagram'],
                ['account_id' => 'acc-th-1', 'platform' => 'threads'],
                ['account_id' => 'acc-x-1', 'platform' => 'x'],
            ],
            'scheduled_at' => '2026-12-06T14:00',
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('targets_count', 3);

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_ends_with($req->url(), '/v1/posts')
            && count($req['targets']) === 3
            && $req['targets'][0]['account_id'] === 'acc-ig-1'
            && $req['targets'][1]['account_id'] === 'acc-th-1'
            && $req['targets'][2]['account_id'] === 'acc-x-1'
            && mb_strlen((string) ($req['targets'][2]['content'] ?? '')) <= 280);
    }

    public function test_upload_assets_succeeds_even_when_get_real_path_returns_false(): void
    {
        $tmpPng = tempnam(sys_get_temp_dir(), 'tb_png_');
        $img = imagecreatetruecolor(20, 20);
        imagepng($img, $tmpPng);
        imagedestroy($img);

        $uploaded = new class($tmpPng, 'sample.png', 'image/png', \UPLOAD_ERR_OK, true) extends UploadedFile
        {
            public function getRealPath(): string|false
            {
                return false;
            }
        };

        $request = \Illuminate\Http\Request::create('/api/bulk-posts/upload-assets', 'POST', [], [], [
            'reference_image' => $uploaded,
        ]);

        $response = app(\App\Http\Controllers\BulkPostController::class)->uploadAssets($request);
        @unlink($tmpPng);

        $data = $response->getData(true);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($data['ok']);
        Storage::disk('local')->assertExists('bulk_assets/'.$data['asset_id'].'/'.$data['reference_file']);
    }

    public function test_ai_text_generation_handles_array_fields_from_cloudflare_or_openai(): void
    {
        $fakePng = UploadedFile::fake()->image('ref-cf.png', 100, 100);
        $cfRawBytes = (string) file_get_contents($fakePng->getPathname());

        Http::fake([
            'https://api.cloudflare.com/client/v4/accounts/*/ai/run/@cf/meta/*' => Http::response([
                'result' => [
                    'response' => [
                        'title' => 'Promo Jersey Futsal Malang',
                        'caption' => ['Paragraf pembuka Jersey Custom Malang.', 'Hubungi WA 0812-3456-7890 sekarang!'],
                        'hashtags' => ['#JerseyFutsal', '#Malang', '#promo'],
                        'filename' => 'promo-jersey-futsal-malang-01',
                    ],
                ],
            ], 200),
            'https://api.cloudflare.com/client/v4/accounts/*/ai/run/@cf/runwayml/*' => Http::response(
                $cfRawBytes,
                200,
                ['Content-Type' => 'image/png']
            ),
        ]);

        $assetRes = $this->postJson('/api/bulk-posts/upload-assets', [
            'reference_image' => $fakePng,
        ])->assertOk();

        $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => $assetRes->json('asset_id'),
            'reference_file' => $assetRes->json('reference_file'),
            'index' => 1,
            'platform' => 'default',
            'variables' => ['kata_kunci' => 'Jersey Futsal', 'kota' => 'Malang'],
            'caption_prompt' => 'Buat caption {kata_kunci} di {kota}',
            'filename_prompt' => 'promo-{kata_kunci}-{kota}-{index}',
            'image_mode' => 'option_a',
            'use_ai_text' => true,
            'use_ai_image' => true,
            'ai_override' => [
                'provider' => 'cloudflare',
                'cloudflare_account_id' => 'cf-acc-123',
                'cloudflare_api_token' => 'cf-tok-999',
            ],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('filename', 'promo-jersey-futsal-malang-01.png')
            ->assertJsonPath('hashtags', '#JerseyFutsal #Malang #promo');
    }

    public function test_flux2_sends_reference_image_and_flux1_schnell_warns_text_only(): void
    {
        $fakePng = UploadedFile::fake()->image('poster.png', 120, 120);
        $rawPng = (string) file_get_contents($fakePng->getPathname());

        Http::fake([
            'https://api.cloudflare.com/client/v4/accounts/*/ai/run/@cf/meta/*' => Http::response([
                'result' => [
                    'response' => json_encode([
                        'title' => 'Seragam Malang',
                        'caption' => 'Konveksi terpercaya WA 0341-361789',
                        'hashtags' => '#seragam #malang',
                        'filename' => 'nama-acak-yang-harus-diabaikan',
                    ]),
                ],
            ], 200),
            'https://api.cloudflare.com/client/v4/accounts/*/ai/run/@cf/black-forest-labs/flux-2-klein-9b' => Http::response(
                $rawPng,
                200,
                ['Content-Type' => 'image/png']
            ),
        ]);

        $assetRes = $this->postJson('/api/bulk-posts/upload-assets', [
            'reference_image' => $fakePng,
        ])->assertOk();

        // 1. Direct slug pattern ignores hallucinated LLM filename & FLUX.2 receives multipart input_image_0
        $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => $assetRes->json('asset_id'),
            'reference_file' => $assetRes->json('reference_file'),
            'index' => 3,
            'platform' => 'instagram',
            'variables' => ['kata_kunci' => 'Seragam Kerja', 'kota' => 'Malang'],
            'caption_prompt' => 'Konveksi {kata_kunci} di {kota}',
            'filename_prompt' => 'promo-{kata_kunci}-{kota}-{index}',
            'image_mode' => 'option_a',
            'use_ai_text' => true,
            'use_ai_image' => true,
            'ai_override' => [
                'provider' => 'cloudflare',
                'cloudflare_account_id' => 'cf-acc-123',
                'cloudflare_api_token' => 'cf-tok-999',
                'cloudflare_image_model' => '@cf/black-forest-labs/flux-2-klein-9b',
            ],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('filename', 'promo-seragam-kerja-malang-03.png');

        Http::assertSent(fn ($req) => str_contains($req->url(), 'flux-2-klein-9b')
            && $req->isMultipart()
            && str_contains($req->body(), 'input_image_0'));

        // 2. flux-1-schnell in Option A returns clear 422 guidance instead of silently ignoring reference image
        $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => $assetRes->json('asset_id'),
            'reference_file' => $assetRes->json('reference_file'),
            'index' => 4,
            'platform' => 'instagram',
            'variables' => ['kata_kunci' => 'Seragam Kerja', 'kota' => 'Malang'],
            'caption_prompt' => 'Konveksi {kata_kunci}',
            'filename_prompt' => 'promo-{kata_kunci}-{index}',
            'image_mode' => 'option_a',
            'use_ai_text' => true,
            'use_ai_image' => true,
            'ai_override' => [
                'provider' => 'cloudflare',
                'cloudflare_account_id' => 'cf-acc-123',
                'cloudflare_api_token' => 'cf-tok-999',
                'cloudflare_image_model' => '@cf/black-forest-labs/flux-1-schnell',
            ],
        ])->assertStatus(422)
            ->assertJsonPath('ok', false);
    }

    public function test_upload_manual_images_extracts_valid_images_from_zip_and_rejects_empty_zip(): void
    {
        $im = imagecreatetruecolor(40, 40);
        ob_start();
        imagepng($im);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($im);

        $zipPath = tempnam(sys_get_temp_dir(), 'gemini_zip_').'.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('__MACOSX/._variasi-1.png', 'junk');
        $zip->addFromString('variasi/variasi-10.png', $pngBytes);
        $zip->addFromString('variasi/variasi-2.png', $pngBytes);
        $zip->addFromString('notes.txt', 'not an image');
        $zip->close();

        $zipUpload = new UploadedFile($zipPath, 'gemini-canvas.zip', 'application/zip', null, true);

        $res = $this->postJson('/api/bulk-posts/upload-manual-images', [
            'images' => [$zipUpload],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('from_zip', true)
            ->assertJsonPath('count', 2)
            ->assertJsonPath('items.0.original_name', 'variasi-2.png')
            ->assertJsonPath('items.1.original_name', 'variasi-10.png');

        @unlink($zipPath);

        $assetId = (string) $res->json('asset_id');
        $firstStored = (string) $res->json('items.0.stored_file');
        Storage::disk('local')->assertExists('bulk_assets/'.$assetId.'/'.$firstStored);
        $this->get('/api/bulk-posts/preview/'.$assetId.'/'.$firstStored)->assertOk();

        // Empty / non-image ZIP must return 422
        $badZipPath = tempnam(sys_get_temp_dir(), 'bad_zip_').'.zip';
        $badZip = new ZipArchive();
        $badZip->open($badZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $badZip->addFromString('readme.txt', 'no images here');
        $badZip->close();

        $badZipUpload = new UploadedFile($badZipPath, 'empty.zip', 'application/zip', null, true);
        $this->postJson('/api/bulk-posts/upload-manual-images', [
            'images' => [$badZipUpload],
        ])->assertStatus(422)
            ->assertJsonPath('ok', false);

        @unlink($badZipPath);
    }

    public function test_multi_zip_upload_saves_all_to_gallery_and_use_gallery_images_endpoint_works(): void
    {
        $im = imagecreatetruecolor(30, 30);
        ob_start();
        imagepng($im);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($im);

        $makeZip = function (array $names) use ($pngBytes): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'multi_zip_').'.zip';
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

        $this->postJson('/api/bulk-posts/upload-manual-images', [
            'images' => [$zip1, $zip2],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('from_zip', true)
            ->assertJsonPath('count', 5)
            ->assertJsonCount(5, 'items');

        @unlink($zip1->getPathname());
        @unlink($zip2->getPathname());
    }

    public function test_bulk_publish_item_routes_across_tebar_aiograpi_and_gowa_connections(): void
    {
        $user = User::factory()->admin()->create();
        $ws = Workspace::query()->create(['id' => 'ws-bulk-route', 'name' => 'Bulk WS', 'owner_id' => $user->id]);

        Setting::setMany([
            'whatsapp.gowa.base_url' => 'https://gowa.test',
            'instagram.aiograpi.base_url' => 'https://aiograpi.test',
            'instagram.aiograpi.api_key' => 'aio-bulk-key',
        ], 0);

        $igConn = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_bulk_direct',
            'username' => 'toko_ig_direct',
            'status' => 'active',
        ]);

        $waConn = WhatsappConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'device_id' => 'dev-bulk-wa',
            'display_name' => 'WA Promo Bulk',
            'phone' => '6281234567890',
            'status' => 'active',
        ]);

        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_bulk_route',
            'services.tebar.profile_id' => $ws->id,
        ]);

        Http::fake([
            'https://api.tebar.app/v1/accounts' => Http::response([
                'data' => [
                    [
                        'id' => 'acc-fb-bulk',
                        'profile_id' => $ws->id,
                        'platform' => 'facebook',
                        'username' => 'toko.fb',
                        'display_name' => 'Toko FB',
                        'status' => 'active',
                        'connected_at' => '2026-10-01T00:00:00Z',
                    ],
                ],
            ], 200),
            'https://api.tebar.app/v1/media/upload*' => Http::response(['id' => 'media-tebar-99'], 201),
            'https://api.tebar.app/v1/posts*' => Http::response(['id' => 'post-tebar-99'], 201),
            'https://aiograpi.test/api/upload/*' => Http::response([
                'ok' => true,
                'result' => [
                    'id' => 'pk-aio-888',
                    'code' => 'Cxyz888',
                ],
            ], 200),
            'https://gowa.test/send/image' => Http::response([
                'results' => ['message_id' => 'gowa-msg-777'],
            ], 200),
        ]);

        $this->actingAs($user);
        $this->session(['tebar_profile_id' => $ws->id]);

        $refFile = UploadedFile::fake()->image('bulk-multi.png', 100, 100);
        $assetRes = $this->postJson('/api/bulk-posts/upload-assets', [
            'reference_image' => $refFile,
        ])->assertOk();

        $assetId = (string) $assetRes->json('asset_id');
        $refStored = (string) $assetRes->json('reference_file');

        $genRes = $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => $assetId,
            'reference_file' => $refStored,
            'index' => 1,
            'platform' => 'default',
            'variables' => ['kata_kunci' => 'Seragam', 'kota' => 'Malang'],
            'caption_prompt' => 'Promo {kata_kunci} di {kota}',
            'filename_prompt' => 'promo-{kata_kunci}-{kota}-{index}',
            'image_mode' => 'option_a',
            'use_ai_text' => false,
            'use_ai_image' => false,
        ])->assertOk();

        $generatedFile = (string) $genRes->json('generated_file');

        // 1. Future schedule with MIXED targets: Tebar (FB) + Aiograpi (IG) + GOWA (WA)
        $futureWib = now()->setTimezone('Asia/Jakarta')->addHours(2)->format('Y-m-d\TH:i');
        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => $generatedFile,
            'filename' => 'promo-seragam-malang-01.png',
            'caption' => 'Promo Seragam Malang Multi Koneksi!',
            'targets' => [
                ['account_id' => 'acc-fb-bulk', 'platform' => 'facebook', 'publish_via' => 'tebar'],
                ['account_id' => 'ig_priv:'.$igConn->id, 'platform' => 'instagram', 'publish_via' => 'aiograpi'],
                ['account_id' => 'wa:'.$waConn->id, 'platform' => 'whatsapp', 'publish_via' => 'gowa'],
            ],
            'scheduled_at' => $futureWib,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tebar_dispatched', true)
            ->assertJsonPath('direct_dispatched', true)
            ->assertJsonPath('targets_count', 3);

        // Tebar REST API receives ONLY Facebook target (never ig_priv: or wa:)
        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_ends_with($req->url(), '/v1/posts')
            && count($req['targets']) === 1
            && $req['targets'][0]['account_id'] === 'acc-fb-bulk');

        // One-time schedule created for Aiograpi IG + GOWA WA
        $sched = RecurringPostSchedule::query()->latest('id')->first();
        $this->assertNotNull($sched);
        $this->assertSame(1, $sched->max_runs);
        $this->assertSame(0, $sched->runs_count);
        $this->assertCount(2, $sched->targets);

        // 2. Aiograpi-only target WITHOUT any Tebar API key (must succeed without touching api.tebar.app)
        config(['services.tebar.api_key' => null]);

        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => $generatedFile,
            'filename' => 'promo-ig-aiograpi-only.png',
            'caption' => 'Post langsung ke Aiograpi tanpa Tebar API Key!',
            'targets' => [
                ['account_id' => 'ig_priv:'.$igConn->id, 'platform' => 'instagram', 'publish_via' => 'aiograpi'],
            ],
            'scheduled_at' => null,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tebar_dispatched', false)
            ->assertJsonPath('direct_dispatched', true)
            ->assertJsonPath('aiograpi_results.0.ok', true);

        Http::assertSent(fn ($req) => str_starts_with($req->url(), 'https://aiograpi.test/api/upload/'));

        // 3. Dual-connection Instagram (has tebar_account_id) with publish_via='aiograpi' + GOWA immediate dispatch
        $dualIg = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'tebar_account_id' => 'acc-ig-dual-1',
            'session_name' => 'ig_dual_bulk',
            'username' => 'toko_dual_ig',
            'status' => 'active',
        ]);

        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => $generatedFile,
            'filename' => 'promo-dual-gowa.png',
            'caption' => 'Kirim serentak via Aiograpi & GOWA WA Status!',
            'targets' => [
                ['account_id' => 'acc-ig-dual-1', 'platform' => 'instagram', 'publish_via' => 'aiograpi'],
                ['account_id' => 'wa:'.$waConn->id, 'platform' => 'whatsapp', 'publish_via' => 'gowa'],
            ],
            'scheduled_at' => null,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tebar_dispatched', false)
            ->assertJsonPath('direct_dispatched', true)
            ->assertJsonPath('aiograpi_results.0.ok', true)
            ->assertJsonPath('gowa_results.0.ok', true);

        Http::assertSent(fn ($req) => $req->url() === 'https://gowa.test/send/image');
    }

    public function test_bulk_publish_item_reports_succeeded_and_failed_account_ids_on_partial_failure(): void
    {
        $user = User::query()->first();
        $ws = Workspace::query()->create([
            'id' => 'ws-partial-bulk',
            'name' => 'Partial Bulk Workspace',
            'owner_user_id' => $user->id,
        ]);
        session(['tebar_profile_id' => $ws->id]);

        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_partial',
            'services.tebar.profile_id' => $ws->id,
            'services.aiograpi.base_url' => 'https://aiograpi.test',
        ]);

        $igConn = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_partial_fail',
            'username' => 'akun_gagal',
            'status' => 'active',
        ]);

        $assetId = (string) \Illuminate\Support\Str::uuid();
        $generatedFile = 'gen_partial.png';
        Storage::disk('local')->put('bulk_assets/'.$assetId.'/'.$generatedFile, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        ));

        Http::fake([
            'https://api.tebar.app/v1/accounts' => Http::response([
                'data' => [
                    [
                        'id' => 'acc-tebar-ok',
                        'profile_id' => $ws->id,
                        'platform' => 'threads',
                        'username' => 'toko_threads',
                        'display_name' => 'Toko Threads',
                        'status' => 'active',
                    ],
                ],
            ], 200),
            'https://api.tebar.app/v1/media/upload*' => Http::response(['data' => ['id' => 'med-99']], 201),
            'https://api.tebar.app/v1/posts*' => Http::response(['data' => ['id' => 'post-99']], 201),
            'https://aiograpi.test/*' => Http::response(['ok' => false, 'detail' => 'ChallengeRequired'], 401),
        ]);

        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => $generatedFile,
            'filename' => 'promo-partial.png',
            'caption' => 'Tes partial target bulk.',
            'targets' => [
                ['account_id' => 'acc-tebar-ok', 'platform' => 'threads', 'publish_via' => 'tebar'],
                ['account_id' => 'ig_priv:'.$igConn->id, 'platform' => 'instagram', 'publish_via' => 'aiograpi'],
            ],
            'scheduled_at' => null,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tebar_dispatched', true)
            ->assertJsonPath('direct_dispatched', false)
            ->assertJsonPath('tebar_post_id', 'post-99')
            ->assertJsonPath('succeeded_account_ids', ['acc-tebar-ok'])
            ->assertJsonPath('failed_account_ids', ['ig_priv:'.$igConn->id]);
    }

    public function test_local_drafts_api_includes_bulk_batch_summary_counts(): void
    {
        $draftRes = $this->postJson('/api/drafts', [
            'kind' => 'bulk',
            'items_count' => 3,
            'payload' => [
                'batch_items' => [
                    ['uid' => 'i1', 'status' => 'published'],
                    ['uid' => 'i2', 'status' => 'published'],
                    ['uid' => 'i3', 'status' => 'published'],
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('draft.batch_summary.total', 3)
            ->assertJsonPath('draft.batch_summary.published', 3)
            ->assertJsonPath('draft.batch_summary.is_completed', true);

        $this->getJson('/api/drafts?kind=bulk')
            ->assertOk()
            ->assertJsonPath('drafts.0.batch_summary.total', 3)
            ->assertJsonPath('drafts.0.batch_summary.is_completed', true);

        $draftId = $draftRes->json('draft.id');
        $this->deleteJson('/api/drafts/'.$draftId)->assertOk();
    }

    public function test_bulk_google_canvas_link_lists_missing_images_and_auto_saves_to_gallery_and_draft(): void
    {
        $im = imagecreatetruecolor(60, 60);
        ob_start();
        imagepng($im);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($im);
        $pngDataUri = 'data:image/png;base64,'.base64_encode($pngBytes);

        // Upload a reference image for the bulk batch
        $refFile = UploadedFile::fake()->image('acuan.png', 60, 60);
        $assetRes = $this->postJson('/api/bulk-posts/upload-assets', [
            'reference_image' => $refFile,
        ])->assertOk();

        // Save bulk draft with 3 items: #1 already has image, #2 & #3 do not have images yet
        // #3 intentionally omits precomputed filename to verify Tab 2 filename_prompt fallback resolution
        $draftRes = $this->postJson('/api/drafts', [
            'kind' => 'bulk',
            'items_count' => 3,
            'payload' => [
                'image_prompt' => 'Buat poster cerah untuk {kata_kunci}',
                'fixed_rules' => 'Pertahankan WA 081234567890',
                'filename_prompt' => 'promo-{kata_kunci}-{index}',
                'default_template' => ['filename' => 'promo-{kata_kunci}-{index}'],
                'uploaded_asset_info' => [
                    'asset_id' => $assetRes->json('asset_id'),
                    'reference_file' => $assetRes->json('reference_file'),
                    'reference_url' => $assetRes->json('reference_url'),
                ],
                'batch_items' => [
                    [
                        'uid' => 'item-1',
                        'index' => 1,
                        'variables' => ['kata_kunci' => 'Jersey Futsal'],
                        'account' => ['id' => 'acc-1', 'platform' => 'instagram', 'platform_label' => 'Instagram', 'display_name' => 'Akun A'],
                        'title' => 'Jersey Futsal',
                        'caption' => 'Promo Jersey Futsal',
                        'filename' => 'jersey-futsal-01.png',
                        'manual_file' => 'existing-1.png',
                        'generated_file' => 'existing-1.png',
                        'status' => 'ready',
                    ],
                    [
                        'uid' => 'item-2',
                        'index' => 2,
                        'variables' => ['kata_kunci' => 'Seragam Kantor'],
                        'account' => ['id' => 'acc-1', 'platform' => 'instagram', 'platform_label' => 'Instagram', 'display_name' => 'Akun A'],
                        'title' => 'Seragam Kantor',
                        'caption' => 'Promo Seragam Kantor',
                        'filename' => 'seragam-kantor-02.png',
                        'manual_file' => '',
                        'generated_file' => '',
                        'status' => 'pending',
                    ],
                    [
                        'uid' => 'item-3',
                        'index' => 3,
                        'variables' => ['kata_kunci' => 'Kaos Polo'],
                        'account' => ['id' => 'acc-2', 'platform' => 'threads', 'platform_label' => 'Threads', 'display_name' => 'Akun B'],
                        'title' => 'Kaos Polo',
                        'caption' => 'Promo Kaos Polo',
                        'filename' => '',
                        'manual_file' => '',
                        'generated_file' => '',
                        'status' => 'pending',
                    ],
                ],
            ],
        ])->assertCreated();

        $draftId = (int) $draftRes->json('draft.id');

        // 1. Authenticated user requests share link for this draft
        $linkRes = $this->postJson('/api/bulk-posts/canvas-link', ['draft_id' => $draftId])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('draft_id', $draftId)
            ->assertJsonPath('total_items', 3)
            ->assertJsonPath('missing_count', 2)
            ->assertJsonPath('ready_count', 1);

        $token = (string) $linkRes->json('token');
        $canvasUrl = (string) $linkRes->json('canvas_url');
        $this->assertStringStartsWith('cbd_'.$draftId.'_', $token);
        $this->assertStringContainsString('/api/ext/bulk-canvas/'.$draftId.'?token='.urlencode($token), $canvasUrl);

        // 2. Simulate external Google Canvas app (logged out + CORS) fetching items lacking images via draft link WITH token
        auth()->logout();
        $this->get('/api/ext/bulk-canvas/'.$draftId)
            ->assertStatus(401)
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $this->options('/api/ext/bulk-canvas/'.$draftId)
            ->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $this->get('/api/ext/bulk-canvas/'.$draftId.'?token='.urlencode($token))
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('ok', true)
            ->assertJsonPath('token', $token)
            ->assertJsonPath('missing_count', 2)
            ->assertJsonPath('ready_count', 1)
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.uid', 'item-2')
            ->assertJsonPath('items.0.token', $token)
            ->assertJsonPath('items.0.filename', 'seragam-kantor-02.png')
            ->assertJsonPath('items.1.uid', 'item-3')
            ->assertJsonPath('items.1.token', $token)
            ->assertJsonPath('items.1.filename', 'promo-kaos-polo-03.png');

        $this->get('/api/ext/bulk-canvas/'.$draftId.'/reference?token='.urlencode($token))
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*');

        // 3. Google Canvas uploads per-post using the SAME token:
        //    - item-2 via per-post upload_url (`/posts/item-2` + Bearer token), forcing Tab 2 Format Nama File
        //    - item-3 via token-only endpoint (`/upload` + JSON token) with multipart image
        $up1 = $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/api/ext/bulk-canvas/'.$draftId.'/posts/item-2', [
                'filename' => 'gemini-random-name.png',
                'image_base64' => $pngDataUri,
            ])->assertCreated()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('ok', true)
            ->assertJsonPath('item.item_uid', 'item-2')
            ->assertJsonPath('item.filename', 'seragam-kantor-02.png')
            ->assertJsonPath('missing_count', 1)
            ->assertJsonPath('ready_count', 2);

        $asset2Id = (int) $up1->json('media_asset_id');
        $this->assertDatabaseHas('media_assets', [
            'id' => $asset2Id,
            'source_type' => 'gemini_canvas',
            'renamed_name' => 'seragam-kantor-02.png',
        ]);

        $this->flushHeaders();

        $file3 = UploadedFile::fake()->image('kaos-canvas.png', 60, 60);
        $up2 = $this->post('/api/ext/bulk-canvas/upload', [
            'token' => $token,
            'index' => 3,
            'image' => $file3,
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('ok', true)
            ->assertJsonPath('item.index', 3)
            ->assertJsonPath('item.filename', 'promo-kaos-polo-03.png')
            ->assertJsonPath('missing_count', 0)
            ->assertJsonPath('ready_count', 3);

        // External GET now reports 0 missing items
        $this->get('/api/ext/bulk-canvas/'.$token)
            ->assertOk()
            ->assertJsonPath('missing_count', 0)
            ->assertJsonCount(0, 'items');

        // Re-authenticate to verify Gallery, Draft sync, recent upload log, and UI progress containers
        $this->actingAs(User::query()->first());
        $this->get('/posts/bulk')
            ->assertOk()
            ->assertSee('id="bulk-canvas-token-input"', false)
            ->assertSee('id="bulk-canvas-live-strip"', false)
            ->assertSee('id="bulk-canvas-progress-fill"', false)
            ->assertSee('id="bulk-canvas-feed-list"', false);

        $this->getJson('/api/gallery?source=gemini_canvas')
            ->assertOk()
            ->assertJsonPath('stats.total', 3)
            ->assertJsonPath('items.0.source_label', 'Gemini Canvas');

        $this->getJson('/api/drafts/'.$draftId)
            ->assertOk()
            ->assertJsonPath('draft.payload.batch_items.1.status', 'ready')
            ->assertJsonPath('draft.payload.batch_items.2.status', 'ready')
            ->assertJsonPath('draft.payload.batch_items.2.filename', 'promo-kaos-polo-03.png')
            ->assertJsonPath('draft.payload.canvas_recent_uploads.0.filename', 'promo-kaos-polo-03.png');

        // Regenerating link invalidates previous token cleanly
        $regen = $this->postJson('/api/bulk-posts/canvas-link', [
            'draft_id' => $draftId,
            'regenerate' => true,
        ])->assertOk();
        $newToken = (string) $regen->json('token');
        $this->assertNotSame($token, $newToken);
        $this->get('/api/ext/bulk-canvas/'.$token)->assertStatus(404);
        $this->get('/api/ext/bulk-canvas/'.$newToken)->assertOk();
    }

    public function test_bulk_draft_detects_gallery_deleted_images_on_load_verify_and_gallery_destroy(): void
    {
        $fileA = UploadedFile::fake()->image('galeri-a.png', 100, 100);
        $fileB = UploadedFile::fake()->image('galeri-b.png', 100, 100);
        $upRes = $this->post('/api/bulk-posts/upload-manual-images', [
            'source_type' => 'manual_bulk',
            'images' => [$fileA, $fileB],
        ], ['Accept' => 'application/json'])->assertOk();

        $assetUuid = (string) $upRes->json('asset_id');
        $itemA = $upRes->json('items.0');
        $itemB = $upRes->json('items.1');

        $draftRes = $this->postJson('/api/drafts', [
            'kind' => 'bulk',
            'items_count' => 3,
            'payload' => [
                'current_step' => 4,
                'batch_items' => [
                    [
                        'uid' => 'uid-del-1',
                        'index' => 1,
                        'asset_id' => $assetUuid,
                        'manual_file' => $itemA['stored_file'],
                        'generated_file' => $itemA['stored_file'],
                        'media_asset_id' => $itemA['media_asset_id'],
                        'preview_url' => $itemA['preview_url'],
                        'filename' => 'konten-1.png',
                        'caption' => 'Caption 1',
                        'status' => 'ready',
                    ],
                    [
                        'uid' => 'uid-keep-2',
                        'index' => 2,
                        'asset_id' => $assetUuid,
                        'manual_file' => $itemB['stored_file'],
                        'generated_file' => $itemB['stored_file'],
                        'media_asset_id' => $itemB['media_asset_id'],
                        'preview_url' => $itemB['preview_url'],
                        'filename' => 'konten-2.png',
                        'caption' => 'Caption 2',
                        'status' => 'ready',
                    ],
                    [
                        'uid' => 'uid-pub-3',
                        'index' => 3,
                        'asset_id' => $assetUuid,
                        'manual_file' => $itemA['stored_file'],
                        'generated_file' => $itemA['stored_file'],
                        'media_asset_id' => $itemA['media_asset_id'],
                        'preview_url' => $itemA['preview_url'],
                        'filename' => 'konten-3.png',
                        'caption' => 'Caption 3',
                        'status' => 'published',
                    ],
                ],
            ],
        ])->assertCreated();

        $draftId = (int) $draftRes->json('draft.id');

        // 1. Both ready items currently pass /api/bulk-posts/verify-media
        $this->postJson('/api/bulk-posts/verify-media', [
            'draft_id' => $draftId,
            'items' => [
                ['uid' => 'uid-del-1', 'media_asset_id' => $itemA['media_asset_id'], 'asset_id' => $assetUuid, 'file' => $itemA['stored_file']],
                ['uid' => 'uid-keep-2', 'media_asset_id' => $itemB['media_asset_id'], 'asset_id' => $assetUuid, 'file' => $itemB['stored_file']],
            ],
        ])->assertOk()
            ->assertJsonPath('missing_count', 0)
            ->assertJsonPath('missing_uids', []);

        // 2. Delete asset A from Galeri -> immediately reconciles draft & detects deletion on /posts/bulk?draft={id} and verify-media
        $this->deleteJson('/gallery/'.$itemA['media_asset_id'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->postJson('/api/bulk-posts/verify-media', [
            'draft_id' => $draftId,
            'items' => [
                ['uid' => 'uid-del-1', 'media_asset_id' => $itemA['media_asset_id'], 'asset_id' => $assetUuid, 'file' => $itemA['stored_file']],
                ['uid' => 'uid-keep-2', 'media_asset_id' => $itemB['media_asset_id'], 'asset_id' => $assetUuid, 'file' => $itemB['stored_file']],
            ],
        ])->assertOk()
            ->assertJsonPath('missing_count', 1)
            ->assertJsonPath('missing_uids', ['uid-del-1']);

        // Reloading /api/drafts/{id} & /posts/bulk?draft={id} reflects uid-del-1 reverted to pending (media_deleted=true) while uid-keep-2 & published uid-pub-3 stay intact
        $this->getJson('/api/drafts/'.$draftId)
            ->assertOk()
            ->assertJsonPath('draft.payload.batch_items.0.status', 'pending')
            ->assertJsonPath('draft.payload.batch_items.0.media_deleted', true)
            ->assertJsonPath('draft.payload.batch_items.0.preview_url', '')
            ->assertJsonPath('draft.payload.batch_items.1.status', 'ready')
            ->assertJsonPath('draft.payload.batch_items.2.status', 'published');

        $this->get('/posts/bulk?draft='.$draftId)
            ->assertOk()
            ->assertSee('id="bulk-deleted-media-banner"', false)
            ->assertSee('verify-media', false);
    }
}
