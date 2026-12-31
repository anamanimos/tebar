<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\IgAutomationLog;
use App\Models\IgAutomationRule;
use App\Models\InstagramConnection;
use App\Models\User;
use App\Models\WhatsappConnection;
use App\Models\Workspace;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarAutomationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_automations_page_renders_under_interaksi_per_platform_and_syncs_opt_in_webhooks(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-auto-1', 'name' => 'Auto WS', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_auto_key',
        ]);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_auto_acc',
            'ig_user_id' => '123456',
            'username' => 'toko_auto',
            'display_name' => 'Toko Auto',
            'proxy' => 'http://res:pass@103.1.2.3:8080',
            'status' => 'active',
            'connected_at' => now(),
        ]);

        $wa = WhatsappConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'device_id' => 'wa_dev_auto',
            'display_name' => 'WA CS Auto',
            'phone' => '62812345678',
            'status' => 'connected',
            'connected_at' => now(),
        ]);

        $agent = Agent::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'name' => 'CS Seragam AI',
            'is_active' => true,
            'instructions' => 'Jawab ramah dan singkat.',
            'wa_connection_ids' => [$wa->id],
        ]);

        Http::fake([
            'https://aiograpi.nams.my.id/api/webhook/status*' => Http::response([
                'ok' => true,
                'sessions' => [
                    'ig_auto_acc' => [
                        'config' => [
                            'realtime' => ['enabled' => false],
                            'followers' => ['enabled' => false],
                        ],
                    ],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/webhook/followers/start' => Http::response(['ok' => true, 'message' => 'Followers watcher started'], 200),
            'https://aiograpi.nams.my.id/api/webhook/realtime/start' => Http::response(['ok' => true, 'message' => 'Realtime started'], 200),
            'https://aiograpi.nams.my.id/api/webhook/followers/stop' => Http::response(['ok' => true, 'message' => 'Followers watcher stopped'], 200),
        ]);

        // 1. Sidebar has Automation under Interaksi, card preset layout + static 2-col modal with Account Picker & Live Preview
        $this->get('/automations')
            ->assertOk()
            ->assertSeeInOrder([
                'id="sidebar-publikasi-group"',
                'id="sidebar-interaksi-group"',
                'id="btn-interaksi-toggle"',
                'aria-expanded="true"',
                'id="interaksi-submenu"',
            ], false)
            ->assertSee('Automations')
            ->assertSee('Instagram (Aiograpi)')
            ->assertSee('WhatsApp (GOWA)')
            ->assertDontSee('Riwayat Log (', false)
            ->assertDontSee('Log Warm-Up &amp; Aktivitas', false)
            ->assertDontSee('Campaign Broadcast DM &rarr;', false)
            ->assertDontSee('data-auto-platform="dm_automation"', false)
            ->assertSee('Balas semua DM dengan AI')
            ->assertSee('Sambut follower baru (Auto DM)')
            ->assertSee('Balas otomatis DM dengan kata kunci')
            ->assertSee('Kelola Campaign DM Automation')
            ->assertSee(route('dm.index'), false)
            ->assertSee('Riset Keyword &amp; Grup Target DM', false)
            ->assertSee('/automations/instagram-grouping', false)
            ->assertSee('@toko_auto')
            ->assertSee('id="ig-automation-modal"', false)
            ->assertSee('data-backdrop="static"', false)
            ->assertSee('id="ig-auto-account-picker"', false)
            ->assertSee('id="btn-ig-account-picker"', false)
            ->assertSee('id="auto-preview-body"', false)
            ->assertSee('id="ig-picker-search"', false)
            ->assertSee('WA CS Auto')
            ->assertSee('CS Seragam AI');

        $this->get('/automations/dm')
            ->assertOk()
            ->assertSee('Automation DM Instagram')
            ->assertSee('+ Buat Campaign DM');

        // 2. Enable Auto DM Follower Baru (opt-in calls /api/webhook/followers/start)
        $this->postJson('/api/automations/instagram/rules', [
            'instagram_connection_id' => $ig->id,
            'type' => IgAutomationRule::TYPE_NEW_FOLLOWER,
            'is_enabled' => true,
            'interval_minutes' => 45,
            'fetch_amount' => 50,
            'seed_existing' => true,
            'skip_already_dmed' => true,
            'message_variants' => ['Halo {{nama}} ({{username}}), makasih sudah follow {{akun}}!'],
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('rule.is_enabled', true);

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/api/webhook/followers/start')
            && $req['session_name'] === 'ig_auto_acc'
            && $req['interval_minutes'] === 45
            && $req['seed_existing'] === true
            && str_ends_with((string) $req['webhook_url'], '/webhooks/aiograpi')
            && ! empty($req['secret']));

        // 3. Enable Auto Respon DM in Agent AI mode (opt-in calls /api/webhook/realtime/start)
        $this->postJson('/api/automations/instagram/rules', [
            'instagram_connection_id' => $ig->id,
            'type' => IgAutomationRule::TYPE_AUTO_REPLY_DM,
            'is_enabled' => true,
            'reply_mode' => 'agent',
            'agent_id' => $agent->id,
            'keyword_filters' => ['harga', 'katalog'],
            'ignore_self' => true,
            'cooldown_minutes' => 15,
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('rule.is_enabled', true);

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/api/webhook/realtime/start')
            && $req['session_name'] === 'ig_auto_acc'
            && $req['ignore_self'] === true
            && str_ends_with((string) $req['webhook_url'], '/webhooks/aiograpi'));

        // 4. Stop Auto DM Follower Baru (calls /api/webhook/followers/stop)
        $this->postJson('/api/automations/instagram/rules/stop', [
            'instagram_connection_id' => $ig->id,
            'type' => IgAutomationRule::TYPE_NEW_FOLLOWER,
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('rule.is_enabled', false);

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/api/webhook/followers/stop')
            && $req['session_name'] === 'ig_auto_acc');
    }

    public function test_aiograpi_webhook_handles_new_follower_dm_agent_reply_and_circuit_breaker(): void
    {
        $user = User::factory()->admin()->create();
        $ws = Workspace::query()->create(['id' => 'ws-auto-wh', 'name' => 'WH WS', 'is_default' => true]);

        config([
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_wh_key',
            'services.ai.default_provider' => 'openai',
            'services.ai.openai.base_url' => 'https://llm.example.test/v1',
            'services.ai.openai.api_key' => 'test_ai_key',
            'services.ai.openai.text_model' => 'gpt-4o-mini',
        ]);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_wh_acc',
            'ig_user_id' => '999000',
            'username' => 'toko_wh',
            'display_name' => 'Toko WH',
            'proxy' => 'http://res:pass@103.5.5.5:8080',
            'status' => 'active',
            'connected_at' => now(),
        ]);

        $agent = Agent::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'name' => 'CS DM IG',
            'is_active' => true,
            'instructions' => 'Jawab pertanyaan DM IG dengan ramah.',
        ]);

        $flRule = IgAutomationRule::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'instagram_connection_id' => $ig->id,
            'type' => IgAutomationRule::TYPE_NEW_FOLLOWER,
            'is_enabled' => true,
            'webhook_secret' => 'sec_follow_123',
            'reply_mode' => 'template',
            'message_variants' => ['Halo {{nama}} ({{username}}), salam kenal dari {{akun}}!'],
            'skip_already_dmed' => true,
        ]);

        $rtRule = IgAutomationRule::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'instagram_connection_id' => $ig->id,
            'type' => IgAutomationRule::TYPE_AUTO_REPLY_DM,
            'is_enabled' => true,
            'webhook_secret' => 'sec_dm_456',
            'reply_mode' => 'agent',
            'agent_id' => $agent->id,
            'keyword_filters' => ['harga'],
            'ignore_self' => true,
            'cooldown_minutes' => 0,
        ]);

        Http::fake([
            'https://llm.example.test/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['content' => 'Halo Kak! Harga seragam mulai Rp85.000/pcs ya.'],
                ]],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/direct_send' => Http::sequence()
                ->push(['ok' => true, 'result' => ['id' => 'dm_welcome_1']], 200)
                ->push(['ok' => true, 'result' => ['id' => 'dm_reply_1']], 200)
                ->push(['ok' => false, 'detail' => 'AccountSuspended: challenge_required'], 400),
            'https://aiograpi.nams.my.id/api/webhook/realtime/stop' => Http::response(['ok' => true], 200),
            'https://aiograpi.nams.my.id/api/webhook/followers/stop' => Http::response(['ok' => true], 200),
        ]);

        // 1. Invalid HMAC signature rejected cleanly
        $flPayload = [
            'event' => 'follower.new',
            'session_name' => 'ig_wh_acc',
            'timestamp' => 1735430000,
            'follower' => [
                'pk' => '55443322',
                'username' => 'pelanggan_baru',
                'full_name' => 'Budi Follower',
                'is_private' => false,
            ],
        ];
        $flRaw = json_encode($flPayload);

        $this->call('POST', '/webhooks/aiograpi', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=invalid',
            'HTTP_X_WEBHOOK_EVENT' => 'follower.new',
        ], $flRaw)->assertStatus(401);

        // 2. Valid follower.new sends welcome DM via stored proxy & logs sent
        $flSig = 'sha256='.hash_hmac('sha256', $flRaw, $flRule->webhook_secret);
        $this->call('POST', '/webhooks/aiograpi', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $flSig,
            'HTTP_X_WEBHOOK_EVENT' => 'follower.new',
        ], $flRaw)
            ->assertOk()
            ->assertJsonPath('status', 'sent')
            ->assertJsonPath('reply', 'Halo Budi Follower (@pelanggan_baru), salam kenal dari @toko_wh!');

        // Duplicate follower.new event is skipped because skip_already_dmed=true
        $this->call('POST', '/webhooks/aiograpi', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $flSig,
            'HTTP_X_WEBHOOK_EVENT' => 'follower.new',
        ], $flRaw)
            ->assertOk()
            ->assertJsonPath('status', 'skipped')
            ->assertJsonPath('reason', 'already_dmed');

        // 3. Valid dm.message matching keyword 'harga' triggers Agent AI reply
        $dmPayload = [
            'event' => 'dm.message',
            'session_name' => 'ig_wh_acc',
            'timestamp' => 1735430010,
            'payload' => [
                'item_id' => 'item_dm_1',
                'thread_id' => 'thread_abc',
                'user_id' => '77889900',
                'username' => 'calon_pembeli',
                'full_name' => 'Siti Sekolah',
                'text' => 'Kak mau tanya harga seragam SMA dong',
            ],
        ];
        $dmRaw = json_encode($dmPayload);
        $dmSig = 'sha256='.hash_hmac('sha256', $dmRaw, $rtRule->webhook_secret);

        $this->call('POST', '/webhooks/aiograpi', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $dmSig,
            'HTTP_X_WEBHOOK_EVENT' => 'dm.message',
        ], $dmRaw)
            ->assertOk()
            ->assertJsonPath('status', 'sent')
            ->assertJsonPath('reply', 'Halo Kak! Harga seragam mulai Rp85.000/pcs ya.');

        // 4. Subsequent DM hitting AccountSuspended quarantines connection & stops webhooks immediately
        $dmPayload2 = $dmPayload;
        $dmPayload2['payload']['item_id'] = 'item_dm_2';
        $dmRaw2 = json_encode($dmPayload2);
        $dmSig2 = 'sha256='.hash_hmac('sha256', $dmRaw2, $rtRule->webhook_secret);

        $this->call('POST', '/webhooks/aiograpi', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $dmSig2,
            'HTTP_X_WEBHOOK_EVENT' => 'dm.message',
        ], $dmRaw2)
            ->assertOk()
            ->assertJsonPath('status', 'failed');

        $this->assertSame('expired', $ig->fresh()->status);
        $this->assertFalse((bool) $flRule->fresh()->is_enabled);
        $this->assertFalse((bool) $rtRule->fresh()->is_enabled);
        $this->assertGreaterThanOrEqual(4, IgAutomationLog::query()->count());
    }

    public function test_scroll_like_automation_respects_active_hours_hourly_limit_and_random_delay(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create([
            'id' => 'ws-scroll-1',
            'name' => 'WS Scroll',
            'owner_id' => $user->id,
        ]);
        $this->actingAs($user);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_scroll_key',
        ]);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_scroll_acc',
            'ig_user_id' => '111222333',
            'username' => 'toko_scroll',
            'display_name' => 'Toko Scroll',
            'status' => 'active',
        ]);

        Http::fake([
            'https://aiograpi.nams.my.id/api/webhook/status*' => Http::response(['sessions' => []], 200),
            'https://aiograpi.nams.my.id/api/call/get_timeline_feed' => Http::response([
                'ok' => true,
                'method' => 'get_timeline_feed',
                'result' => [
                    'next_max_id' => 'cursor_page_2',
                    'feed_items' => [
                        [
                            'media_or_ad' => [
                                'id' => 'sponsored_ad_1',
                                'ad_id' => 'ad_999',
                                'user' => ['pk' => '444', 'username' => 'iklan_ig'],
                            ],
                        ],
                        [
                            'media_or_ad' => [
                                'id' => 'already_liked_1',
                                'has_liked' => true,
                                'user' => ['pk' => '555', 'username' => 'teman_lama'],
                            ],
                        ],
                        [
                            'media_or_ad' => [
                                'id' => 'media_valid_123_999',
                                'code' => 'Cxyz123',
                                'has_liked' => false,
                                'caption_text' => 'Seragam sekolah baru ready!',
                                'user' => ['pk' => '888777', 'username' => 'pelanggan_potensial'],
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/media_like' => Http::response([
                'ok' => true,
                'method' => 'media_like',
                'result' => true,
            ], 200),
        ]);

        $this->get('/automations')
            ->assertOk()
            ->assertSee('Scroll Beranda &amp; Auto-Like', false)
            ->assertSee('modal-box-scroll-opts', false)
            ->assertSee('modal-sl-active-enabled', false);

        // Save Scroll & Auto-Like rule: 1/hour cap for easy boundary verification, 08:00-21:00 WIB
        $this->postJson('/api/automations/instagram/rules', [
            'instagram_connection_id' => $ig->id,
            'type' => 'scroll_like',
            'is_enabled' => true,
            'scroll_source' => 'feed',
            'max_likes_per_hour' => 1,
            'max_likes_per_day' => 10,
            'delay_min_seconds' => 180,
            'delay_max_seconds' => 480,
            'active_hours_enabled' => true,
            'active_start_time' => '08:00',
            'active_end_time' => '21:00',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('rule.type', 'scroll_like')
            ->assertJsonPath('rule.is_enabled', true);

        $rule = IgAutomationRule::query()
            ->where('instagram_connection_id', $ig->id)
            ->where('type', IgAutomationRule::TYPE_SCROLL_LIKE)
            ->firstOrFail();

        $this->assertTrue((bool) $rule->active_hours_enabled);
        $this->assertSame('08:00', $rule->active_start_time);
        $this->assertSame('21:00', $rule->active_end_time);

        // 1. Outside active hours (03:00 WIB) -> skipped cleanly without calling Aiograpi
        $nightWib = Carbon::create(2026, 12, 29, 3, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($nightWib);
        $rule->update(['next_run_at' => $nightWib->copy()->utc()->subMinute()]);

        $this->artisan('ig-scroll-like:process')->assertSuccessful();
        $this->assertSame(0, IgAutomationLog::query()->where('event_type', 'scroll.like')->count());
        $this->assertTrue($rule->fresh()->next_run_at->greaterThan($nightWib->copy()->utc()));

        // 2. Inside active hours (10:15 WIB) -> scrolls feed, skips ad & already_liked, likes eligible post
        $dayWib = Carbon::create(2026, 12, 29, 10, 15, 0, 'Asia/Jakarta');
        Carbon::setTestNow($dayWib);
        $rule->update(['next_run_at' => $dayWib->copy()->utc()->subSecond()]);

        $this->artisan('ig-scroll-like:process')->assertSuccessful();

        $this->assertDatabaseHas('ig_automation_logs', [
            'rule_id' => $rule->id,
            'instagram_connection_id' => $ig->id,
            'event_type' => 'scroll.like',
            'external_item_id' => 'media_valid_123_999',
            'actor_username' => 'pelanggan_potensial',
            'status' => 'sent',
        ]);

        Http::assertSent(fn ($req) => $req->url() === 'https://aiograpi.nams.my.id/api/call/media_like'
            && data_get($req->data(), 'kwargs.media_id') === 'media_valid_123_999');

        $rule->refresh();
        $this->assertSame('cursor_page_2', $rule->scroll_cursor);
        $diffSec = $dayWib->copy()->utc()->diffInSeconds($rule->next_run_at);
        $this->assertGreaterThanOrEqual(180, $diffSec);
        $this->assertLessThanOrEqual(480, $diffSec);

        // 3. Hourly cap (max_likes_per_hour = 1 already reached at 10:15 WIB) -> skips calling Aiograpi at 10:25 WIB
        $tenLater = $dayWib->copy()->addMinutes(10);
        Carbon::setTestNow($tenLater);
        $rule->update(['next_run_at' => $tenLater->copy()->utc()->subSecond()]);

        $this->artisan('ig-scroll-like:process')->assertSuccessful();
        $this->assertSame(1, IgAutomationLog::query()->where('event_type', 'scroll.like')->count());
        $this->assertTrue($rule->fresh()->next_run_at->greaterThan($dayWib->copy()->utc()->addHour()->subSecond()));

        Carbon::setTestNow();
    }
}
