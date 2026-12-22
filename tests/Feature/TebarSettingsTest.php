<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\User;
use App\Services\BulkAiService;
use App\Services\TebarApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_settings_page_renders_tebar_api_and_ai_provider_sections(): void
    {
        config(['services.tebar.api_key' => null]);

        $this->get('/settings')
            ->assertOk()
            ->assertSee('Pengaturan API Tebar &amp; Provider AI', false)
            ->assertSee('Konfigurasi API Tebar')
            ->assertSee('Konfigurasi Provider AI (Bulk Generator)')
            ->assertSee('OpenAI Standard')
            ->assertSee('Cloudflare Workers AI');
    }

    public function test_settings_update_persists_key_values_and_resolves_in_services(): void
    {
        config([
            'services.tebar.base_url' => '',
            'services.tebar.api_key' => '',
            'services.tebar.profile_id' => '',
            'services.ai.provider' => 'openai',
            'services.ai.openai.api_key' => '',
            'services.ai.cloudflare.account_id' => '',
            'services.ai.cloudflare.api_token' => '',
        ]);

        $response = $this->post('/settings', [
            'tebar_base_url' => 'https://custom-api.tebar.test/v1',
            'tebar_api_key' => 'tb_live_settings_123456',
            'tebar_profile_id' => 'prof_settings_99',
            'ai_provider' => 'cloudflare',
            'openai_base_url' => 'https://openai-proxy.test/v1',
            'openai_api_key' => 'sk-settings-abc123',
            'openai_text_model' => 'gpt-4.1-mini',
            'openai_image_model' => 'gpt-image-1',
            'cloudflare_account_id' => 'cf_acc_001122',
            'cloudflare_api_token' => 'cf_tok_secret_789',
            'cloudflare_text_model' => '@cf/meta/llama-3.3-70b-instruct-fp8-fast',
            'cloudflare_image_model' => '@cf/runwayml/stable-diffusion-v1-5-img2img',
        ]);

        $response->assertRedirect('/settings');

        $this->assertDatabaseHas('settings', ['key' => 'tebar.base_url', 'value' => 'https://custom-api.tebar.test/v1']);
        $this->assertDatabaseHas('settings', ['key' => 'tebar.api_key', 'value' => 'tb_live_settings_123456']);
        $this->assertDatabaseHas('settings', ['key' => 'tebar.profile_id', 'value' => 'prof_settings_99']);
        $this->assertDatabaseHas('settings', ['key' => 'ai.provider', 'value' => 'cloudflare']);
        $this->assertDatabaseHas('settings', ['key' => 'ai.openai.base_url', 'value' => 'https://openai-proxy.test/v1']);
        $this->assertDatabaseHas('settings', ['key' => 'ai.openai.api_key', 'value' => 'sk-settings-abc123']);
        $this->assertDatabaseHas('settings', ['key' => 'ai.cloudflare.account_id', 'value' => 'cf_acc_001122']);
        $this->assertDatabaseHas('settings', ['key' => 'ai.cloudflare.api_token', 'value' => 'cf_tok_secret_789']);

        $apiClient = app(TebarApiClient::class);
        $this->assertSame('https://custom-api.tebar.test/v1', $apiClient->baseUrl());
        $creds = $apiClient->resolveCredentials();
        $this->assertSame('tb_live_settings_123456', $creds['api_key']);
        $this->assertSame('prof_settings_99', $creds['profile_id']);

        $aiCfg = app(BulkAiService::class)->resolveConfig();
        $this->assertSame('cloudflare', $aiCfg['provider']);
        $this->assertSame('https://openai-proxy.test/v1', $aiCfg['openai']['base_url']);
        $this->assertSame('sk-settings-abc123', $aiCfg['openai']['api_key']);
        $this->assertSame('cf_acc_001122', $aiCfg['cloudflare']['account_id']);
        $this->assertSame('cf_tok_secret_789', $aiCfg['cloudflare']['api_token']);
    }

    public function test_settings_can_clear_saved_api_keys_and_tokens(): void
    {
        $this->post('/settings', [
            'tebar_base_url' => 'https://api.tebar.app/v1',
            'tebar_api_key' => 'tb_live_keep',
            'ai_provider' => 'openai',
            'openai_api_key' => 'sk-keep',
            'cloudflare_api_token' => 'cf-keep',
        ])->assertRedirect('/settings');

        $this->post('/settings', [
            'tebar_base_url' => 'https://api.tebar.app/v1',
            'clear_tebar_key' => '1',
            'ai_provider' => 'openai',
            'clear_openai_key' => '1',
            'clear_cloudflare_token' => '1',
        ])->assertRedirect('/settings');

        $this->assertDatabaseHas('settings', ['key' => 'tebar.api_key', 'value' => '']);
        $this->assertDatabaseHas('settings', ['key' => 'ai.openai.api_key', 'value' => '']);
        $this->assertDatabaseHas('settings', ['key' => 'ai.cloudflare.api_token', 'value' => '']);
    }

    public function test_tebar_config_modal_endpoint_persists_and_clears_api_key_in_settings(): void
    {
        config([
            'services.tebar.api_key' => '',
            'services.tebar.profile_id' => '',
        ]);

        $this->postJson('/api/tebar-config', [
            'api_key' => 'tb_live_modal_999',
            'profile_id' => 'prof_modal_1',
        ])
            ->assertOk()
            ->assertJsonPath('saved', true);

        $this->assertDatabaseHas('settings', ['key' => 'tebar.api_key', 'value' => 'tb_live_modal_999']);
        $this->assertDatabaseHas('settings', ['key' => 'tebar.profile_id', 'value' => 'prof_modal_1']);

        $creds = app(TebarApiClient::class)->resolveCredentials();
        $this->assertSame('tb_live_modal_999', $creds['api_key']);
        $this->assertSame('prof_modal_1', $creds['profile_id']);

        $this->postJson('/api/tebar-config', ['clear' => '1'])
            ->assertOk()
            ->assertJsonPath('cleared', true);

        $this->assertDatabaseHas('settings', ['key' => 'tebar.api_key', 'value' => '']);
    }

    public function test_bulk_ai_config_endpoint_persists_keys_in_settings(): void
    {
        config([
            'services.ai.openai.api_key' => '',
            'services.ai.cloudflare.account_id' => '',
            'services.ai.cloudflare.api_token' => '',
        ]);

        $this->postJson('/api/bulk-posts/ai-config', [
            'provider' => 'cloudflare',
            'cloudflare_account_id' => 'cf_modal_acc',
            'cloudflare_api_token' => 'cf_modal_tok',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('ai_config.provider', 'cloudflare')
            ->assertJsonPath('ai_config.has_cloudflare_token', true);

        $this->assertDatabaseHas('settings', ['key' => 'ai.provider', 'value' => 'cloudflare']);
        $this->assertDatabaseHas('settings', ['key' => 'ai.cloudflare.account_id', 'value' => 'cf_modal_acc']);
        $this->assertDatabaseHas('settings', ['key' => 'ai.cloudflare.api_token', 'value' => 'cf_modal_tok']);

        $aiCfg = app(BulkAiService::class)->resolveConfig();
        $this->assertSame('cf_modal_acc', $aiCfg['cloudflare']['account_id']);
        $this->assertSame('cf_modal_tok', $aiCfg['cloudflare']['api_token']);
    }

    public function test_settings_update_returns_json_when_requested_via_ajax(): void
    {
        $this->postJson('/settings', [
            'tebar_base_url' => 'https://ajax-api.tebar.test/v1',
            'ai_provider' => 'openai',
            'storage_driver' => 'local',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'message']);

        $this->assertDatabaseHas('settings', [
            'key' => 'tebar.base_url',
            'value' => 'https://ajax-api.tebar.test/v1',
        ]);
    }

    public function test_simplified_tebar_tab_expanded_ai_providers_custom_provider_and_telegram_hybrid_ui(): void
    {
        $res = $this->get('/settings')->assertOk();

        // API Tebar tab shows only API key field
        $res->assertSee('id="tebar-api-key"', false)
            ->assertDontSee('id="tebar-base-url"', false)
            ->assertDontSee('id="tebar-profile-id"', false);

        // AI Provider catalog includes expanded presets & Custom Provider + Test controls
        $res->assertSee('Google Gemini')
            ->assertSee('OpenRouter')
            ->assertSee('Together AI')
            ->assertSee('Groq Cloud')
            ->assertSee('DeepSeek')
            ->assertSee('xAI Grok')
            ->assertSee('Mistral AI')
            ->assertSee('Fireworks AI')
            ->assertSee('DeepInfra')
            ->assertSee('SiliconFlow')
            ->assertSee('Pollinations AI')
            ->assertSee('Custom Provider')
            ->assertSee('id="btn-test-ai-text"', false)
            ->assertSee('id="btn-test-ai-image"', false);

        // Telegram tab removes Mode Penyimpanan Media dropdown and defaults to telegram_hybrid, hiding sync button when 0 unsynced
        $res->assertDontSee('id="storage-driver"', false)
            ->assertDontSee('Mode Penyimpanan Media')
            ->assertSee('name="storage_driver" value="telegram_hybrid"', false)
            ->assertDontSee('id="btn-sync-tg-storage"', false);

        // Add 1 unsynced local asset -> migration button appears
        MediaAsset::query()->create([
            'user_id' => auth()->id(),
            'stored_file' => 'unsynced.png',
            'disk_path' => 'gallery_uploads/unsynced.png',
            'mime_type' => 'image/png',
            'file_size' => 100,
            'source_type' => 'composer_upload',
        ]);

        $this->get('/settings')
            ->assertOk()
            ->assertSee('id="btn-sync-tg-storage"', false);
    }

    public function test_custom_ai_provider_saves_and_tests_text_and_image_generation(): void
    {
        $this->postJson('/settings', [
            'tebar_api_key' => 'tb_live_only_key_99',
            'ai_provider' => 'custom',
            'ai_base_url' => 'https://llm-proxy.example.com/v1',
            'ai_api_key' => 'custom-secret-1',
            'ai_text_model' => 'llama-3.3-70b',
            'ai_image_model' => 'flux-pro',
            'ai_image_endpoint' => 'generations',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('settings', ['key' => 'tebar.api_key', 'value' => 'tb_live_only_key_99']);
        $this->assertDatabaseHas('settings', ['key' => 'storage.driver', 'value' => 'telegram_hybrid']);
        $this->assertDatabaseHas('settings', ['key' => 'ai.provider', 'value' => 'custom']);
        $this->assertDatabaseHas('settings', ['key' => 'ai.preset.custom.base_url', 'value' => 'https://llm-proxy.example.com/v1']);

        $pngBytes = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        Http::fake([
            'https://llm-proxy.example.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Koneksi Custom Provider aktif dan siap!']]],
            ], 200),
            'https://llm-proxy.example.com/v1/images/generations' => Http::response([
                'data' => [['b64_json' => base64_encode($pngBytes)]],
            ], 200),
        ]);

        $this->postJson('/settings/ai-test-text', [
            'ai_provider' => 'custom',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('model', 'llama-3.3-70b')
            ->assertJsonPath('preview_text', 'Koneksi Custom Provider aktif dan siap!');

        $this->postJson('/settings/ai-test-image', [
            'ai_provider' => 'custom',
            'test_image_prompt' => 'Minimalist product studio shot',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('model', 'flux-pro')
            ->assertJsonStructure(['ok', 'provider', 'model', 'latency_ms', 'mime_type', 'image_data_url', 'message']);
    }

    public function test_ai_provider_dropdown_live_model_loading_and_multiple_dynamic_custom_providers(): void
    {
        // Dropdown & model loader UI controls render cleanly without duplicate text inputs
        $this->get('/settings')
            ->assertOk()
            ->assertSee('id="settings-ai-provider-select"', false)
            ->assertSee('id="btn-load-ai-models"', false)
            ->assertSee('id="btn-add-custom-provider"', false)
            ->assertSee('id="ai-text-model-select" name="ai_text_model"', false)
            ->assertSee('id="ai-image-model-select" name="ai_image_model"', false)
            ->assertSee('id="cf-text-model-select" name="cloudflare_text_model"', false)
            ->assertSee('id="cf-image-model-select" name="cloudflare_image_model"', false)
            ->assertDontSee('id="ai-text-model"', false)
            ->assertDontSee('id="ai-image-model"', false)
            ->assertDontSee('id="cloudflare-text-model"', false)
            ->assertDontSee('id="cloudflare-image-model"', false);

        // Create 2 dynamic custom providers (e.g., 9Router Lokal & Ollama Office)
        $res1 = $this->postJson('/settings/ai-custom-provider', [
            'name' => '9Router Lokal',
            'base_url' => 'http://localhost:20128/v1',
            'api_key' => 'sk-9router-local',
            'text_model' => 'if/kimi-k2',
            'image_model' => 'flux-schnell',
            'image_endpoint' => 'generations',
        ])->assertCreated()->assertJsonPath('ok', true);

        $customId1 = $res1->json('provider_id');
        $this->assertStringStartsWith('custom_', (string) $customId1);

        $res2 = $this->postJson('/settings/ai-custom-provider', [
            'name' => 'Ollama Office',
            'base_url' => 'http://127.0.0.1:11434/v1',
            'text_model' => 'llama3.2',
        ])->assertCreated()->assertJsonPath('ok', true);

        $customId2 = $res2->json('provider_id');
        $this->assertNotSame($customId1, $customId2);

        // Both custom providers appear in /settings dropdown
        $this->get('/settings')
            ->assertOk()
            ->assertSee($customId1)
            ->assertSee('9Router Lokal')
            ->assertSee($customId2)
            ->assertSee('Ollama Office');

        // Load models live from 9Router OpenAI-compatible /v1/models & Cloudflare ai/models/search
        Http::fake([
            'http://localhost:20128/v1/models' => Http::response([
                'data' => [
                    ['id' => 'if/kimi-k2', 'type' => 'text'],
                    ['id' => 'gc/gemini-2.5-pro'],
                    ['id' => 'black-forest-labs/FLUX.1-schnell', 'capabilities' => ['image']],
                ],
            ], 200),
            'https://api.cloudflare.com/client/v4/accounts/cf_acc_123/ai/models/search*' => Http::response([
                'success' => true,
                'result' => [
                    ['name' => '@cf/meta/llama-3.3-70b-instruct-fp8-fast', 'task' => ['name' => 'Text Generation']],
                    ['name' => '@cf/black-forest-labs/flux-1-schnell', 'task' => ['name' => 'Text-to-Image']],
                ],
            ], 200),
            'http://localhost:20128/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => '9Router aktif!']]],
            ], 200),
        ]);

        $modelsRes1 = $this->postJson('/settings/ai-models', [
            'ai_provider' => $customId1,
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('count', 3);

        $this->assertContains('if/kimi-k2', $modelsRes1->json('all_models'));
        $this->assertContains('black-forest-labs/FLUX.1-schnell', $modelsRes1->json('image_models'));

        $cfModelsRes = $this->postJson('/settings/ai-models', [
            'ai_provider' => 'cloudflare',
            'cloudflare_account_id' => 'cf_acc_123',
            'cloudflare_api_token' => 'cf_tok_abc',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('provider', 'Cloudflare Workers AI');

        $this->assertContains('@cf/meta/llama-3.3-70b-instruct-fp8-fast', $cfModelsRes->json('text_models'));
        $this->assertContains('@cf/black-forest-labs/flux-1-schnell', $cfModelsRes->json('image_models'));

        // Test text generation using active dynamic custom provider
        $this->postJson('/settings/ai-test-text', [
            'ai_provider' => $customId1,
            'ai_model' => 'if/kimi-k2',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('preview_text', '9Router aktif!');

        // Delete second custom provider
        $this->deleteJson('/settings/ai-custom-provider/' . $customId2)
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->get('/settings')
            ->assertOk()
            ->assertSee($customId1)
            ->assertDontSee($customId2);
    }
}
