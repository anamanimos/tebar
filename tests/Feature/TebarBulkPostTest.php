<?php

namespace Tests\Feature;

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Models\User;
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
            ->assertSee('data-bulk-step-panel="1"', false)
            ->assertSee('id="bulk-wizard-footer"', false)
            ->assertSee('Generator Caption, Judul + Artikel')
            ->assertSee('Estimasi Total Konten Terjadwal')
            ->assertSee('Opsi A')
            ->assertSee('Opsi B')
            ->assertSee('Format Nama File')
            ->assertSee('Gambar akan digenerate')
            ->assertSee('4. Penjadwalan Bertahap')
            ->assertSee('https://share.gemini.google/tRpSL2MK0UQl', false)
            ->assertSee('id="btn-bulk-gemini-step3"', false)
            ->assertSee('id="btn-bulk-gemini-canvas"', false)
            ->assertSee('id="bulk-interval-max"', false)
            ->assertSee('id="bulk-interval-random"', false)
            ->assertSee('Pengaturan API &amp; AI', false)
            ->assertSee('id="btn-bulk-prepare"', false)
            ->assertSee('id="btn-bulk-upload-images"', false)
            ->assertSee('Upload Gambar Bulk')
            ->assertSee('id="bulk-platform-image-mode"', false)
            ->assertSee('Beda platform gambar sama')
            ->assertSee('Beda platform beda gambar')
            ->assertSee('id="btn-bulk-generate"', false)
            ->assertSee('Generate Semua')
            ->assertSee('id="bulk-use-ai-text"', false)
            ->assertDontSee('id="bulk-use-ai-text" checked', false);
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

    public function test_bulk_manual_upload_supports_zip_archive_and_skips_non_images(): void
    {
        $this->get('/posts/bulk')
            ->assertOk()
            ->assertSee('id="bulk-manual-bulk-input" accept="image/*,.zip,application/zip"', false);

        $pngBytes = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        $zipPath = tempnam(sys_get_temp_dir(), 'tebar_bulk_').'.zip';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('folder/10-gambar.png', $pngBytes);
        $zip->addFromString('folder/2-gambar.jpg', $pngBytes);
        $zip->addFromString('__MACOSX/._2-gambar.jpg', $pngBytes);
        $zip->addFromString('notes.txt', 'ignore me');
        $zip->close();

        $zipFile = new UploadedFile($zipPath, 'katalog.zip', 'application/zip', null, true);

        $res = $this->postJson('/api/bulk-posts/upload-manual-images', [
            'images' => [$zipFile],
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.original_name', '2-gambar.jpg')
            ->assertJsonPath('items.1.original_name', '10-gambar.png');

        @unlink($zipPath);

        $this->assertDatabaseHas('media_assets', [
            'asset_id' => $res->json('asset_id'),
            'original_name' => '2-gambar.jpg',
            'source_type' => 'manual_bulk',
        ]);
        $this->assertDatabaseHas('media_assets', [
            'asset_id' => $res->json('asset_id'),
            'original_name' => '10-gambar.png',
            'source_type' => 'manual_bulk',
        ]);

        // Empty zip returns clear 422 error
        $emptyZipPath = tempnam(sys_get_temp_dir(), 'tebar_empty_').'.zip';
        $zip2 = new ZipArchive;
        $zip2->open($emptyZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip2->addFromString('readme.txt', 'no images here');
        $zip2->close();
        $emptyZipFile = new UploadedFile($emptyZipPath, 'kosong.zip', 'application/zip', null, true);

        $this->postJson('/api/bulk-posts/upload-manual-images', [
            'images' => [$emptyZipFile],
        ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        @unlink($emptyZipPath);
    }

    public function test_step_5_can_list_and_select_gallery_images_for_single_and_bulk_posts(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $wsOwner = Workspace::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Galeri Owner',
            'source' => 'local',
        ]);
        $wsStranger = Workspace::query()->create([
            'owner_id' => $stranger->id,
            'name' => 'Galeri Stranger',
            'source' => 'local',
        ]);

        Storage::disk('local')->put('gallery_uploads/owner_1.jpg', 'img-bytes-1');
        Storage::disk('local')->put('gallery_uploads/owner_2.png', 'img-bytes-2');
        Storage::disk('local')->put('gallery_uploads/stranger.jpg', 'img-bytes-stranger');

        $asset1 = MediaAsset::query()->create([
            'user_id' => $owner->id,
            'workspace_id' => $wsOwner->id,
            'stored_file' => 'owner_1.jpg',
            'disk_path' => 'gallery_uploads/owner_1.jpg',
            'original_name' => 'seragam-sd.jpg',
            'renamed_name' => 'seragam-sd.jpg',
            'source_type' => 'manual_single',
            'storage_driver' => 'local',
        ]);
        $asset2 = MediaAsset::query()->create([
            'user_id' => $owner->id,
            'workspace_id' => $wsOwner->id,
            'stored_file' => 'owner_2.png',
            'disk_path' => 'gallery_uploads/owner_2.png',
            'original_name' => 'seragam-smp.png',
            'renamed_name' => 'seragam-smp.png',
            'source_type' => 'manual_bulk',
            'storage_driver' => 'local',
            'usages' => [['context' => 'bulk_scheduled', 'platform' => 'instagram']],
        ]);
        $strangerAsset = MediaAsset::query()->create([
            'user_id' => $stranger->id,
            'workspace_id' => $wsStranger->id,
            'stored_file' => 'stranger.jpg',
            'disk_path' => 'gallery_uploads/stranger.jpg',
            'original_name' => 'privat.jpg',
            'source_type' => 'manual_single',
            'storage_driver' => 'local',
        ]);

        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_gal_key',
            'services.tebar.profile_id' => $wsOwner->id,
        ]);

        Http::fake([
            'https://api.tebar.app/v1/accounts*' => Http::response(['data' => []], 200),
            'https://api.tebar.app/v1/media/upload*' => Http::response(['id' => 'media-from-gal'], 201),
            'https://api.tebar.app/v1/posts*' => Http::response(['id' => 'post-from-gal'], 201),
        ]);

        $this->actingAs($owner);

        // /posts/bulk view renders gallery picker buttons and modal
        $this->withSession(['tebar_profile_id' => $wsOwner->id])
            ->get('/posts/bulk')
            ->assertOk()
            ->assertSee('btn-bulk-select-gallery')
            ->assertSee('bulk-gallery-modal');

        // /api/gallery/items returns only authorized owner workspace assets and honors usage filter
        $this->withSession(['tebar_profile_id' => $wsOwner->id])
            ->getJson('/api/gallery/items?usage=all')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(2, 'items')
            ->assertDontSee('privat.jpg');

        $this->withSession(['tebar_profile_id' => $wsOwner->id])
            ->getJson('/api/gallery/items?usage=unused')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $asset1->id);

        // Stranger asset cannot be selected
        $this->withSession(['tebar_profile_id' => $wsOwner->id])
            ->postJson('/api/bulk-posts/select-gallery', [
                'media_asset_ids' => [$strangerAsset->id],
            ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        // Bulk select both owner gallery assets stages locally without duplicating media_assets rows
        $beforeCount = MediaAsset::query()->count();
        $selRes = $this->withSession(['tebar_profile_id' => $wsOwner->id])
            ->postJson('/api/bulk-posts/select-gallery', [
                'media_asset_ids' => [$asset1->id, $asset2->id],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('storage_mode', 'local')
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.media_asset_id', $asset1->id)
            ->assertJsonPath('items.1.media_asset_id', $asset2->id);

        $this->assertSame($beforeCount, MediaAsset::query()->count());

        $assetId = $selRes->json('asset_id');
        $storedFile = $selRes->json('items.0.stored_file');

        // Preview staged image, generate rename/caption, and queue to Instagram logging usage back to original MediaAsset
        $this->get(route('api.bulk.preview', ['assetId' => $assetId, 'file' => $storedFile]))
            ->assertOk();

        $genRes = $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => $assetId,
            'manual_file' => $storedFile,
            'media_asset_id' => $asset1->id,
            'index' => 1,
            'platform' => 'instagram',
            'variables' => ['kata_kunci' => 'Seragam SD'],
            'caption_prompt' => 'Jual {kata_kunci}',
            'filename_prompt' => 'promo-{kata_kunci}-{index}',
            'image_mode' => 'option_a',
            'use_ai_text' => false,
            'use_ai_image' => false,
        ])->assertOk()
            ->assertJsonPath('media_asset_id', $asset1->id);

        $this->postJson('/api/bulk-posts/publish-item', [
            'asset_id' => $assetId,
            'generated_file' => $storedFile,
            'media_asset_id' => $asset1->id,
            'filename' => $genRes->json('filename'),
            'caption' => $genRes->json('caption'),
            'account_id' => 'acc-ig-1',
            'platform' => 'instagram',
            'scheduled_at' => '2026-12-08T10:00:00+07:00',
        ])->assertCreated()
            ->assertJsonPath('media_asset_id', $asset1->id);

        $this->assertSame($beforeCount, MediaAsset::query()->count());
        $asset1->refresh();
        $this->assertIsArray($asset1->usages);
        $this->assertCount(1, $asset1->usages);
    }

    public function test_truncated_or_broken_ai_json_never_leaks_into_caption_and_fix_command_repairs_existing_records(): void
    {
        $brokenJsonPayload = "{\"title\": \"DISKON WA 0341-361789 GROSIR Seragam\nSekolah SD/MI terdekat Pilihan Gedangan Malang\",\n"
            ."\"caption\": \"Butuh WA 0341-361789 GROSIR Seragam\nSekolah SD/MI terdekat terbaik wilayah Gedangan Malang? Hubungi WA/Telepon: 0341-361789.\n#grosirseragamsekolahsddigedanganmalang\n#GrosirSeragamSekolahMalang\",\n"
            ."\"hashtags\": \"\n#grosirseragamsekolahsddigedanganmalang\n#GrosirSeragamSekolahMalang\",\n"
            ."\"filename\": \"wa-0341-361789";

        Storage::disk('local')->put('bulk_assets/11111111-1111-4111-8111-111111111111/test.png', 'img');

        Http::fake([
            'https://api.cloudflare.com/client/v4/accounts/cf-acc/ai/run/*' => Http::response([
                'success' => true,
                'result' => [
                    'response' => $brokenJsonPayload,
                ],
            ], 200),
            'https://api.tebar.app/v1/profiles' => Http::response([
                'data' => [['id' => 'prof-1', 'name' => 'Utama']],
            ], 200),
            'https://api.tebar.app/v1/accounts*' => Http::response(['data' => []], 200),
            'https://api.tebar.app/v1/posts*' => function ($req) use ($brokenJsonPayload) {
                if ($req->method() === 'GET') {
                    return Http::response([
                        'data' => [[
                            'id' => 'post-broken-json',
                            'profile_id' => 'prof-1',
                            'content' => "SD/MI terdekat Pilihan Gedangan Malang\n\n".$brokenJsonPayload,
                            'status' => 'scheduled',
                            'scheduled_at' => '2026-12-08T10:00:00+07:00',
                            'targets' => [[
                                'id' => 'tgt-1',
                                'account_id' => 'acc-1',
                                'platform' => 'instagram',
                                'status' => 'pending',
                            ]],
                        ]],
                        'next_cursor' => null,
                    ], 200);
                }

                return Http::response(['data' => ['id' => 'post-broken-json']], 200);
            },
        ]);

        // 1. generateItem with broken/truncated AI JSON extracts clean caption (zero JSON leaked) & sets max_tokens >= 1000
        $res = $this->postJson('/api/bulk-posts/generate-item', [
            'asset_id' => '11111111-1111-4111-8111-111111111111',
            'manual_file' => 'test.png',
            'index' => 1,
            'platform' => 'instagram',
            'variables' => ['kata_kunci' => 'Seragam SD'],
            'caption_prompt' => 'Jual {kata_kunci}',
            'filename_prompt' => 'wa-0341-361789-{kata_kunci}',
            'image_mode' => 'option_a',
            'use_ai_text' => true,
            'use_ai_image' => false,
            'ai_override' => [
                'provider' => 'cloudflare',
                'cloudflare_account_id' => 'cf-acc',
                'cloudflare_api_token' => 'cf-tok',
            ],
        ])->assertOk();

        $caption = (string) $res->json('caption');
        $this->assertStringNotContainsString('{"title"', $caption);
        $this->assertStringNotContainsString('"caption":', $caption);
        $this->assertStringContainsString('Butuh WA 0341-361789 GROSIR Seragam', $caption);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.cloudflare.com') && ($req['max_tokens'] ?? 0) >= 1000);

        // 2. Existing broken LocalDraft and scheduled Tebar post are repaired by tebar:fix-json-captions
        config(['services.tebar.api_key' => 'tb_live_fix_key']);
        $draft = LocalDraft::query()->create([
            'kind' => 'bulk',
            'profile_id' => 'prof-1',
            'title' => 'Draft Broken JSON',
            'items_count' => 1,
            'payload' => [
                'batch_items' => [[
                    'uid' => 'item-1',
                    'account' => ['platform' => 'instagram'],
                    'caption' => "SD/MI terdekat Pilihan Gedangan Malang\n\n".$brokenJsonPayload,
                ]],
            ],
        ]);

        $this->artisan('tebar:fix-json-captions')
            ->assertExitCode(0);

        $draft->refresh();
        $fixedDraftCaption = (string) ($draft->payload['batch_items'][0]['caption'] ?? '');
        $this->assertStringNotContainsString('{"title"', $fixedDraftCaption);
        $this->assertStringNotContainsString('"filename"', $fixedDraftCaption);
        $this->assertStringContainsString('Butuh WA 0341-361789 GROSIR Seragam', $fixedDraftCaption);

        Http::assertSent(fn ($req) => $req->method() === 'PATCH'
            && str_ends_with($req->url(), '/v1/posts/post-broken-json')
            && ! str_contains((string) ($req['content'] ?? ''), '{"title"')
            && str_contains((string) ($req['content'] ?? ''), 'Butuh WA 0341-361789 GROSIR Seragam'));
    }
}
