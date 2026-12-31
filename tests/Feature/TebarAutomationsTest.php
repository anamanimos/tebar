<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AiProvider;
use App\Models\IgAutomationLog;
use App\Models\IgAutomationRule;
use App\Models\IgDmTargetGroup;
use App\Models\IgDmTargetGroupItem;
use App\Models\InstagramConnection;
use App\Models\User;
use App\Models\WhatsappConnection;
use App\Models\Workspace;
use App\Models\WorkspaceBusinessProfile;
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
            ->assertSee('id="auto-active-total-counter"', false)
            ->assertSee('<strong>1</strong> aksi aktif', false)
            ->assertDontSee('Riwayat Log (', false)
            ->assertDontSee('Riwayat Eksekusi Instagram', false)
            ->assertDontSee('id="ig-auto-logs-section"', false)
            ->assertDontSee('Log Warm-Up &amp; Aktivitas', false)
            ->assertDontSee('Campaign Broadcast DM &rarr;', false)
            ->assertDontSee('data-auto-platform="dm_automation"', false)
            ->assertDontSee('Scroll Beranda &amp; Auto-Like', false)
            ->assertDontSee('Scroll Explore / Reels / Hashtag &amp; Like', false)
            ->assertSee('<span>Auto-Like</span>', false)
            ->assertSee('<span>Auto-Follow</span>', false)
            ->assertSee('data-preset="scroll_like"', false)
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
            ->assertSee('+ Buat Campaign DM')
            ->assertDontSee('class="dm-subnav-link ">Grup Target</a>', false);

        $this->get('/automations/instagram-grouping')
            ->assertOk()
            ->assertSee('Instagram Grouping — Grup Target')
            ->assertDontSee('class="dm-subnav"', false);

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

        // Counter reflects 1 active IG rule (auto_reply_dm) + 1 active WA agent = 2 total active actions
        $this->get('/automations')
            ->assertOk()
            ->assertSee('<strong>2</strong> aksi aktif', false)
            ->assertSee('1 akun &middot; 1 aktif', false);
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

        $this->assertSame('suspended', $ig->fresh()->status);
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
            ->assertSee('<span>Auto-Like</span>', false)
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

    public function test_workspace_business_profile_ai_advisor_auto_growth_and_group_ai_filter(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-growth-ai', 'owner_id' => $user->id, 'name' => 'Seragam Malang', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_growth_key',
        ]);

        AiProvider::query()->create([
            'user_id' => $user->id,
            'name' => 'OpenAI Test',
            'preset_key' => 'openai',
            'driver' => 'openai',
            'base_url' => 'https://mock-ai.test/v1',
            'api_key' => 'sk-test-ai',
            'text_model' => 'gpt-4o-mini',
            'supports_text' => true,
            'is_active' => true,
            'is_default' => true,
            'priority' => 1,
        ]);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_growth_1',
            'ig_user_id' => '777',
            'username' => 'seragammalang',
            'display_name' => 'Seragam Malang',
            'status' => 'active',
            'connected_at' => now(),
        ]);

        Http::fake([
            'https://mock-ai.test/v1/chat/completions' => Http::sequence()
                // 1. Workspace business profile AI keyword suggestion response
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'summary' => 'Fokus ke akun sekolah & panitia event; tolak sesama konveksi.',
                                'ai_filter_prompt' => 'Cocok jika sekolah, OSIS, HRD, atau perusahaan. Tolak sesama konveksi/vendor.',
                                'blacklist_keywords' => ['konveksi', 'penjahit', 'slot'],
                                'suggestions' => [
                                    [
                                        'keyword' => 'osismalang',
                                        'source' => 'hashtag_recent',
                                        'recommended_action' => 'follow_and_like',
                                        'rationale' => 'Sekolah aktif sering mengadakan acara dan butuh seragam.',
                                    ],
                                ],
                            ]),
                        ],
                    ]],
                ], 200)
                // 2. Auto-growth AI batch scoring response (smamaju_1 relevant, vendor_kain_2 rejected)
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'results' => [
                                    ['id' => '8801', 'relevant' => true, 'score' => 92, 'reason' => 'Akun resmi OSIS SMA potensial'],
                                    ['id' => '8802', 'relevant' => false, 'score' => 15, 'reason' => 'Akun penjahit kompetitor'],
                                ],
                            ]),
                        ],
                    ]],
                ], 200)
                // 3. Manual Group AI Filter test response
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'results' => [
                                    ['id' => '9901', 'relevant' => true, 'score' => 88, 'reason' => 'HRD pabrik potensial butuh seragam'],
                                ],
                            ]),
                        ],
                    ]],
                ], 200),
            'https://aiograpi.nams.my.id/api/call/hashtag_medias_recent' => Http::response([
                'ok' => true,
                'result' => [
                    [
                        'id' => 'm_8801',
                        'caption_text' => 'Kegiatan OSIS SMA Maju Malang',
                        'user' => ['pk' => '8801', 'username' => 'smamaju_1', 'full_name' => 'OSIS SMA Maju', 'is_private' => false],
                    ],
                    [
                        'id' => 'm_8802',
                        'caption_text' => 'Terima order jahit murah',
                        'user' => ['pk' => '8802', 'username' => 'penjahit_lain', 'full_name' => 'Penjahit Kain', 'is_private' => false],
                    ],
                    [
                        'id' => 'm_8803',
                        'caption_text' => 'Promo konveksi seragam murah meriah',
                        'user' => ['pk' => '8803', 'username' => 'konveksi_kompetitor', 'full_name' => 'Konveksi Kompetitor', 'is_private' => false],
                    ],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/user_medias' => Http::response([
                'ok' => true,
                'result' => [
                    ['id' => 'post_8801_a', 'has_liked' => false],
                    ['id' => 'post_8801_b', 'has_liked' => false],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/media_like' => Http::response(['ok' => true, 'result' => true], 200),
            'https://aiograpi.nams.my.id/api/call/user_follow' => Http::response(['ok' => true, 'result' => true], 200),
        ]);

        // 1. Save Workspace Business Profile + generate AI keyword suggestions
        $this->postJson('/api/automations/workspace-profile', [
            'business_name' => 'Seragam Malang',
            'industry' => 'Konveksi Seragam',
            'business_description' => 'Produksi seragam sekolah, wearpack, dan seragam kerja custom.',
            'ideal_audience' => 'Sekolah, OSIS, HRD perusahaan, panitia event',
            'avoid_audience' => 'Sesama konveksi, toko kain, reseller',
            'target_locations' => 'Malang, Jawa Timur',
            'generate_ai' => true,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('ai_suggestion.suggestions.0.keyword', 'osismalang');

        $this->assertDatabaseHas('workspace_business_profiles', [
            'workspace_id' => $ws->id,
            'business_name' => 'Seragam Malang',
        ]);

        // 2. Enable AI Auto-Follow & Auto-Like rule -> auto-creates Target Group
        Carbon::setTestNow(Carbon::create(2026, 12, 31, 10, 0, 0, 'Asia/Jakarta')->utc());
        $saveRes = $this->postJson('/api/automations/instagram/rules', [
            'instagram_connection_id' => $ig->id,
            'type' => 'auto_growth',
            'is_enabled' => true,
            'growth_actions' => ['follow' => true, 'like' => true],
            'discovery_sources' => [['keyword' => 'osismalang', 'source' => 'hashtag_recent']],
            'auto_create_group' => true,
            'ai_filter_enabled' => true,
            'ai_min_score' => 70,
            'blacklist_keywords' => ['konveksi'],
            'max_follows_per_hour' => 5,
            'max_follows_per_day' => 25,
            'max_likes_per_hour' => 10,
            'max_likes_per_day' => 60,
            'likes_per_target' => 2,
            'delay_min_seconds' => 180,
            'delay_max_seconds' => 420,
            'active_hours_enabled' => false,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('rule.is_enabled', true);

        $groupId = (int) $saveRes->json('rule.target_group_id');
        $this->assertGreaterThan(0, $groupId);

        // 3. Process ig-growth:process -> discovers, rejects blacklist/low-score, saves smamaju_1 to group, likes & follows
        $this->artisan('ig-growth:process')->assertSuccessful();

        $this->assertDatabaseHas('ig_dm_target_group_items', [
            'group_id' => $groupId,
            'ig_user_id' => '8801',
            'username' => 'smamaju_1',
            'ai_score' => 92,
            'ai_relevant' => 1,
            'engagement_status' => 'followed_liked',
        ]);
        $this->assertDatabaseMissing('ig_dm_target_group_items', [
            'group_id' => $groupId,
            'ig_user_id' => '8802',
        ]);
        $this->assertDatabaseMissing('ig_dm_target_group_items', [
            'group_id' => $groupId,
            'ig_user_id' => '8803',
        ]);
        $this->assertDatabaseHas('ig_automation_logs', [
            'instagram_connection_id' => $ig->id,
            'event_type' => 'growth.follow',
            'actor_ig_user_id' => '8801',
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('ig_automation_logs', [
            'instagram_connection_id' => $ig->id,
            'event_type' => 'growth.like',
            'actor_ig_user_id' => '8801',
            'status' => 'sent',
        ]);

        // 4. Filter AI directly on an existing Target Group in /automations/instagram-grouping/{group}
        $manualGroup = IgDmTargetGroup::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'search_connection_id' => $ig->id,
            'name' => 'Grup Manual Audit AI',
            'keyword' => 'hrd',
            'search_source' => 'search_users',
        ]);
        $goodItem = IgDmTargetGroupItem::query()->create([
            'group_id' => $manualGroup->id,
            'workspace_id' => $ws->id,
            'ig_user_id' => '9901',
            'username' => 'hrd_pabrik_ok',
            'full_name' => 'HRD Pabrik Malang',
            'is_selected' => true,
        ]);
        $badItem = IgDmTargetGroupItem::query()->create([
            'group_id' => $manualGroup->id,
            'workspace_id' => $ws->id,
            'ig_user_id' => '9902',
            'username' => 'konveksi_murah',
            'full_name' => 'Vendor Konveksi',
            'is_selected' => true,
        ]);

        $this->postJson("/api/dm-automation/targets/groups/{$manualGroup->id}/ai-filter", [
            'criteria' => 'Cari HRD pabrik atau sekolah. Tolak sesama konveksi.',
            'blacklist_keywords' => ['konveksi'],
            'min_score' => 70,
            'uncheck_irrelevant' => true,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('relevant_count', 1)
            ->assertJsonPath('rejected_count', 1);

        $this->assertTrue((bool) $goodItem->fresh()->is_selected);
        $this->assertSame(88, $goodItem->fresh()->ai_score);
        $this->assertFalse((bool) $badItem->fresh()->is_selected);
        $this->assertSame(0, $badItem->fresh()->ai_score);

        Carbon::setTestNow();
    }

    public function test_cloudflare_ai_advisor_sends_high_max_tokens_and_recovers_truncated_json(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-cf-trunc', 'owner_id' => $user->id, 'name' => 'CF Test', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        AiProvider::query()->create([
            'user_id' => $user->id,
            'name' => 'Cloudflare Workers AI',
            'preset_key' => 'cloudflare',
            'driver' => 'cloudflare',
            'account_id' => 'cf-acc-123',
            'api_key' => 'cf-token-xyz',
            'text_model' => '@cf/meta/llama-3.3-70b-instruct-fp8-fast',
            'supports_text' => true,
            'is_active' => true,
            'is_default' => true,
            'priority' => 1,
            'max_tokens' => null,
        ]);

        Http::fake([
            'https://api.cloudflare.com/client/v4/accounts/cf-acc-123/ai/run/@cf/meta/llama-3.3-70b-instruct-fp8-fast' => Http::response([
                'success' => true,
                'result' => [
                    'response' => '{"summary":"Sasar sekolah dan event","ai_filter_prompt":"Akun sekolah","blacklist_keywords":["konveksi"],"suggestions":[{"keyword":"sman malang","source":"search_users","recommended_action":"follow","rationale":"Akun sekolah"},{"keyword":"seragam sekolah","source":"search_users","recommended_action":"follow","rationale":"Kompetitor penjual seragam"},{"keyword":"eventmalang","source":"hashtag_recent","recommended_action":"like","rationale":"Panitia event"},{"keyword":"cut_off","source',
                ],
            ], 200),
        ]);

        $this->postJson('/api/automations/workspace-profile', [
            'business_name' => 'Seragam Malang',
            'industry' => 'Toko dan Konveksi Seragam',
            'business_description' => 'Produksi seragam sekolah dan kantor.',
            'ideal_audience' => 'Sekolah dan panitia event',
            'avoid_audience' => 'Sesama konveksi, toko kain',
            'generate_ai' => true,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('ai_suggestion.summary', 'Sasar sekolah dan event')
            ->assertJsonCount(2, 'ai_suggestion.suggestions')
            ->assertJsonPath('ai_suggestion.suggestions.0.keyword', 'sman malang')
            ->assertJsonPath('ai_suggestion.suggestions.1.keyword', 'eventmalang');

        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.cloudflare.com')
            && (int) ($req['max_tokens'] ?? 0) >= 1800);
    }

    public function test_scroll_like_empty_feed_triggers_session_check_and_quarantines_suspended_account(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-susp-sl', 'owner_id' => $user->id, 'name' => 'WS Suspend', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_susp_key',
        ]);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_arema_test',
            'ig_user_id' => '444555666',
            'username' => 'arema_style',
            'display_name' => 'Arema Style',
            'status' => 'active',
            'connected_at' => now(),
        ]);

        $rule = IgAutomationRule::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'instagram_connection_id' => $ig->id,
            'type' => IgAutomationRule::TYPE_SCROLL_LIKE,
            'is_enabled' => true,
            'webhook_secret' => 'whsec_test_susp',
            'scroll_source' => 'explore',
            'active_hours_enabled' => false,
            'max_likes_per_hour' => 10,
            'max_likes_per_day' => 60,
            'delay_min_seconds' => 180,
            'delay_max_seconds' => 480,
            'next_run_at' => now()->subMinute(),
        ]);

        $ig2 = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_healthy_test',
            'ig_user_id' => '777888999',
            'username' => 'akun_sehat',
            'display_name' => 'Akun Sehat',
            'status' => 'active',
            'connected_at' => now(),
        ]);

        Http::fake([
            'https://aiograpi.nams.my.id/api/call/explore_reels' => Http::response([
                'ok' => true,
                'method' => 'explore_reels',
                'result' => [],
            ], 200),
            'https://aiograpi.nams.my.id/api/session/check*ig_arema_test*' => Http::response([
                'ok' => false,
                'valid' => false,
                'relogin_required' => false,
                'challenge_required' => false,
                'suspended' => true,
                'error_type' => 'AccountSuspended',
                'detail' => 'AccountSuspended: challenge_required',
            ], 200),
            'https://aiograpi.nams.my.id/api/session/check*ig_healthy_test*' => Http::response([
                'ok' => true,
                'valid' => true,
                'relogin_required' => false,
                'challenge_required' => false,
                'suspended' => false,
                'user_id' => '777888999',
                'username' => 'akun_sehat',
            ], 200),
            'https://aiograpi.nams.my.id/api/webhook/realtime/stop' => Http::response(['ok' => true], 200),
            'https://aiograpi.nams.my.id/api/webhook/followers/stop' => Http::response(['ok' => true], 200),
        ]);

        // 1. Scroll & Auto-Like hits empty result -> probes /api/session/check -> immediately quarantines arema_style & disables rule
        $this->artisan('ig-scroll-like:process')->assertSuccessful();

        $ig->refresh();
        $rule->refresh();
        $this->assertSame('suspended', $ig->status);
        $this->assertNotNull($ig->cooldown_until);
        $this->assertFalse((bool) $rule->is_enabled);
        $this->assertStringContainsString('AccountSuspended', (string) $ig->last_error);

        $this->assertDatabaseHas('ig_automation_logs', [
            'instagram_connection_id' => $ig->id,
            'event_type' => 'session.issue',
            'status' => 'failed',
        ]);

        // 2. /akun displays red danger badge + hover detail attribute (without inline text clutter)
        $this->get('/akun')
            ->assertOk()
            ->assertSee('Dibatasi (Aiograpi)')
            ->assertSee('badge-status danger has-detail', false)
            ->assertSee('data-status-detail="', false);

        $this->getJson('/api/accounts')
            ->assertOk()
            ->assertJsonFragment([
                'username' => '@arema_style',
                'status_label' => 'Dibatasi (Aiograpi)',
                'badge_class' => 'danger',
            ]);

        // 3. Re-activate momentarily and verify scheduled ig-sessions:check-health also detects & quarantines suspended accounts
        $ig->update(['status' => 'active', 'cooldown_until' => null, 'last_error' => null]);
        $this->artisan('ig-sessions:check-health')->assertSuccessful();
        $this->assertSame('suspended', $ig->fresh()->status);
        $this->assertSame('active', $ig2->fresh()->status);
    }

    public function test_randomized_hourly_and_daily_like_caps_are_persisted_and_enforced(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-rand-like', 'owner_id' => $user->id, 'name' => 'WS Random Like', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_rand_key',
        ]);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_rand_like_test',
            'ig_user_id' => '555666777',
            'username' => 'toko_rand_like',
            'display_name' => 'Toko Rand Like',
            'status' => 'active',
            'connected_at' => now(),
        ]);

        // 1. Save auto_growth rule with min/max hourly & daily like ranges
        $grRes = $this->postJson('/api/automations/instagram/rules', [
            'instagram_connection_id' => $ig->id,
            'type' => 'auto_growth',
            'is_enabled' => true,
            'growth_actions' => ['follow' => true, 'like' => true],
            'discovery_sources' => [['keyword' => 'osismalang', 'source' => 'hashtag_recent']],
            'auto_create_group' => false,
            'ai_filter_enabled' => false,
            'blacklist_keywords' => [],
            'max_follows_per_hour' => 5,
            'max_follows_per_day' => 25,
            'min_likes_per_hour' => 3,
            'max_likes_per_hour' => 9,
            'min_likes_per_day' => 20,
            'max_likes_per_day' => 50,
            'likes_per_target' => 2,
            'delay_min_seconds' => 180,
            'delay_max_seconds' => 420,
            'active_hours_enabled' => false,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('rule.min_likes_per_hour', 3)
            ->assertJsonPath('rule.max_likes_per_hour', 9)
            ->assertJsonPath('rule.min_likes_per_day', 20)
            ->assertJsonPath('rule.max_likes_per_day', 50);

        $grRule = IgAutomationRule::query()->findOrFail($grRes->json('rule.id'));

        // 2. Save scroll_like rule with min/max hourly & daily like ranges
        $slRes = $this->postJson('/api/automations/instagram/rules', [
            'instagram_connection_id' => $ig->id,
            'type' => 'scroll_like',
            'is_enabled' => true,
            'scroll_source' => 'feed',
            'min_likes_per_hour' => 2,
            'max_likes_per_hour' => 7,
            'min_likes_per_day' => 15,
            'max_likes_per_day' => 45,
            'delay_min_seconds' => 180,
            'delay_max_seconds' => 420,
            'active_hours_enabled' => false,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('rule.min_likes_per_hour', 2)
            ->assertJsonPath('rule.max_likes_per_hour', 7)
            ->assertJsonPath('rule.min_likes_per_day', 15)
            ->assertJsonPath('rule.max_likes_per_day', 45);

        $slRule = IgAutomationRule::query()->findOrFail($slRes->json('rule.id'));

        // 3. Verify resolveEffectiveLikeCaps draws within [min..max] and persists daily_rate_state for current day/hour
        $service = app(\App\Services\IgAutomationService::class);
        $nowWib = Carbon::create(2026, 12, 31, 14, 15, 0, 'Asia/Jakarta');
        $caps1 = $service->resolveEffectiveLikeCaps($grRule, $nowWib);

        $this->assertGreaterThanOrEqual(3, $caps1['hour_cap']);
        $this->assertLessThanOrEqual(9, $caps1['hour_cap']);
        $this->assertGreaterThanOrEqual(20, $caps1['day_cap']);
        $this->assertLessThanOrEqual(50, $caps1['day_cap']);

        $grRule->refresh();
        $this->assertSame('2026-12-31', $grRule->daily_rate_state['day'] ?? null);
        $this->assertSame($caps1['day_cap'], $grRule->daily_rate_state['day_cap'] ?? null);
        $this->assertSame('2026-12-31 14', $grRule->daily_rate_state['hour'] ?? null);
        $this->assertSame($caps1['hour_cap'], $grRule->daily_rate_state['hour_cap'] ?? null);

        // Same day & hour returns same persisted targets
        $capsSame = $service->resolveEffectiveLikeCaps($grRule, $nowWib->copy()->addMinutes(10));
        $this->assertSame($caps1, $capsSame);

        // 4. Verify processDueScrollLikeRules respects the randomized day_cap below max_likes_per_day (e.g., stops at 16 even though max_likes_per_day = 45)
        Carbon::setTestNow($nowWib->copy()->utc());
        $slRule->update([
            'daily_rate_state' => [
                'day' => '2026-12-31',
                'day_cap' => 16,
                'hour' => '2026-12-31 14',
                'hour_cap' => 5,
            ],
            'next_run_at' => now()->subMinute(),
        ]);

        // Seed 16 sent scroll.like logs today (well below max_likes_per_day=45, right at day_cap=16)
        for ($i = 1; $i <= 16; $i++) {
            \App\Models\IgAutomationLog::query()->create([
                'workspace_id' => $ws->id,
                'instagram_connection_id' => $ig->id,
                'rule_id' => $slRule->id,
                'event_type' => 'scroll.like',
                'status' => 'sent',
                'external_item_id' => 'seed_media_' . $i,
                'executed_at' => now()->subMinutes(10),
            ]);
        }

        Http::fake([
            '*' => Http::response(['ok' => true, 'result' => []], 200),
        ]);

        $this->artisan('ig-scroll-like:process')->assertSuccessful();

        // Must NOT call Aiograpi media_like or feed because today's randomized day_cap (16) is already reached
        Http::assertNothingSent();

        // 5. Verify /automations page renders the new min/max like controls cleanly
        $this->get('/automations')
            ->assertOk()
            ->assertSee('modal-gr-like-hour-min', false)
            ->assertSee('modal-gr-like-day-min', false)
            ->assertSee('modal-sl-min-hour', false)
            ->assertSee('modal-sl-min-day', false);

        Carbon::setTestNow();
    }
}
