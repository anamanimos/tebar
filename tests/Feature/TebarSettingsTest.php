<?php

namespace Tests\Feature;

use App\Services\BulkAiService;
use App\Services\TebarApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TebarSettingsTest extends TestCase
{
    use RefreshDatabase;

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
}
