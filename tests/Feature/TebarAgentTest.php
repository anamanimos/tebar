<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentKnowledgeItem;
use App\Models\AiProvider;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappConnection;
use App\Models\WhatsappConversation;
use App\Models\Workspace;
use App\Services\BulkAiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarAgentTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_agents_index_detail_and_knowledge_pages_render_and_crud_works(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->get('/agents')->assertOk()->assertSee('Buat agent');
        $this->actingAs($user)->get('/agents/knowledge')->assertOk()->assertSee('Knowledge');

        // Create text knowledge
        $kbRes = $this->actingAs($user)->postJson('/agents/knowledge', [
            'type' => 'text',
            'title' => 'FAQ Pengiriman',
            'content' => 'Pengiriman dilakukan Senin-Sabtu. COD tersedia untuk Jabodetabek.',
        ]);
        $kbRes->assertCreated()->assertJsonPath('item.title', 'FAQ Pengiriman');
        $kbId = $kbRes->json('item.id');

        // Create link knowledge
        Http::fake([
            'https://tokomu.example.com/faq' => Http::response('<html><title>FAQ Toko</title><body><p>Garansi retur 7 hari.</p></body></html>', 200),
        ]);
        $linkRes = $this->actingAs($user)->postJson('/agents/knowledge', [
            'type' => 'link',
            'url' => 'https://tokomu.example.com/faq',
        ]);
        $linkRes->assertCreated()->assertJsonPath('item.title', 'FAQ Toko');

        // Create agent
        $agentRes = $this->actingAs($user)->postJson('/agents', [
            'name' => 'Marketer',
        ]);
        $agentRes->assertCreated()->assertJsonPath('agent.name', 'Marketer');
        $agentId = $agentRes->json('agent.id');

        $this->actingAs($user)->get('/agents/'.$agentId)
            ->assertOk()
            ->assertSee('Marketer')
            ->assertSee('Uji coba');

        // Update agent settings & attach knowledge
        $this->actingAs($user)->patchJson('/agents/'.$agentId, [
            'is_active' => true,
            'instructions' => 'Jawab ramah dengan sapaan Kak.',
            'knowledge_item_ids' => [$kbId],
            'ai_notice_enabled' => true,
            'max_steps' => 5,
        ])->assertOk()->assertJsonPath('agent.is_active', true);

        // Handoff keyword test
        $handoffRes = $this->actingAs($user)->postJson('/agents/'.$agentId.'/test', [
            'message' => 'Tolong sambungkan ke admin ya',
        ]);
        $handoffRes->assertOk()->assertJsonPath('status', 'handed_off');

        // AI test reply
        Setting::setMany([
            'ai.provider' => 'openai',
            'ai.openai.api_key' => 'sk-test-agent',
            'ai.openai.base_url' => 'https://api.openai.com/v1',
        ]);
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Halo Kak, pengiriman dilakukan Senin-Sabtu ya!']]],
            ], 200),
        ]);

        $replyRes = $this->actingAs($user)->postJson('/agents/'.$agentId.'/test', [
            'message' => 'Kapan jadwal kirim?',
        ]);
        $replyRes->assertOk()->assertJsonPath('status', 'replied');
        $this->assertStringContainsString('Dibalas otomatis oleh AI', $replyRes->json('reply'));

        // Delete knowledge & agent
        $this->actingAs($user)->deleteJson('/agents/knowledge/'.$kbId)->assertOk();
        $this->actingAs($user)->deleteJson('/agents/'.$agentId)->assertOk();
        $this->assertNull(Agent::query()->find($agentId));
        $this->assertNull(AgentKnowledgeItem::query()->find($kbId));
    }

    public function test_active_agent_replies_to_incoming_whatsapp_webhook(): void
    {
        $user = $this->makeUser();
        $conn = WhatsappConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => 'ws-agent',
            'device_id' => 'dev-agent-1',
            'display_name' => 'CS Kikes',
            'phone' => '628111111111',
            'status' => 'active',
        ]);

        Agent::query()->create([
            'workspace_id' => 'ws-agent',
            'user_id' => $user->id,
            'name' => 'CS Auto',
            'is_active' => true,
            'instructions' => 'Jawab ramah.',
            'handoff_keywords' => ['admin'],
            'wa_connection_ids' => [$conn->id],
        ]);

        Setting::setMany([
            'ai.provider' => 'openai',
            'ai.openai.api_key' => 'sk-test-agent',
            'ai.openai.base_url' => 'https://api.openai.com/v1',
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Halo Kak, stok tersedia!']]],
            ], 200),
            '*/send/message' => Http::response([
                'code' => 'SUCCESS',
                'results' => ['message_id' => 'wamid-ai-1'],
            ], 200),
        ]);

        $this->postJson('/webhooks/gowa', [
            'event' => 'message',
            'device_id' => 'dev-agent-1',
            'payload' => [
                'id' => 'wamid-in-55',
                'from' => '6281999888777@s.whatsapp.net',
                'pushname' => 'Andi',
                'body' => 'Apakah stok ready?',
                'from_me' => false,
                'type' => 'text',
            ],
        ])->assertOk();

        $conv = WhatsappConversation::query()->where('whatsapp_connection_id', $conn->id)->first();
        $this->assertNotNull($conv);
        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_conversation_id' => $conv->id,
            'direction' => 'outgoing',
            'body' => 'Halo Kak, stok tersedia!',
        ]);
    }

    public function test_split_settings_pages_and_ai_api_test_endpoint_work(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->get('/settings')->assertOk()->assertSee('Konfigurasi API Tebar');
        $this->actingAs($user)->get('/settings/tebar')->assertOk()->assertSee('Konfigurasi API Tebar');
        $this->actingAs($user)->get('/settings/ai')->assertOk()->assertSee('Tes Koneksi API AI');
        $this->actingAs($user)->get('/settings/storage')->assertOk()->assertSee('Penyimpanan & Retensi Media');

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Koneksi AI aktif!']]],
            ], 200),
        ]);

        $res = $this->actingAs($user)->postJson('/settings/ai/test-text', [
            'ai_provider' => 'openai',
            'openai_base_url' => 'https://api.openai.com/v1',
            'openai_api_key' => 'sk-test-123',
            'openai_text_model' => 'gpt-4o-mini',
        ]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('reply', 'Koneksi AI aktif!');

        // Saving AI settings must persist for the logged-in user without colliding with other users
        $other = User::factory()->create(['role' => 'user', 'is_active' => true]);
        Setting::setMany([
            'ai.provider' => 'openai',
            'ai.openai.base_url' => 'https://other.example.com/v1',
            'ai.openai.text_model' => 'other-model',
        ], $other->id);

        $this->actingAs($user)->post('/settings', [
            'section' => 'ai',
            'ai_provider' => 'openai',
            'openai_base_url' => 'https://llm.rapforum.online/v1',
            'openai_api_key' => 'sk-rap-saved',
            'openai_text_model' => 'rap/deepseek-v4',
        ])->assertRedirect(route('settings.ai'));

        $this->actingAs($user)->get('/settings/ai')
            ->assertOk()
            ->assertSee('https://llm.rapforum.online/v1')
            ->assertSee('rap/deepseek-v4');
    }

    public function test_multi_ai_providers_crud_protocols_and_automatic_failover(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);

        // 1. Add OpenAI-compatible primary provider with custom specs & headers
        $p1Res = $this->postJson('/settings/ai/providers', [
            'name' => 'OpenRouter Utama',
            'preset_key' => 'openrouter',
            'driver' => 'openai',
            'base_url' => 'https://openrouter.example.test/api/v1',
            'api_key' => 'sk-or-test-1',
            'text_model' => 'deepseek/deepseek-chat',
            'temperature' => 0.35,
            'max_tokens' => 2048,
            'timeout_seconds' => 30,
            'extra_headers' => ['HTTP-Referer' => 'https://tebar.damaijaya.my.id'],
            'supports_text' => true,
            'supports_image' => false,
            'priority' => 1,
            'is_active' => true,
            'is_default' => true,
        ])->assertStatus(201)->assertJsonPath('ok', true);
        $p1Id = $p1Res->json('provider.id');

        // 2. Add Google Gemini provider as fallback #2
        $p2Res = $this->postJson('/settings/ai/providers', [
            'name' => 'Gemini Flash Fallback',
            'preset_key' => 'gemini',
            'driver' => 'gemini',
            'base_url' => 'https://gemini.example.test/v1beta',
            'api_key' => 'gem-test-key',
            'text_model' => 'gemini-2.5-flash',
            'supports_text' => true,
            'priority' => 2,
            'is_active' => true,
            'is_default' => false,
        ])->assertStatus(201);
        $p2Id = $p2Res->json('provider.id');

        // 3. Add Anthropic Claude provider as fallback #3
        $p3Res = $this->postJson('/settings/ai/providers', [
            'name' => 'Claude Haiku Spec',
            'preset_key' => 'anthropic',
            'driver' => 'anthropic',
            'base_url' => 'https://anthropic.example.test/v1',
            'api_key' => 'sk-ant-test',
            'text_model' => 'claude-3-5-haiku-latest',
            'max_tokens' => 1500,
            'supports_text' => true,
            'priority' => 3,
            'is_active' => true,
            'is_default' => false,
        ])->assertStatus(201);
        $p3Id = $p3Res->json('provider.id');

        // Page renders all 3 providers, filter search & modal
        $this->get('/settings/ai')
            ->assertOk()
            ->assertSee('OpenRouter Utama')
            ->assertSee('Gemini Flash Fallback')
            ->assertSee('Claude Haiku Spec')
            ->assertSee('id="search-ai-providers"', false)
            ->assertSee('id="btn-open-filter"', false)
            ->assertSee('id="ai-provider-modal"', false);

        Http::fake([
            'https://gemini.example.test/v1beta/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Respon dari Gemini Flash!']]]]],
            ], 200),
            'https://anthropic.example.test/v1/messages' => Http::response([
                'content' => [['type' => 'text', 'text' => 'Respon dari Anthropic Claude!']],
            ], 200),
            'https://openrouter.example.test/api/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Primary key disabled'],
            ], 403),
        ]);

        // Test Gemini & Anthropic protocol adapters directly via endpoint
        $this->postJson('/settings/ai/providers/test', [
            'provider_id' => $p2Id,
            'driver' => 'gemini',
            'prompt' => 'Tes Gemini',
        ])->assertOk()->assertJsonPath('reply', 'Respon dari Gemini Flash!');

        $this->postJson('/settings/ai/providers/test', [
            'provider_id' => $p3Id,
            'driver' => 'anthropic',
            'prompt' => 'Tes Claude',
        ])->assertOk()->assertJsonPath('reply', 'Respon dari Anthropic Claude!');

        // Test automatic failover: primary #1 fails 403 -> automatically falls back to Gemini #2
        $reply = app(BulkAiService::class)->generateChatReply('System prompt', 'Halo tes fallback', null, $user->id);
        $this->assertSame('Respon dari Gemini Flash!', $reply['reply']);
        $this->assertSame('gemini-2.5-flash', $reply['model']);

        // Test /aremastyle-style per-role switcher & ordered failover routing
        $this->postJson('/settings/ai/routes', [
            'enabled' => ['agent' => true, 'text' => true, 'image' => false],
            'routes' => [
                'agent' => [['provider_id' => $p2Id, 'model' => 'gemini-2.5-flash']],
                'text' => [['provider_id' => $p3Id, 'model' => 'claude-3-5-haiku-latest'], ['provider_id' => $p2Id, 'model' => '']],
                'image' => [],
            ],
        ])->assertOk()->assertJsonPath('ok', true);

        $agentReply = app(BulkAiService::class)->generateChatReply('Sys', 'Hi', null, $user->id, [], ['role' => 'agent']);
        $this->assertSame('Respon dari Gemini Flash!', $agentReply['reply']);

        $textReply = app(BulkAiService::class)->generateChatReply('Sys', 'Hi', null, $user->id, [], ['role' => 'text']);
        $this->assertSame('Respon dari Anthropic Claude!', $textReply['reply']);

        // Turning agent role switch OFF blocks agent execution cleanly
        $this->postJson('/settings/ai/routes', [
            'enabled' => ['agent' => false, 'text' => true, 'image' => true],
            'routes' => [
                'agent' => [['provider_id' => $p2Id, 'model' => '']],
                'text' => [['provider_id' => $p3Id, 'model' => '']],
                'image' => [],
            ],
        ])->assertOk();

        $this->expectException(\RuntimeException::class);
        app(BulkAiService::class)->generateChatReply('Sys', 'Hi', null, $user->id, [], ['role' => 'agent']);
    }

    public function test_multi_ai_providers_lifecycle_edit_default_toggle_and_delete(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);

        $p1Id = $this->postJson('/settings/ai/providers', [
            'name' => 'OpenRouter Utama',
            'driver' => 'openai',
            'base_url' => 'https://openrouter.example.test/api/v1',
            'api_key' => 'sk-1',
            'text_model' => 'gpt-4o-mini',
            'is_default' => true,
        ])->assertStatus(201)->json('provider.id');

        $p2Id = $this->postJson('/settings/ai/providers', [
            'name' => 'Gemini Second',
            'driver' => 'gemini',
            'api_key' => 'gem-2',
            'text_model' => 'gemini-2.5-flash',
        ])->assertStatus(201)->json('provider.id');

        $p3Id = $this->postJson('/settings/ai/providers', [
            'name' => 'Claude Third',
            'driver' => 'anthropic',
            'api_key' => 'ant-3',
            'text_model' => 'claude-3-5-haiku-latest',
        ])->assertStatus(201)->json('provider.id');

        // Update specs, set default, toggle & delete cleanly
        $this->patchJson("/settings/ai/providers/{$p3Id}", [
            'name' => 'Claude Sonnet Updated',
            'driver' => 'anthropic',
            'text_model' => 'claude-sonnet-4-20250514',
            'temperature' => 0.2,
            'priority' => 1,
        ])->assertOk()->assertJsonPath('provider.name', 'Claude Sonnet Updated');

        $this->postJson("/settings/ai/providers/{$p2Id}/default")
            ->assertOk()
            ->assertJsonPath('provider.is_default', true);
        $this->assertFalse((bool) AiProvider::findOrFail($p1Id)->is_default);

        $this->postJson("/settings/ai/providers/{$p3Id}/toggle")
            ->assertOk()
            ->assertJsonPath('provider.is_active', false);

        $this->deleteJson("/settings/ai/providers/{$p1Id}")
            ->assertOk()
            ->assertJsonPath('ok', true);
        $this->assertNull(AiProvider::find($p1Id));
    }

    public function test_agent_detail_only_displays_whatsapp_accounts_from_agent_workspace(): void
    {
        $user = $this->makeUser();

        $wsA = Workspace::query()->create([
            'id' => 'ws-kipailakes',
            'name' => 'KipaIlakes',
            'owner_id' => $user->id,
            'is_default' => true,
        ]);
        $wsB = Workspace::query()->create([
            'id' => 'ws-sevencols',
            'name' => 'Sevencols',
            'owner_id' => $user->id,
            'is_default' => false,
        ]);

        $waA = WhatsappConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $wsA->id,
            'device_id' => 'dev-kikes',
            'display_name' => 'Kikes',
            'phone' => '6285111363380',
            'status' => 'active',
        ]);
        $waB = WhatsappConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $wsB->id,
            'device_id' => 'dev-sevencols',
            'display_name' => 'Sevencols WA',
            'phone' => '62881082706878',
            'status' => 'active',
        ]);

        $agent = Agent::query()->create([
            'workspace_id' => $wsA->id,
            'user_id' => $user->id,
            'name' => 'CS Toko',
            'is_active' => false,
            'wa_connection_ids' => [],
        ]);

        // Even without session('tebar_profile_id') set, WorkspaceContextResolver resolves ws-kipailakes
        // and AgentController::show() must not leak WA accounts from ws-sevencols.
        $this->actingAs($user)
            ->get('/agents/'.$agent->id)
            ->assertOk()
            ->assertSee('Kikes')
            ->assertDontSee('Sevencols WA');

        // Updating wa_connection_ids must also ignore connections belonging to other workspaces.
        $this->actingAs($user)
            ->patchJson('/agents/'.$agent->id, [
                'wa_connection_ids' => [$waA->id, $waB->id],
            ])
            ->assertOk()
            ->assertJsonPath('agent.wa_connection_ids', [$waA->id]);
    }

    public function test_agent_preserves_multi_turn_history_and_strips_repeated_greetings_and_questions(): void
    {
        $user = $this->makeUser();
        $ws = Workspace::query()->create([
            'name' => 'Seragam Malang',
            'owner_id' => $user->id,
            'is_default' => true,
        ]);

        Setting::setMany([
            'ai.provider' => 'openai',
            'ai.openai.api_key' => 'sk-test-agent',
            'ai.openai.base_url' => 'https://api.openai.com/v1',
        ], $user->id);

        $agent = Agent::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'name' => 'Titi CS',
            'is_active' => true,
            'instructions' => 'Jawab singkat, ramah, jangan mengulang perkenalan.',
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => 'Halo, Kak! Saya Titi dari Seragam Malang. Rok pramuka mulai Rp85.000, Kak. Kalau boleh tahu, dengan siapa saya berbicara?',
                        ],
                    ]],
                ], 200),
        ]);

        // Simulate Turn 2 from Uji coba with Turn 1 history included;
        // even if model repeats greeting & name question, app strips those repetitions cleanly.
        $res = $this->actingAs($user)->postJson('/agents/'.$agent->id.'/test', [
            'message' => 'harga berapa?',
            'history' => [
                ['role' => 'user', 'content' => 'pagi, ada rok pramuka?'],
                ['role' => 'assistant', 'content' => 'Pagi, Kak! Dengan Titi dari Seragam Malang ya. Untuk rok pramuka tersedia, Kak. Kalau boleh tahu, dengan Kak siapa saya berbicara?'],
            ],
        ])->assertOk()
            ->assertJsonPath('status', 'replied');

        $reply = (string) $res->json('reply');
        $this->assertStringContainsString('Rok pramuka mulai Rp85.000, Kak.', $reply);
        $this->assertStringNotContainsString('Saya Titi dari Seragam Malang', $reply);
        $this->assertStringNotContainsString('dengan siapa saya berbicara', mb_strtolower($reply));

        Http::assertSent(function ($request) {
            $msgs = $request['messages'] ?? [];

            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && count($msgs) === 4
                && $msgs[1]['role'] === 'user'
                && $msgs[1]['content'] === 'pagi, ada rok pramuka?'
                && $msgs[2]['role'] === 'assistant'
                && $msgs[3]['role'] === 'user'
                && $msgs[3]['content'] === 'harga berapa?';
        });
    }
}
