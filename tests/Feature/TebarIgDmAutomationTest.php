<?php

namespace Tests\Feature;

use App\Models\IgDmCampaign;
use App\Models\IgDmOptout;
use App\Models\IgDmTarget;
use App\Models\IgDmTargetGroup;
use App\Models\IgDmTargetGroupItem;
use App\Models\InstagramConnection;
use App\Models\User;
use App\Models\WaTemplate;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarIgDmAutomationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_dm_automation_only_allows_active_aiograpi_accounts_and_searches_by_keyword(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-dm-1', 'name' => 'Seragam Malang', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_dm_key',
        ]);

        $activeConn = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_aktif_sender',
            'ig_user_id' => '1000',
            'username' => 'sender_aktif',
            'display_name' => 'Sender Aktif',
            'status' => 'active',
        ]);

        $expiredConn = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_expired',
            'ig_user_id' => '1001',
            'username' => 'sender_expired',
            'display_name' => 'Sender Expired',
            'status' => 'expired',
        ]);

        // Seed previous DM & optout to verify annotation during search
        $oldCamp = IgDmCampaign::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'name' => 'Old',
            'sender_connection_id' => $activeConn->id,
            'status' => 'completed',
        ]);
        IgDmTarget::query()->create([
            'campaign_id' => $oldCamp->id,
            'workspace_id' => $ws->id,
            'sender_connection_id' => $activeConn->id,
            'ig_user_id' => '2002',
            'username' => 'already_dmed_user',
            'is_selected' => true,
            'status' => 'sent',
            'sent_at' => now()->subDays(2),
        ]);
        IgDmOptout::query()->create([
            'workspace_id' => $ws->id,
            'ig_user_id' => '2003',
            'username' => 'opted_out_user',
            'reason' => 'Blacklist',
        ]);

        Http::fake([
            'https://aiograpi.nams.my.id/api/call/search_users' => Http::response([
                'ok' => true,
                'result' => [
                    ['pk' => '2001', 'username' => 'toko_baru_1', 'full_name' => 'Toko Baru 1', 'is_private' => false],
                    ['pk' => '2002', 'username' => 'already_dmed_user', 'full_name' => 'Already DM', 'is_private' => false],
                    ['pk' => '2003', 'username' => 'opted_out_user', 'full_name' => 'Opted Out', 'is_private' => false],
                    ['pk' => '2004', 'username' => 'private_shop', 'full_name' => 'Private Shop', 'is_private' => true],
                ],
            ], 200),
        ]);

        // Dedicated Create Campaign page & Targets page render active Aiograpi account in sender dropdown, NOT expired Aiograpi account
        $this->get('/dm-automation/campaigns/create')
            ->assertOk()
            ->assertSee('<option value="'.$activeConn->id.'"', false)
            ->assertDontSee('<option value="'.$expiredConn->id.'"', false);

        $this->get('/dm-automation/targets')
            ->assertOk()
            ->assertSee('<option value="'.$activeConn->id.'">', false)
            ->assertDontSee('<option value="'.$expiredConn->id.'">', false);

        // Keyword search flags already_sent_before & is_opted_out properly
        $this->postJson('/api/dm-automation/search', [
            'search_connection_id' => $activeConn->id,
            'keyword' => 'konveksi',
            'source' => 'search_users',
        ])->assertOk()
            ->assertJsonPath('count', 4)
            ->assertJsonPath('candidates.0.default_selected', true)
            ->assertJsonPath('candidates.1.already_sent_before', true)
            ->assertJsonPath('candidates.1.default_selected', false)
            ->assertJsonPath('candidates.2.is_opted_out', true)
            ->assertJsonPath('candidates.2.default_selected', false)
            ->assertJsonPath('candidates.3.is_private', true)
            ->assertJsonPath('candidates.3.default_selected', false);

        // Creating campaign with expired or non-Aiograpi sender is blocked
        $this->postJson('/api/dm-automation/campaigns', [
            'name' => 'Invalid Sender',
            'sender_connection_id' => $expiredConn->id,
            'message_variants' => ['Halo'],
            'hourly_limit' => 5,
            'daily_limit' => 20,
            'delay_min_seconds' => 60,
            'delay_max_seconds' => 120,
            'targets' => [
                ['ig_user_id' => '2001', 'username' => 'toko_baru_1', 'is_selected' => true],
            ],
        ])->assertStatus(422);
    }

    public function test_dm_campaign_curates_rolls_template_respects_hourly_limit_and_circuit_breaks(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-dm-2', 'name' => 'Workspace DM', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_dm_key',
        ]);

        $sender = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_sender_2',
            'ig_user_id' => '1002',
            'username' => 'seragam_dm',
            'display_name' => 'Seragam DM',
            'status' => 'active',
        ]);

        $tpl = WaTemplate::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'name' => 'Template Promo IG',
            'variants' => [
                'Halo {{nama}} ({{username}}), info {{keyword}} V1',
                'Permisi {{nama}}, cek katalog {{keyword}} V2',
            ],
            'last_index' => 1,
            'is_active' => true,
        ]);

        // Create campaign with hourly_limit = 1, 2 selected + 1 unselected target
        $createRes = $this->postJson('/api/dm-automation/campaigns', [
            'name' => 'Campaign Limit Test',
            'keyword' => 'seragam',
            'sender_connection_id' => $sender->id,
            'wa_template_id' => $tpl->id,
            'hourly_limit' => 1,
            'daily_limit' => 10,
            'delay_min_seconds' => 60,
            'delay_max_seconds' => 120,
            'start_immediately' => true,
            'targets' => [
                ['ig_user_id' => '3001', 'username' => 'target_satu', 'full_name' => 'Target Satu', 'is_selected' => true],
                ['ig_user_id' => '3002', 'username' => 'target_dua', 'full_name' => 'Target Dua', 'is_selected' => false],
                ['ig_user_id' => '3003', 'username' => 'target_tiga', 'full_name' => 'Target Tiga', 'is_selected' => true],
            ],
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('selected_count', 2);

        $campaignId = (int) $createRes->json('campaign_id');

        Http::fake([
            'https://aiograpi.nams.my.id/api/call/direct_send' => Http::sequence()
                ->push(['ok' => true, 'method' => 'direct_send', 'result' => ['id' => 'msg-1']], 200)
                ->push(['detail' => 'ChallengeRequired: checkpoint needed'], 400),
        ]);

        // 1. Scheduler tick sends first selected target (3001) using Variant 0 and sets random next_run_at >= 60s
        Artisan::call('ig-dm:process');

        $t1 = IgDmTarget::query()->where('ig_user_id', '3001')->firstOrFail();
        $t2 = IgDmTarget::query()->where('ig_user_id', '3002')->firstOrFail();
        $this->assertSame('sent', $t1->status);
        $this->assertSame('Halo Target Satu (@target_satu), info seragam V1', $t1->rendered_message);
        $this->assertSame('skipped', $t2->status);

        $camp = IgDmCampaign::query()->findOrFail($campaignId);
        $this->assertSame('running', $camp->status);
        $this->assertNotNull($camp->next_run_at);

        // 2. Make campaign due immediately: hourly_limit=1 blocks 2nd send and defers next_run_at without calling API
        $camp->update(['next_run_at' => now()->subMinute()]);
        Artisan::call('ig-dm:process');
        $t3 = IgDmTarget::query()->where('ig_user_id', '3003')->firstOrFail();
        $this->assertSame('queued', $t3->status);
        $this->assertStringContainsString('Batas per jam tercapai', (string) $camp->fresh()->pause_reason);

        // 3. Once hourly window clears, ChallengeRequired triggers auto-pause circuit breaker & marks sender expired
        $t1->update(['sent_at' => now()->subMinutes(65)]);
        $camp->refresh()->update(['next_run_at' => now()->subMinute()]);
        Artisan::call('ig-dm:process');

        $this->assertSame('failed', $t3->fresh()->status);
        $this->assertSame('error_paused', $camp->fresh()->status);
        $this->assertSame('expired', $sender->fresh()->status);

        // Stats & CSV endpoints expose DM data accurately
        $this->getJson('/api/dm-automation/stats')
            ->assertOk()
            ->assertJsonPath('summary.total_sent', 1)
            ->assertJsonPath('summary.failed', 1)
            ->assertJsonPath('summary.success_rate', 50);

        $csvRes = $this->get('/dm-automation/export');
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
    }

    public function test_target_groups_separate_pages_and_campaign_progress_detail(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-dm-pages', 'name' => 'Grup Pages WS', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        $sender = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_pages_sender',
            'ig_user_id' => '7001',
            'username' => 'pages_sender',
            'display_name' => 'Pages Sender',
            'status' => 'active',
        ]);

        // 1. Save search results into a reusable Target Group
        $groupRes = $this->postJson('/api/dm-automation/targets/groups', [
            'name' => 'Sekolah Malang Batch 1',
            'keyword' => 'sekolah malang',
            'search_source' => 'search_users',
            'search_connection_id' => $sender->id,
            'targets' => [
                ['ig_user_id' => '8001', 'username' => 'sma_satu', 'full_name' => 'SMA Satu', 'is_private' => false],
                ['ig_user_id' => '8002', 'username' => 'smp_dua', 'full_name' => 'SMP Dua', 'is_private' => false],
                ['ig_user_id' => '8003', 'username' => 'smk_tiga', 'full_name' => 'SMK Tiga', 'is_private' => false],
            ],
        ]);

        $groupRes->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('saved_count', 3);

        $groupId = $groupRes->json('group_id');
        $group = IgDmTargetGroup::query()->findOrFail($groupId);
        $this->assertNotEmpty($groupRes->json('detail_url'));

        // Separate Target Groups & Detail pages render 200 with Edit controls, standard filter/search & static research modal
        $this->get('/dm-automation/targets')
            ->assertOk()
            ->assertSee('Sekolah Malang Batch 1')
            ->assertSee('id="dm-group-edit-modal"', false)
            ->assertSee('js-grp-edit', false)
            ->assertSee('id="dm-research-modal"', false)
            ->assertSee('data-backdrop="static"', false)
            ->assertSee('Cek Profil IG')
            ->assertSee('js-check-ig-profile', false)
            ->assertSee('id="search-dm-groups"', false)
            ->assertSee('id="btn-open-filter"', false);

        // Edit group name & keyword via PATCH /api/dm-automation/targets/groups/{group}
        $this->patchJson("/api/dm-automation/targets/groups/{$group->id}", [
            'name' => 'Sekolah Malang Raya Updated',
            'keyword' => 'sma malang raya',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('group.name', 'Sekolah Malang Raya Updated')
            ->assertJsonPath('group.keyword', 'sma malang raya');

        $this->assertDatabaseHas('ig_dm_target_groups', [
            'id' => $group->id,
            'name' => 'Sekolah Malang Raya Updated',
            'keyword' => 'sma malang raya',
        ]);

        $this->get('/dm-automation/targets/' . $group->id)
            ->assertOk()
            ->assertSee('Sekolah Malang Raya Updated')
            ->assertSee('btn-group-edit-meta', false)
            ->assertSee('sma_satu')
            ->assertSee('smp_dua')
            ->assertSee('id="dm-research-modal"', false)
            ->assertSee('id="search-dm-group-items"', false);

        // 2. Curate items inside the Target Group (deselect 8002, delete 8003)
        $item2 = IgDmTargetGroupItem::query()->where('group_id', $group->id)->where('ig_user_id', '8002')->firstOrFail();
        $item3 = IgDmTargetGroupItem::query()->where('group_id', $group->id)->where('ig_user_id', '8003')->firstOrFail();

        $this->patchJson("/api/dm-automation/targets/groups/{$group->id}/items/{$item2->id}", [
            'is_selected' => false,
        ])->assertOk();
        $this->assertFalse((bool) $item2->fresh()->is_selected);

        $this->deleteJson("/api/dm-automation/targets/groups/{$group->id}/items/{$item3->id}")
            ->assertOk();
        $this->assertNull(IgDmTargetGroupItem::query()->find($item3->id));

        // 3. Create Campaign directly from target_group_id (no inline targets)
        $campRes = $this->postJson('/api/dm-automation/campaigns', [
            'name' => 'Promo Seragam SMA',
            'target_group_id' => $group->id,
            'sender_connection_id' => $sender->id,
            'hourly_limit' => 5,
            'daily_limit' => 25,
            'delay_min_seconds' => 120,
            'delay_max_seconds' => 240,
            'message_variants' => ['Halo @{{username}}, cek katalog seragam terbaru!'],
            'start_now' => false,
        ]);

        $campRes->assertStatus(201)
            ->assertJsonPath('ok', true);

        $campaignId = $campRes->json('campaign_id');
        $campaign = IgDmCampaign::query()->findOrFail($campaignId);
        $this->assertSame($group->id, $campaign->target_group_id);

        // Only the selected item (8001) was copied into campaign targets
        $targets = IgDmTarget::query()->where('campaign_id', $campaign->id)->get();
        $this->assertCount(1, $targets);
        $this->assertSame('sma_satu', $targets->first()->username);

        // 4. Dedicated Create Campaign page, Campaign List, Detail/Progress page, JSON endpoint & Results page
        $this->get('/dm-automation/campaigns/create?group_id=' . $group->id)
            ->assertOk()
            ->assertSee('Buat Campaign DM Instagram')
            ->assertSee('Sekolah Malang Raya Updated')
            ->assertSee('id="dm-camp-name"', false)
            ->assertSee('id="dm-camp-group"', false);

        $this->get('/dm-automation')
            ->assertOk()
            ->assertSee('Promo Seragam SMA')
            ->assertSee('Sekolah Malang Raya Updated')
            ->assertSee('/automations/dm/campaigns/create', false)
            ->assertSee('id="search-dm-campaigns"', false)
            ->assertSee('id="btn-open-filter"', false);

        $this->get('/dm-automation/campaigns/' . $campaign->id)
            ->assertOk()
            ->assertSee('Promo Seragam SMA')
            ->assertSee('sma_satu')
            ->assertSee('id="camp-target-search"', false);

        $this->getJson('/api/dm-automation/campaigns/' . $campaign->id)
            ->assertOk()
            ->assertJsonPath('campaign.id', $campaign->id)
            ->assertJsonPath('campaign.target_group_name', 'Sekolah Malang Raya Updated')
            ->assertJsonCount(1, 'targets');

        $this->get('/dm-automation/results')
            ->assertOk()
            ->assertSee('id="dm-res-search"', false);

        // 5. Delete target group cleanly (campaign keeps null target_group_id)
        $this->deleteJson('/api/dm-automation/targets/groups/' . $group->id)
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertNull(IgDmTargetGroup::query()->find($group->id));
        $this->assertNull($campaign->fresh()->target_group_id);
    }

    public function test_avatar_proxy_fetches_instagram_cdn_and_blocks_disallowed_hosts(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        Http::fake([
            'https://scontent-sin6-1.cdninstagram.com/*' => Http::response('FAKEJPEGDATA', 200, ['Content-Type' => 'image/jpeg']),
            'https://evil.example.com/*' => Http::response('SHOULD_NOT_FETCH', 200, ['Content-Type' => 'image/png']),
        ]);

        // Allowed Instagram CDN URL is proxied cleanly with same-origin policy
        $ok = $this->get('/api/dm-automation/avatar?u=' . urlencode('https://scontent-sin6-1.cdninstagram.com/v/t51.2885-19/avatar.jpg') . '&n=sman7malang');
        $ok->assertOk();
        $this->assertSame('FAKEJPEGDATA', $ok->getContent());
        $this->assertStringStartsWith('image/jpeg', (string) $ok->headers->get('Content-Type'));
        $this->assertSame('same-origin', (string) $ok->headers->get('Cross-Origin-Resource-Policy'));

        // Non-Instagram host returns clean SVG initial fallback and never triggers outbound request
        $fallback = $this->get('/api/dm-automation/avatar?u=' . urlencode('https://evil.example.com/internal') . '&n=sman7malang');
        $fallback->assertOk();
        $this->assertStringStartsWith('image/svg+xml', (string) $fallback->headers->get('Content-Type'));
        $this->assertStringContainsString('>S<', $fallback->getContent());

        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'evil.example.com'));
    }

    public function test_ai_variant_generator_endpoint_returns_requested_variants_and_page_renders_ai_modal(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-dm-ai', 'name' => 'AI DM WS', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.ai.default_provider' => 'openai',
            'services.ai.openai.base_url' => 'https://llm.example.test/v1',
            'services.ai.openai.api_key' => 'test_ai_key',
            'services.ai.openai.text_model' => 'gpt-4o-mini',
        ]);

        Http::fake([
            'https://llm.example.test/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => "```json\n[\"Halo Kak {{nama}}, kami vendor seragam sekolah.\", \"Permisi @{{username}}, cek katalog seragam kami yuk.\", \"Hai {{nama}}, butuh seragam {{keyword}} untuk sekolah?\"]\n```",
                    ],
                ]],
            ], 200),
        ]);

        $this->get('/dm-automation/campaigns/create')
            ->assertOk()
            ->assertSee('id="btn-open-ai-dm-modal"', false)
            ->assertSee('id="dm-ai-variants-modal"', false)
            ->assertSee('id="ai-dm-prompt"', false)
            ->assertSee('id="ai-dm-count"', false);

        $res = $this->postJson('/api/dm-automation/ai-variants', [
            'prompt' => 'Penawaran konveksi seragam sekolah ramah dan singkat',
            'count' => 3,
            'keyword' => 'SMA Malang',
        ]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('count', 3)
            ->assertJsonCount(3, 'variants')
            ->assertJsonPath('variants.0', 'Halo Kak {{nama}}, kami vendor seragam sekolah.');
    }

    public function test_optional_follow_before_dm_follows_target_then_sends_dm(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-dm-follow', 'name' => 'Follow WS', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_follow_key',
        ]);

        $sender = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_follow_sender',
            'ig_user_id' => '9001',
            'username' => 'follow_sender',
            'display_name' => 'Follow Sender',
            'status' => 'active',
        ]);

        $this->get('/dm-automation/campaigns/create')
            ->assertOk()
            ->assertSee('id="dm-camp-follow-before"', false)
            ->assertSee('id="dm-camp-follow-delay"', false);

        Http::fake([
            'https://aiograpi.nams.my.id/api/call/user_follow' => Http::response(['ok' => true, 'result' => true], 200),
            'https://aiograpi.nams.my.id/api/call/direct_send' => Http::response(['ok' => true, 'result' => ['id' => 'dm_follow_1']], 200),
        ]);

        $campRes = $this->postJson('/api/dm-automation/campaigns', [
            'name' => 'Campaign With Optional Follow',
            'sender_connection_id' => $sender->id,
            'hourly_limit' => 5,
            'daily_limit' => 20,
            'delay_min_seconds' => 60,
            'delay_max_seconds' => 120,
            'follow_before_dm' => true,
            'follow_delay_seconds' => 0,
            'message_variants' => ['Halo @{{username}}, salam kenal!'],
            'start_now' => false,
            'targets' => [
                ['ig_user_id' => '9501', 'username' => 'prospek_follow', 'full_name' => 'Prospek Follow', 'is_selected' => true],
            ],
        ])->assertStatus(201);

        $campaignId = $campRes->json('campaign_id');

        $this->postJson("/api/dm-automation/campaigns/{$campaignId}/status", ['action' => 'run_now'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $target = IgDmTarget::query()->where('campaign_id', $campaignId)->firstOrFail();
        $this->assertSame('sent', $target->status);
        $this->assertSame('followed', $target->follow_status);
        $this->assertNotNull($target->followed_at);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/api/call/user_follow') && data_get($req->data(), 'kwargs.user_id') === '9501');
        Http::assertSent(fn ($req) => str_contains($req->url(), '/api/call/direct_send'));

        $this->getJson("/api/dm-automation/campaigns/{$campaignId}")
            ->assertOk()
            ->assertJsonPath('campaign.follow_before_dm', true)
            ->assertJsonPath('targets.0.follow_status', 'followed');
    }

    public function test_manual_send_and_manual_mark_sent_per_target_on_campaign_detail(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-dm-manual', 'name' => 'Manual DM WS', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_manual_key',
        ]);

        $sender = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_manual_sender',
            'ig_user_id' => '9800',
            'username' => 'manual_sender',
            'display_name' => 'Manual Sender',
            'status' => 'active',
        ]);

        $camp = IgDmCampaign::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'name' => 'Manual Target Actions',
            'keyword' => 'seragam',
            'sender_connection_id' => $sender->id,
            'message_variants' => ['Halo @{{username}}, cek katalog {{keyword}}!'],
            'status' => 'draft',
        ]);

        $tSend = IgDmTarget::query()->create([
            'campaign_id' => $camp->id,
            'workspace_id' => $ws->id,
            'sender_connection_id' => $sender->id,
            'ig_user_id' => '9901',
            'username' => 'target_kirim_manual',
            'full_name' => 'Target Satu',
            'is_selected' => true,
            'status' => 'pending',
        ]);

        $tMark = IgDmTarget::query()->create([
            'campaign_id' => $camp->id,
            'workspace_id' => $ws->id,
            'sender_connection_id' => $sender->id,
            'ig_user_id' => '9902',
            'username' => 'target_tandai_manual',
            'full_name' => 'Target Dua',
            'is_selected' => true,
            'status' => 'pending',
        ]);

        // Detail page renders manual action modal, IG profile link helper & suggested_message
        $this->get("/dm-automation/campaigns/{$camp->id}")
            ->assertOk()
            ->assertSee('id="camp-manual-dm-modal"', false)
            ->assertSee('id="manual-dm-ig-url"', false)
            ->assertSee('id="manual-dm-open-ig"', false)
            ->assertSee('id="btn-copy-and-open-ig"', false)
            ->assertSee('Halo @target_kirim_manual, cek katalog seragam!');

        Http::fake([
            'https://aiograpi.nams.my.id/api/call/user_follow' => Http::response(['ok' => true, 'result' => true], 200),
            'https://aiograpi.nams.my.id/api/call/direct_send' => Http::response(['ok' => true, 'result' => ['id' => 'dm_manual_1']], 200),
        ]);

        // 1. Send manual DM directly to target 1 with custom message + follow
        $this->postJson("/api/dm-automation/campaigns/{$camp->id}/targets/{$tSend->id}/send", [
            'message' => 'Halo khusus Kak @{{username}}, penawaran manual!',
            'follow_before_dm' => true,
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertSame('sent', $tSend->fresh()->status);
        $this->assertSame('followed', $tSend->fresh()->follow_status);
        $this->assertSame('Halo khusus Kak @target_kirim_manual, penawaran manual!', $tSend->fresh()->rendered_message);
        $this->assertSame('draft', $camp->fresh()->status);

        // 2. Mark target 2 as sent manually (outside Aiograpi) -> auto-completes campaign!
        $this->postJson("/api/dm-automation/campaigns/{$camp->id}/targets/{$tMark->id}/mark-sent", [
            'message' => 'Sudah dikirim manual via aplikasi IG HP',
            'mark_followed' => true,
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertSame('sent', $tMark->fresh()->status);
        $this->assertSame('followed', $tMark->fresh()->follow_status);
        $this->assertSame('Sudah dikirim manual via aplikasi IG HP', $tMark->fresh()->rendered_message);
        $this->assertSame('completed', $camp->fresh()->status);

        Http::assertSentCount(2);
    }

    public function test_account_suspended_quarantines_sender_pauses_all_running_campaigns_and_reuses_proxy(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-dm-guard', 'name' => 'Guard WS', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_dm_key',
        ]);

        $sender = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_guard_sender',
            'username' => 'guard_sender',
            'ig_user_id' => '9090',
            'proxy' => 'http://resuser:respass@103.55.10.2:8080',
            'status' => 'active',
            'connected_at' => now(),
        ]);

        // 1. Update proxy via dedicated endpoint
        $this->patchJson("/api/instagram/{$sender->id}/proxy", [
            'proxy' => 'http://newuser:newpass@103.55.10.99:9090',
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('has_proxy', true);

        $this->assertSame('http://newuser:newpass@103.55.10.99:9090', $sender->fresh()->proxy);

        // Two running campaigns sharing the same sender
        $camp1 = IgDmCampaign::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'sender_connection_id' => $sender->id,
            'name' => 'Campaign Satu',
            'status' => 'running',
            'hourly_limit' => 5,
            'daily_limit' => 20,
            'delay_min_seconds' => 120,
            'delay_max_seconds' => 240,
            'message_variants' => ['Halo @{{username}}'],
            'next_run_at' => now()->subMinute(),
        ]);
        $camp2 = IgDmCampaign::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'sender_connection_id' => $sender->id,
            'name' => 'Campaign Dua Sibling',
            'status' => 'running',
            'hourly_limit' => 5,
            'daily_limit' => 20,
            'delay_min_seconds' => 120,
            'delay_max_seconds' => 240,
            'message_variants' => ['Permisi @{{username}}'],
            'next_run_at' => now()->addMinutes(5),
        ]);

        IgDmTarget::query()->create([
            'campaign_id' => $camp1->id,
            'workspace_id' => $ws->id,
            'sender_connection_id' => $sender->id,
            'ig_user_id' => '77701',
            'username' => 'prospek_guard',
            'is_selected' => true,
            'status' => 'pending',
        ]);

        // Mock Aiograpi returning AccountSuspended: challenge_required
        Http::fake([
            'https://aiograpi.nams.my.id/api/call/direct_send' => Http::response([
                'ok' => false,
                'detail' => 'AccountSuspended: challenge_required',
            ], 200),
        ]);

        $res = app(\App\Services\IgDmAutomationService::class)->processSingleStep($camp1->fresh(), true);

        $this->assertSame('error_paused', $res['status']);
        $this->assertTrue($res['paused']);

        // Verify stored residential/mobile proxy was sent consistently on Aiograpi call
        Http::assertSent(function ($req) {
            return str_contains($req->url(), '/api/call/direct_send')
                && ($req['proxy'] ?? null) === 'http://newuser:newpass@103.55.10.99:9090';
        });

        // Sender is quarantined & expired, and BOTH running campaigns sharing that sender are halted immediately
        $freshSender = $sender->fresh();
        $this->assertSame('expired', $freshSender->status);
        $this->assertStringContainsString('AccountSuspended', (string) $freshSender->suspended_reason);
        $this->assertNotNull($freshSender->cooldown_until);
        $this->assertTrue($freshSender->cooldown_until->isFuture());

        $this->assertSame('error_paused', $camp1->fresh()->status);
        $this->assertSame('error_paused', $camp2->fresh()->status);
        $this->assertNull($camp2->fresh()->next_run_at);

        // Quarantined sender cannot be used to start/run another campaign
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('dikarantina otomatis');
        app(\App\Services\IgDmAutomationService::class)->requireEligibleSender($sender->id, $user, $ws->id);
    }

    public function test_chrome_extension_token_zip_bulk_add_and_lazy_ig_id_resolution(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-ext-1', 'name' => 'Ext WS', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_ext_key',
        ]);

        // 1. Targets page renders Extension button & modal, and ZIP download returns a valid archive
        $this->get('/dm-automation/targets')
            ->assertOk()
            ->assertSee('id="btn-open-dm-extension-modal"', false)
            ->assertSee('id="dm-extension-modal"', false);

        $zipRes = $this->get('/dm-automation/extension/download');
        $zipRes->assertOk();
        $this->assertStringContainsString('application/zip', (string) $zipRes->headers->get('Content-Type'));

        // 2. Create & list extension tokens
        $tokRes = $this->postJson('/api/dm-automation/extension/tokens', [
            'name' => 'Chrome Kantor',
        ])->assertStatus(201)->assertJsonPath('ok', true);

        $plainToken = (string) $tokRes->json('token');
        $tokenId = (int) $tokRes->json('record.id');
        $this->assertStringStartsWith('tbr_ext_', $plainToken);

        $this->getJson('/api/dm-automation/extension/tokens')
            ->assertOk()
            ->assertJsonCount(1, 'tokens')
            ->assertJsonPath('tokens.0.name', 'Chrome Kantor');

        // 3. Switch to unauthenticated HTTP client simulating Chrome Extension using Bearer token
        auth()->logout();
        $this->getJson('/api/ext/dm/context')->assertStatus(401);

        $this->options('/api/ext/dm/targets/add')
            ->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $this->withToken($plainToken)
            ->getJson('/api/ext/dm/context')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('token_name', 'Chrome Kantor')
            ->assertJsonPath('workspaces.0.id', 'ws-ext-1');

        // Create target group via extension
        $grpRes = $this->withToken($plainToken)
            ->postJson('/api/ext/dm/groups', [
                'name' => 'Prospek Dari Chrome',
                'workspace_id' => $ws->id,
                'keyword' => 'chrome_ext',
            ])->assertStatus(201)->assertJsonPath('ok', true);

        $groupId = (int) $grpRes->json('group.id');

        // Single add + Bulk Paste (with duplicate & reserved /explore/ path filtering)
        $addRes = $this->withToken($plainToken)
            ->postJson('/api/ext/dm/targets/add', [
                'group_id' => $groupId,
                'workspace_id' => $ws->id,
                'targets' => [
                    ['username' => '@sekolah_alpha', 'full_name' => 'Sekolah Alpha'],
                ],
                'raw_text' => "https://www.instagram.com/sekolah_beta/\n@sekolah_alpha\nhttps://www.instagram.com/explore/\nvendor_gamma, toko.delta",
            ])->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('added_count', 4)
            ->assertJsonPath('total_in_group', 4);

        $alphaItem = IgDmTargetGroupItem::query()->where('group_id', $groupId)->where('username', 'sekolah_alpha')->firstOrFail();
        $this->assertSame('pending:sekolah_alpha', $alphaItem->ig_user_id);

        // 4. Create DM campaign from the extension group & verify lazy user_info_by_username resolution before direct_send
        $this->actingAs($user);
        $this->session(['tebar_profile_id' => $ws->id]);

        $sender = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_ext_sender',
            'ig_user_id' => '6001',
            'username' => 'sender_ext',
            'display_name' => 'Sender Ext',
            'status' => 'active',
        ]);

        $campRes = $this->postJson('/api/dm-automation/campaigns', [
            'name' => 'Campaign Ekstensi Chrome',
            'target_group_id' => $groupId,
            'sender_connection_id' => $sender->id,
            'hourly_limit' => 5,
            'daily_limit' => 20,
            'delay_min_seconds' => 120,
            'delay_max_seconds' => 240,
            'message_variants' => ['Halo Kak @{{username}}'],
            'start_now' => false,
        ])->assertStatus(201);

        $camp = IgDmCampaign::query()->findOrFail($campRes->json('campaign_id'));

        Http::fake([
            'https://aiograpi.nams.my.id/api/call/user_info_by_username' => Http::response([
                'ok' => true,
                'result' => [
                    'pk' => '44556677',
                    'username' => 'sekolah_alpha',
                    'full_name' => 'SMA Negeri Alpha',
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/direct_send' => Http::response([
                'ok' => true,
                'result' => ['id' => 'dm_resolved_1'],
            ], 200),
        ]);

        $step = app(\App\Services\IgDmAutomationService::class)->processSingleStep($camp->fresh(), true);
        $this->assertSame('sent', $step['status']);

        $firstTarget = $camp->targets()->orderBy('id')->firstOrFail();
        $this->assertSame('44556677', $firstTarget->ig_user_id);
        $this->assertSame('sent', $firstTarget->status);
        $this->assertSame('44556677', $alphaItem->fresh()->ig_user_id);

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/api/call/direct_send')
            && data_get($req->data(), 'kwargs.user_ids') === [44556677]);

        // 5. Revoke token blocks further extension requests
        $this->deleteJson("/api/dm-automation/extension/tokens/{$tokenId}")
            ->assertOk()
            ->assertJsonPath('ok', true);

        auth()->logout();
        $this->withToken($plainToken)
            ->getJson('/api/ext/dm/context')
            ->assertStatus(401);
    }

    public function test_target_discovery_supports_location_likers_comments_followers_and_media_search(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-dm-sources', 'name' => 'Multi Source WS', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_multi_key',
        ]);

        $sender = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_multi_finder',
            'ig_user_id' => '5500',
            'username' => 'finder_akun',
            'display_name' => 'Finder Akun',
            'status' => 'active',
        ]);

        // Modal renders all newly supported Aiograpi sources
        $this->get('/dm-automation/targets')
            ->assertOk()
            ->assertSee('value="location_top"', false)
            ->assertSee('value="post_likers"', false)
            ->assertSee('value="post_comments"', false)
            ->assertSee('value="user_followers"', false)
            ->assertSee('value="media_search"', false);

        Http::fake([
            'https://aiograpi.nams.my.id/api/call/location_search_name' => Http::response([
                'ok' => true,
                'result' => [
                    ['pk' => '213987654', 'name' => 'Kota Malang'],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/location_medias_top' => Http::response([
                'ok' => true,
                'result' => [
                    ['pk' => 'm1', 'user' => ['pk' => '7101', 'username' => 'cafe_malang', 'full_name' => 'Cafe Malang', 'is_private' => false]],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/media_pk_from_url' => Http::response([
                'ok' => true,
                'result' => '4061787334785109677',
            ], 200),
            'https://aiograpi.nams.my.id/api/call/media_likers_gql' => Http::response([
                'ok' => true,
                'result' => [
                    ['pk' => '7201', 'username' => 'pembeli_seragam', 'full_name' => 'Pembeli Seragam', 'is_private' => false],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/media_comments' => Http::response([
                'ok' => true,
                'result' => [
                    ['pk' => 'c1', 'text' => 'Kak bisa pesan 100 pcs?', 'user' => ['pk' => '7301', 'username' => 'panitia_sekolah', 'full_name' => 'Panitia Sekolah']],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/user_info_by_username' => Http::response([
                'ok' => true,
                'result' => ['pk' => '888999', 'username' => 'kompetitor_id'],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/user_followers' => Http::response([
                'ok' => true,
                'result' => [
                    '7401' => ['pk' => '7401', 'username' => 'follower_potensial', 'full_name' => 'Follower Potensial', 'is_private' => false],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/media_search' => Http::response([
                'ok' => true,
                'result' => [
                    ['pk' => 'm2', 'caption_text' => 'Lomba futsal antar sekolah Malang', 'user' => ['pk' => '7501', 'username' => 'osis_malang', 'full_name' => 'OSIS Malang']],
                ],
            ], 200),
        ]);

        // 1. Location top
        $this->postJson('/api/dm-automation/search', [
            'search_connection_id' => $sender->id,
            'source' => 'location_top',
            'keyword' => 'Malang',
            'limit' => 20,
        ])->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('candidates.0.username', 'cafe_malang')
            ->assertJsonPath('resolved_note', 'Lokasi: Kota Malang (ID: 213987654)');

        // 2. Post Likers via IG post URL
        $likersRes = $this->postJson('/api/dm-automation/search', [
            'search_connection_id' => $sender->id,
            'source' => 'post_likers',
            'keyword' => 'https://www.instagram.com/p/DheXg-LDA6t/',
            'limit' => 30,
        ])->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('candidates.0.username', 'pembeli_seragam');

        // 3. Post Commenters via IG post URL (captures comment text in biography)
        $this->postJson('/api/dm-automation/search', [
            'search_connection_id' => $sender->id,
            'source' => 'post_comments',
            'keyword' => 'https://www.instagram.com/p/DheXg-LDA6t/',
            'limit' => 30,
        ])->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('candidates.0.username', 'panitia_sekolah')
            ->assertJsonPath('candidates.0.biography', 'Komentar: Kak bisa pesan 100 pcs?');

        // 4. User Followers via @username
        $this->postJson('/api/dm-automation/search', [
            'search_connection_id' => $sender->id,
            'source' => 'user_followers',
            'keyword' => '@kompetitor_id',
            'limit' => 30,
        ])->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('candidates.0.username', 'follower_potensial')
            ->assertJsonPath('resolved_note', 'Followers @kompetitor_id (ID: 888999)');

        // 5. Media Search
        $this->postJson('/api/dm-automation/search', [
            'search_connection_id' => $sender->id,
            'source' => 'media_search',
            'keyword' => 'futsal malang',
            'limit' => 20,
        ])->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('candidates.0.username', 'osis_malang');

        // 6. Save results from post_likers into a Target Group cleanly
        $this->postJson('/api/dm-automation/targets/groups', [
            'name' => 'Likers Kompetitor',
            'keyword' => 'https://www.instagram.com/p/DheXg-LDA6t/',
            'search_source' => 'post_likers',
            'search_connection_id' => $sender->id,
            'targets' => $likersRes->json('candidates'),
        ])->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('saved_count', 1);
    }

    public function test_optional_random_like_recent_posts_before_dm_works_and_skips_private(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-dm-like', 'name' => 'Like Pre-DM WS', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_like_key',
        ]);

        $sender = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_like_sender',
            'ig_user_id' => '9500',
            'username' => 'sender_like',
            'display_name' => 'Sender Like',
            'status' => 'active',
        ]);

        // Create page exposes the optional like posts UI
        $this->get('/dm-automation/campaigns/create')
            ->assertOk()
            ->assertSee('id="dm-camp-like-before"', false)
            ->assertSee('id="dm-camp-like-min"', false)
            ->assertSee('id="dm-camp-like-max"', false)
            ->assertSee('id="dm-camp-like-pool"', false);

        // Create campaign with random 2..3 likes from last 6 posts
        $campRes = $this->postJson('/api/dm-automation/campaigns', [
            'name' => 'Campaign Like Acak',
            'sender_connection_id' => $sender->id,
            'hourly_limit' => 5,
            'daily_limit' => 20,
            'delay_min_seconds' => 120,
            'delay_max_seconds' => 240,
            'message_variants' => ['Halo @{{username}}, cek katalog ya!'],
            'like_before_dm' => true,
            'like_posts_min' => 2,
            'like_posts_max' => 3,
            'like_recent_pool' => 6,
            'start_now' => false,
            'targets' => [
                ['ig_user_id' => '8101', 'username' => 'akun_publik', 'is_private' => false, 'is_selected' => true],
                ['ig_user_id' => '8102', 'username' => 'akun_privat', 'is_private' => true, 'is_selected' => true],
            ],
        ])->assertStatus(201)->assertJsonPath('ok', true);

        $camp = IgDmCampaign::query()->findOrFail($campRes->json('campaign_id'));
        $this->assertTrue((bool) $camp->like_before_dm);
        $this->assertSame(2, $camp->like_posts_min);
        $this->assertSame(3, $camp->like_posts_max);
        $this->assertSame(6, $camp->like_recent_pool);

        Http::fake([
            'https://aiograpi.nams.my.id/api/call/user_medias' => Http::response([
                'ok' => true,
                'result' => [
                    ['id' => 'med_1_8101', 'has_liked' => false],
                    ['id' => 'med_2_8101', 'has_liked' => false],
                    ['id' => 'med_3_8101', 'has_liked' => false],
                    ['id' => 'med_4_8101', 'has_liked' => true], // already liked, should skip
                    ['id' => 'med_5_8101', 'has_liked' => false],
                ],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/media_like' => Http::response(['ok' => true, 'result' => true], 200),
            'https://aiograpi.nams.my.id/api/call/direct_send' => Http::response(['ok' => true, 'result' => ['id' => 'dm_like_1']], 200),
        ]);

        // Step 1: Public target -> likes 2..3 random recent posts, skips already-liked, then sends DM
        $step1 = app(\App\Services\IgDmAutomationService::class)->processSingleStep($camp->fresh(), true);
        $this->assertSame('sent', $step1['status']);

        $tPublic = IgDmTarget::query()->where('campaign_id', $camp->id)->where('username', 'akun_publik')->firstOrFail();
        $this->assertSame('liked', $tPublic->like_status);
        $this->assertGreaterThanOrEqual(2, $tPublic->liked_count);
        $this->assertLessThanOrEqual(3, $tPublic->liked_count);
        $this->assertNotNull($tPublic->liked_at);

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/api/call/user_medias')
            && data_get($req->data(), 'kwargs.user_id') === '8101'
            && data_get($req->data(), 'kwargs.amount') === 6);

        Http::assertNotSent(fn ($req) => str_ends_with($req->url(), '/api/call/media_like')
            && data_get($req->data(), 'kwargs.media_id') === 'med_4_8101');

        // Step 2: Private target -> skips user_medias/like gracefully and proceeds to DM
        $step2 = app(\App\Services\IgDmAutomationService::class)->processSingleStep($camp->fresh(), true);
        $this->assertSame('sent', $step2['status']);

        $tPrivate = IgDmTarget::query()->where('campaign_id', $camp->id)->where('username', 'akun_privat')->firstOrFail();
        $this->assertSame('skipped', $tPrivate->like_status);
        $this->assertSame(0, $tPrivate->liked_count);
    }

    public function test_instagram_grouping_route_and_per_sender_deduplication_allows_other_accounts_sessions_or_workspaces(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws1 = Workspace::query()->create(['id' => 'ws-dedup-1', 'owner_id' => $user->id, 'name' => 'WS Satu', 'is_default' => true]);
        $ws2 = Workspace::query()->create(['id' => 'ws-dedup-2', 'owner_id' => $user->id, 'name' => 'WS Dua', 'is_default' => false]);
        $this->session(['tebar_profile_id' => $ws1->id]);

        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_dedup_key',
        ]);

        $senderA = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws1->id,
            'session_name' => 'ig_sesi_a1',
            'username' => 'toko_a1',
            'ig_user_id' => '5101',
            'status' => 'active',
            'connected_at' => now(),
        ]);
        $senderB = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws1->id,
            'session_name' => 'ig_sesi_b1',
            'username' => 'toko_b1',
            'ig_user_id' => '5102',
            'status' => 'active',
            'connected_at' => now(),
        ]);
        $senderOtherWs = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws2->id,
            'session_name' => 'ig_sesi_a2',
            'username' => 'toko_a1',
            'ig_user_id' => '5101',
            'status' => 'active',
            'connected_at' => now(),
        ]);

        // Verify canonical /automations/instagram-grouping route and group detail route
        $group = IgDmTargetGroup::query()->create([
            'workspace_id' => $ws1->id,
            'user_id' => $user->id,
            'search_connection_id' => $senderA->id,
            'name' => 'Grup IG Grouping',
            'keyword' => 'seragam',
            'search_source' => 'search_users',
        ]);

        $this->assertSame(url('/automations/instagram-grouping'), route('dm.targets.index'));
        $this->assertSame(url('/automations/instagram-grouping/' . $group->id), route('dm.targets.show', $group));

        $this->get('/automations/instagram-grouping')
            ->assertOk()
            ->assertSee('Grup IG Grouping');
        $this->get('/automations/instagram-grouping/' . $group->id)
            ->assertOk()
            ->assertSee('Grup IG Grouping');

        // Sender A already sent a DM to @calon_pembeli (9901) in WS1
        $prevCampA = IgDmCampaign::query()->create([
            'workspace_id' => $ws1->id,
            'user_id' => $user->id,
            'name' => 'Prev Camp A',
            'sender_connection_id' => $senderA->id,
            'status' => 'completed',
        ]);
        IgDmTarget::query()->create([
            'campaign_id' => $prevCampA->id,
            'workspace_id' => $ws1->id,
            'sender_connection_id' => $senderA->id,
            'ig_user_id' => '9901',
            'username' => 'calon_pembeli',
            'is_selected' => true,
            'status' => 'sent',
            'sent_at' => now()->subHour(),
        ]);

        Http::fake([
            'https://aiograpi.nams.my.id/api/call/direct_send' => Http::response(['ok' => true, 'result' => ['id' => 'dm_dedup_ok']], 200),
        ]);

        $service = app(\App\Services\IgDmAutomationService::class);

        // 1. Same sender account & session (Sender A) -> SKIPPED to prevent double DM from 1 account
        $campSameA = IgDmCampaign::query()->create([
            'workspace_id' => $ws1->id,
            'user_id' => $user->id,
            'name' => 'Repeat A',
            'sender_connection_id' => $senderA->id,
            'message_variants' => ['Halo ulang dari A'],
            'skip_already_dmed' => true,
            'status' => 'running',
        ]);
        $tRepeatA = IgDmTarget::query()->create([
            'campaign_id' => $campSameA->id,
            'workspace_id' => $ws1->id,
            'sender_connection_id' => $senderA->id,
            'ig_user_id' => '9901',
            'username' => 'calon_pembeli',
            'is_selected' => true,
            'status' => 'queued',
        ]);
        $resA = $service->processSingleStep($campSameA, true);
        $this->assertSame('completed', $resA['status']);
        $this->assertSame(1, $resA['skipped']);
        $this->assertSame(0, $resA['sent']);
        $this->assertSame('skipped', $tRepeatA->fresh()->status);

        // 2. Different account & session in SAME workspace (Sender B) -> ALLOWED to send
        $campB = IgDmCampaign::query()->create([
            'workspace_id' => $ws1->id,
            'user_id' => $user->id,
            'name' => 'Camp B Same WS',
            'sender_connection_id' => $senderB->id,
            'message_variants' => ['Halo dari akun B'],
            'skip_already_dmed' => true,
            'status' => 'running',
        ]);
        $tB = IgDmTarget::query()->create([
            'campaign_id' => $campB->id,
            'workspace_id' => $ws1->id,
            'sender_connection_id' => $senderB->id,
            'ig_user_id' => '9901',
            'username' => 'calon_pembeli',
            'is_selected' => true,
            'status' => 'queued',
        ]);
        $resB = $service->processSingleStep($campB, true);
        $this->assertSame('sent', $resB['status']);
        $this->assertSame('sent', $tB->fresh()->status);

        // 3. Different workspace & different session (Sender Other WS) -> ALLOWED to send
        $campWs2 = IgDmCampaign::query()->create([
            'workspace_id' => $ws2->id,
            'user_id' => $user->id,
            'name' => 'Camp WS 2',
            'sender_connection_id' => $senderOtherWs->id,
            'message_variants' => ['Halo dari workspace 2'],
            'skip_already_dmed' => true,
            'status' => 'running',
        ]);
        $tWs2 = IgDmTarget::query()->create([
            'campaign_id' => $campWs2->id,
            'workspace_id' => $ws2->id,
            'sender_connection_id' => $senderOtherWs->id,
            'ig_user_id' => '9901',
            'username' => 'calon_pembeli',
            'is_selected' => true,
            'status' => 'queued',
        ]);
        $resWs2 = $service->processSingleStep($campWs2, true);
        $this->assertSame('sent', $resWs2['status']);
        $this->assertSame('sent', $tWs2->fresh()->status);
    }

    public function test_error_and_pause_badges_are_red_with_tooltip_and_modal_detail_attributes(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $ws = Workspace::query()->create(['id' => 'ws-err-badge', 'owner_id' => $user->id, 'name' => 'Err Badge WS', 'is_default' => true]);
        $this->session(['tebar_profile_id' => $ws->id]);

        $sender = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_err_badge',
            'ig_user_id' => '8100',
            'username' => 'err_badge_ig',
            'display_name' => 'Err Badge IG',
            'status' => 'suspended',
            'last_error' => 'AccountSuspended: challenge_required',
        ]);

        $pauseReason = 'Auto-pause demi keamanan akun [AccountSuspended]: challenge_required — Instagram mendeteksi aktivitas berisiko.';
        $campaign = IgDmCampaign::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'name' => 'Camp Auto Paused Red Badge',
            'sender_connection_id' => $sender->id,
            'message_variants' => ['Halo'],
            'status' => 'error_paused',
            'pause_reason' => $pauseReason,
        ]);

        IgDmTarget::query()->create([
            'campaign_id' => $campaign->id,
            'workspace_id' => $ws->id,
            'sender_connection_id' => $sender->id,
            'ig_user_id' => '9911',
            'username' => 'target_gagal',
            'is_selected' => true,
            'status' => 'failed',
            'error_message' => 'Direct send gagal karena challenge_required.',
        ]);

        \App\Models\IgAutomationLog::query()->create([
            'workspace_id' => $ws->id,
            'instagram_connection_id' => $sender->id,
            'event_type' => 'dm.message',
            'actor_username' => 'target_gagal_auto',
            'status' => 'failed',
            'error_message' => 'Gagal kirim DM karena sesi dibatasi Instagram.',
            'executed_at' => now(),
        ]);

        // 1. /automations/dm: red badge-status danger has-detail, pause_reason stored in data-status-detail, NOT cluttered inline text
        $dmHtml = $this->get('/automations/dm')
            ->assertOk()
            ->assertSee('badge-status danger has-detail', false)
            ->assertSee('data-status-detail="' . $pauseReason . '"', false)
            ->assertSee('data-status-title="Alasan Auto-Pause Campaign"', false)
            ->getContent();
        $this->assertStringNotContainsString('style="font-size:11px;color:var(--warning-text);max-width:210px;margin-top:3px;"', $dmHtml);

        // 2. /automations/dm/campaigns/{id}: header uses badge-status danger has-detail & JS renders badge-status danger for failed rows
        $this->get('/automations/dm/campaigns/' . $campaign->id)
            ->assertOk()
            ->assertSee('badge-status danger has-detail', false)
            ->assertSee('badge-status danger${errDetail ? \' has-detail\' : \'\'}', false);

        // 3. /automations/dm/results: JS renders badge-status danger + has-detail
        $this->get('/automations/dm/results')
            ->assertOk()
            ->assertSee('badge-status danger${errDetail ? \' has-detail\' : \'\'}', false);

        // 4. /logs: error badge uses danger has-detail & error text lives in data-status-detail
        $this->get('/logs')
            ->assertOk()
            ->assertSee('badge-status danger has-detail', false)
            ->assertSee('data-status-detail="Gagal kirim DM karena sesi dibatasi Instagram."', false)
            ->assertSee('data-status-title="Alasan Gagal / Detail Error"', false);
    }
}
