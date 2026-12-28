<?php

namespace Tests\Feature;

use App\Models\IgDmCampaign;
use App\Models\IgDmOptout;
use App\Models\IgDmTarget;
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

        // Page renders active Aiograpi account in sender dropdown, NOT expired Aiograpi account
        $this->get('/dm-automation')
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
}
