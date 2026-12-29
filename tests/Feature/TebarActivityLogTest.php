<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentRun;
use App\Models\IgAutomationLog;
use App\Models\IgAutomationRule;
use App\Models\IgDmCampaign;
use App\Models\IgDmTarget;
use App\Models\IgDmTargetGroup;
use App\Models\InstagramConnection;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TebarActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.tebar.api_key' => null]);
    }

    public function test_logs_page_shows_engagement_warmup_and_all_activity_categories_scoped_to_workspace(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $otherUser = User::factory()->create(['role' => User::ROLE_USER]);

        $ws = Workspace::query()->create([
            'id' => 'ws-logs-1',
            'name' => 'Seragam Malang',
            'owner_id' => $user->id,
        ]);
        $otherWs = Workspace::query()->create([
            'id' => 'ws-logs-2',
            'name' => 'Other Store',
            'owner_id' => $otherUser->id,
        ]);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_seragam',
            'username' => 'seragammalang',
            'status' => 'connected',
        ]);
        $otherIg = InstagramConnection::query()->create([
            'user_id' => $otherUser->id,
            'workspace_id' => $otherWs->id,
            'session_name' => 'ig_other',
            'username' => 'otherstore',
            'status' => 'connected',
        ]);

        $rule = IgAutomationRule::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'instagram_connection_id' => $ig->id,
            'type' => IgAutomationRule::TYPE_SCROLL_LIKE,
            'is_enabled' => true,
            'webhook_secret' => 'sec-1',
            'scroll_source' => 'explore',
            'max_likes_per_hour' => 10,
            'max_likes_per_day' => 60,
        ]);

        // 1. Scroll & Auto-Like log (success)
        IgAutomationLog::query()->create([
            'rule_id' => $rule->id,
            'instagram_connection_id' => $ig->id,
            'workspace_id' => $ws->id,
            'event_type' => 'scroll.like',
            'external_item_id' => 'media_999',
            'actor_username' => 'sekolah_sma1',
            'incoming_text' => 'Explore',
            'reply_text' => 'Like otomatis -> https://www.instagram.com/p/C9XYZ123/',
            'status' => 'sent',
            'executed_at' => now(),
        ]);

        // 2. Auto DM follower log (failed)
        IgAutomationLog::query()->create([
            'instagram_connection_id' => $ig->id,
            'workspace_id' => $ws->id,
            'event_type' => 'follower.new',
            'actor_username' => 'budi_santoso',
            'incoming_text' => 'Follower baru terdeteksi',
            'status' => 'failed',
            'error_message' => 'challenge_required',
            'executed_at' => now()->subMinute(),
        ]);

        // 3. Campaign DM Target log
        $group = IgDmTargetGroup::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'name' => 'Target Sekolah',
        ]);
        $campaign = IgDmCampaign::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'target_group_id' => $group->id,
            'name' => 'Promo Seragam 2027',
            'sender_connection_id' => $ig->id,
            'message_variants' => ['Halo kak'],
            'status' => 'running',
        ]);
        IgDmTarget::query()->create([
            'campaign_id' => $campaign->id,
            'workspace_id' => $ws->id,
            'sender_connection_id' => $ig->id,
            'ig_user_id' => '99001122',
            'username' => 'osissman2',
            'status' => 'sent',
            'follow_status' => 'followed',
            'like_status' => 'liked',
            'liked_count' => 2,
            'rendered_message' => 'Halo OSIS SMAN 2',
            'sent_at' => now()->subMinutes(2),
        ]);

        // 4. AI Agent Run log
        $agent = Agent::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'name' => 'CS Seragam AI',
            'system_prompt' => 'Bantu pelanggan',
        ]);
        AgentRun::query()->create([
            'agent_id' => $agent->id,
            'workspace_id' => $ws->id,
            'source' => 'whatsapp',
            'customer_name' => 'Ibu Rina',
            'user_message' => 'Harga kemeja sekolah berapa?',
            'agent_reply' => 'Mulai Rp 85.000 kak.',
            'status' => 'replied',
        ]);

        // 5. Other workspace log (must NOT leak)
        IgAutomationLog::query()->create([
            'instagram_connection_id' => $otherIg->id,
            'workspace_id' => $otherWs->id,
            'event_type' => 'scroll.like',
            'actor_username' => 'secret_other_target',
            'incoming_text' => 'Feed',
            'reply_text' => 'Like otomatis -> https://www.instagram.com/p/SECRET/',
            'status' => 'sent',
            'executed_at' => now(),
        ]);

        $this->actingAs($user);
        $this->session(['tebar_profile_id' => $ws->id]);

        // All logs page (standardized filter toolbar + hidro-table)
        $this->get('/logs')
            ->assertOk()
            ->assertSee('Log Aktivitas')
            ->assertSee('btn-open-filter', false)
            ->assertSee('multiselect-filter-modal', false)
            ->assertSee('hidro-table', false)
            ->assertSee('Engagement &amp; Warm-Up', false)
            ->assertSee('@seragammalang')
            ->assertSee('@sekolah_sma1')
            ->assertSee('https://www.instagram.com/p/C9XYZ123/')
            ->assertSee('Promo Seragam 2027')
            ->assertSee('@osissman2')
            ->assertSee('CS Seragam AI')
            ->assertSee('Ibu Rina')
            ->assertDontSee('secret_other_target');

        // Category filter: Engagement & Warm-Up only
        $this->get('/logs?category=scroll_like')
            ->assertOk()
            ->assertSee('@sekolah_sma1')
            ->assertDontSee('@osissman2')
            ->assertDontSee('Ibu Rina');

        // Multi-select category & status filter
        $this->getJson('/api/logs?category=scroll_like,dm_campaign&status=success')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('pagination.total', 2);

        // Status filter: failed only
        $this->get('/logs?status=failed')
            ->assertOk()
            ->assertSee('@budi_santoso')
            ->assertSee('challenge_required')
            ->assertDontSee('@sekolah_sma1');

        // JSON API endpoint
        $this->getJson('/api/logs?category=scroll_like')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('kpis.scroll_like_success', 1)
            ->assertJsonPath('warm_up_accounts.0.likes_hour', 1)
            ->assertJsonPath('warm_up_accounts.0.likes_day', 1)
            ->assertJsonPath('items.0.target_label', '@sekolah_sma1');
    }
}
