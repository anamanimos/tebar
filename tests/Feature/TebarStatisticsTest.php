<?php

namespace Tests\Feature;

use App\Models\IgAccountSnapshot;
use App\Models\IgMediaSnapshot;
use App\Models\InstagramConnection;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarStatisticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.tebar.api_key' => null]);
        Setting::setMany([
            'instagram.aiograpi.base_url' => 'https://aiograpi.test',
            'instagram.aiograpi.api_key' => 'test-aiograpi-key',
        ], 0);
    }

    public function test_statistics_page_renders_workspace_scoped_data_and_blocks_other_workspace_sync(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $otherUser = User::factory()->create(['role' => User::ROLE_USER]);

        $ws = Workspace::query()->create([
            'id' => 'ws-stats-1',
            'name' => 'Seragam Malang',
            'owner_id' => $user->id,
        ]);
        $otherWs = Workspace::query()->create([
            'id' => 'ws-stats-2',
            'name' => 'Other Store',
            'owner_id' => $otherUser->id,
        ]);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'seragam_sess',
            'ig_user_id' => '111222333',
            'username' => 'seragammalang',
            'status' => 'active',
        ]);
        $otherIg = InstagramConnection::query()->create([
            'user_id' => $otherUser->id,
            'workspace_id' => $otherWs->id,
            'session_name' => 'other_sess',
            'ig_user_id' => '999888777',
            'username' => 'otheraccount',
            'status' => 'active',
        ]);

        IgAccountSnapshot::query()->create([
            'instagram_connection_id' => $ig->id,
            'workspace_id' => $ws->id,
            'snapshot_date' => now('Asia/Jakarta')->toDateString(),
            'captured_at' => now(),
            'follower_count' => 476,
            'following_count' => 120,
            'media_count' => 13,
            'is_business' => false,
            'total_likes' => 117,
            'total_comments' => 6,
            'total_views' => 7222,
            'unanswered_comments_count' => 2,
            'best_hour_wib' => '14.00–16.00 WIB',
        ]);

        IgMediaSnapshot::query()->create([
            'instagram_connection_id' => $ig->id,
            'workspace_id' => $ws->id,
            'media_pk' => '888001',
            'code' => 'CxyzAbc1',
            'media_type' => 2,
            'product_type' => 'clips',
            'caption' => 'Seragam bukan sekadar pakaian',
            'taken_at' => now('Asia/Jakarta')->subDays(2)->setTime(14, 30)->setTimezone('UTC'),
            'like_count' => 29,
            'comment_count' => 3,
            'view_count' => 840,
            'outlier_score' => 3.4,
            'engagement_rate' => 6.72,
        ]);

        $this->actingAs($user)
            ->withSession(['tebar_profile_id' => $ws->id])
            ->get(route('statistics.index'))
            ->assertOk()
            ->assertSee('Statistik Instagram')
            ->assertSee('seragammalang')
            ->assertSee('Semua akun')
            ->assertSee('Cari akun')
            ->assertSee('476')
            ->assertSee('Seragam bukan sekadar pakaian')
            ->assertSee('14.00–16.00 WIB')
            ->assertDontSee('otheraccount');

        // Attempt syncing other workspace's IG connection must return 403
        $this->actingAs($user)
            ->withSession(['tebar_profile_id' => $ws->id])
            ->postJson(route('api.statistics.sync'), [
                'account_id' => $otherIg->id,
                'range' => '30d',
            ])
            ->assertStatus(403);
    }

    public function test_sync_handles_personal_account_gracefully_and_syncs_posts_comments_and_stories(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create([
            'id' => 'ws-stats-personal',
            'name' => 'Personal Brand',
            'owner_id' => $user->id,
        ]);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'personal_ig',
            'ig_user_id' => '555001',
            'username' => 'tokoseragam',
            'status' => 'active',
        ]);

        Http::fake([
            'https://aiograpi.test/api/call/user_info' => Http::response([
                'ok' => true,
                'result' => [
                    'pk' => '555001',
                    'username' => 'tokoseragam',
                    'full_name' => 'Toko Seragam',
                    'follower_count' => 500,
                    'following_count' => 80,
                    'media_count' => 2,
                    'is_business' => false,
                ],
            ], 200),
            'https://aiograpi.test/api/call/user_medias' => Http::response([
                'ok' => true,
                'result' => [
                    [
                        'pk' => '7001',
                        'id' => '7001_555001',
                        'code' => 'ReelCode1',
                        'media_type' => 2,
                        'product_type' => 'clips',
                        'caption_text' => 'Produksi kemeja PDH',
                        'taken_at' => now()->subDays(1)->toIso8601String(),
                        'like_count' => 40,
                        'comment_count' => 2,
                        'view_count' => 1200,
                    ],
                    [
                        'pk' => '7002',
                        'id' => '7002_555001',
                        'code' => 'PhotoCode2',
                        'media_type' => 1,
                        'product_type' => 'feed',
                        'caption_text' => 'Kain drill berkualitas',
                        'taken_at' => now()->subDays(3)->toIso8601String(),
                        'like_count' => 8,
                        'comment_count' => 0,
                        'view_count' => 0,
                    ],
                ],
            ], 200),
            'https://aiograpi.test/api/call/media_comments' => Http::response([
                'ok' => true,
                'result' => [
                    [
                        'pk' => 'c1',
                        'user_id' => '999001',
                        'text' => 'Harga berapa min?',
                        'child_comment_count' => 0,
                    ],
                    [
                        'pk' => 'c2',
                        'user_id' => '555001',
                        'text' => 'Halo kak, cek DM ya',
                        'child_comment_count' => 0,
                    ],
                ],
            ], 200),
            'https://aiograpi.test/api/call/insights_account' => Http::response([
                'detail' => 'Account is not business account',
            ], 400),
            'https://aiograpi.test/api/call/user_stories' => Http::response([
                'ok' => true,
                'result' => [
                    [
                        'pk' => '90011',
                        'media_type' => 1,
                        'taken_at' => now()->subHours(4)->timestamp,
                        'viewer_count' => 34,
                    ],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($user)
            ->withSession(['tebar_profile_id' => $ws->id])
            ->postJson(route('api.statistics.sync'), [
                'account_id' => $ig->id,
                'range' => '30d',
            ]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('stats.summary.followers', 500)
            ->assertJsonPath('stats.summary.posts', 2)
            ->assertJsonPath('stats.summary.likes', 48)
            ->assertJsonPath('stats.summary.comments', 2)
            ->assertJsonPath('stats.summary.views', 1200)
            ->assertJsonPath('stats.insights_banners.unanswered_comments', 1)
            ->assertJsonPath('stats.is_business', false)
            ->assertJsonPath('stats.audience.available', false)
            ->assertJsonPath('stats.stories.0.story_pk', '90011')
            ->assertJsonPath('stats.stories.0.viewer_count', 34);

        $this->assertDatabaseHas('ig_account_snapshots', [
            'instagram_connection_id' => $ig->id,
            'follower_count' => 500,
            'is_business' => false,
            'unanswered_comments_count' => 1,
        ]);

        $this->assertDatabaseHas('ig_media_snapshots', [
            'instagram_connection_id' => $ig->id,
            'media_pk' => '7001',
            'like_count' => 40,
            'unanswered_comments' => 1,
        ]);
    }

    public function test_sync_extracts_business_insights_and_audience_breakdown_and_story_viewers(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create([
            'id' => 'ws-stats-biz',
            'name' => 'Seragam Bisnis',
            'owner_id' => $user->id,
        ]);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'biz_ig',
            'ig_user_id' => '666001',
            'username' => 'seragambiz',
            'status' => 'active',
        ]);

        Http::fake([
            'https://aiograpi.test/api/call/user_info' => Http::response([
                'ok' => true,
                'result' => [
                    'pk' => '666001',
                    'username' => 'seragambiz',
                    'follower_count' => 1200,
                    'following_count' => 50,
                    'media_count' => 1,
                    'is_business' => true,
                ],
            ], 200),
            'https://aiograpi.test/api/call/user_medias' => Http::response([
                'ok' => true,
                'result' => [
                    [
                        'pk' => '8101',
                        'id' => '8101_666001',
                        'code' => 'BizPost1',
                        'media_type' => 1,
                        'product_type' => 'feed',
                        'caption_text' => 'Katalog baru',
                        'taken_at' => now()->subDays(1)->toIso8601String(),
                        'like_count' => 100,
                        'comment_count' => 10,
                    ],
                ],
            ], 200),
            'https://aiograpi.test/api/call/media_comments' => Http::response([
                'ok' => true,
                'result' => [],
            ], 200),
            'https://aiograpi.test/api/call/insights_account' => Http::response([
                'ok' => true,
                'result' => [
                    'summary' => [
                        'reach_count' => 4500,
                        'impressions_count' => 7200,
                        'profile_visits_count' => 88,
                    ],
                    'audienceTab' => [
                        'follower_percentage' => 97,
                        'non_follower_percentage' => 3,
                        'top_countries_graph' => [
                            ['label' => 'Indonesia', 'value' => 98],
                            ['label' => 'Malaysia', 'value' => 2],
                        ],
                        'top_cities_graph' => [
                            ['label' => 'Malang', 'value' => 55],
                        ],
                        'age_range_graph' => [
                            ['label' => '25-34', 'value' => 45],
                        ],
                        'gender_graph' => [
                            ['label' => 'Perempuan', 'value' => 52],
                            ['label' => 'Laki-laki', 'value' => 48],
                        ],
                    ],
                ],
            ], 200),
            'https://aiograpi.test/api/call/insights_media_feed_all' => Http::response([
                'ok' => true,
                'result' => [
                    [
                        'instagram_media_id' => '8101',
                        'inline_insights_node' => [
                            'metrics' => [
                                'REACH_COUNT' => 1500,
                                'IMPRESSION_COUNT' => 2100,
                                'SAVE_COUNT' => 14,
                                'SHARE_COUNT' => 9,
                                'FOLLOW' => 5,
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://aiograpi.test/api/call/user_stories' => Http::response([
                'ok' => true,
                'result' => [],
            ], 200),
            'https://aiograpi.test/api/call/story_viewers' => Http::response([
                'ok' => true,
                'result' => [
                    ['pk' => '12', 'username' => 'pembeli1', 'full_name' => 'Pembeli Satu'],
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->withSession(['tebar_profile_id' => $ws->id])
            ->postJson(route('api.statistics.sync'), [
                'account_id' => $ig->id,
                'range' => '30d',
            ])
            ->assertOk()
            ->assertJsonPath('stats.is_business', true)
            ->assertJsonPath('stats.summary.reach', 1500)
            ->assertJsonPath('stats.summary.saves', 14)
            ->assertJsonPath('stats.summary.shares', 9)
            ->assertJsonPath('stats.summary.new_followers', 5)
            ->assertJsonPath('stats.audience.available', true)
            ->assertJsonPath('stats.audience.countries.0.label', 'Indonesia')
            ->assertJsonPath('stats.audience.cities.0.label', 'Malang');

        $this->actingAs($user)
            ->withSession(['tebar_profile_id' => $ws->id])
            ->getJson(route('api.statistics.story_viewers', ['storyPk' => '90011', 'account_id' => $ig->id]))
            ->assertOk()
            ->assertJsonPath('viewers.0.username', '@pembeli1');

        // Also test snapshot command skips recently synced account
        $this->artisan('ig-statistics:snapshot')
            ->expectsOutputToContain('skipped=1')
            ->assertExitCode(0);
    }

    public function test_all_accounts_mode_aggregates_workspace_ig_connections(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create([
            'id' => 'ws-stats-all',
            'name' => 'Grup Seragam',
            'owner_id' => $user->id,
        ]);

        $ig1 = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'acc_one',
            'ig_user_id' => '1001',
            'username' => 'akunpertama',
            'status' => 'active',
        ]);
        $ig2 = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'acc_two',
            'ig_user_id' => '1002',
            'username' => 'akunkedua',
            'status' => 'active',
        ]);

        $today = now('Asia/Jakarta')->toDateString();
        IgAccountSnapshot::query()->create([
            'instagram_connection_id' => $ig1->id,
            'workspace_id' => $ws->id,
            'snapshot_date' => $today,
            'captured_at' => now(),
            'follower_count' => 300,
        ]);
        IgAccountSnapshot::query()->create([
            'instagram_connection_id' => $ig2->id,
            'workspace_id' => $ws->id,
            'snapshot_date' => $today,
            'captured_at' => now(),
            'follower_count' => 250,
        ]);

        IgMediaSnapshot::query()->create([
            'instagram_connection_id' => $ig1->id,
            'workspace_id' => $ws->id,
            'media_pk' => '111',
            'taken_at' => now()->subDay(),
            'like_count' => 20,
            'comment_count' => 5,
            'caption' => 'Post satu',
        ]);
        IgMediaSnapshot::query()->create([
            'instagram_connection_id' => $ig2->id,
            'workspace_id' => $ws->id,
            'media_pk' => '222',
            'taken_at' => now()->subDay(),
            'like_count' => 30,
            'comment_count' => 5,
            'caption' => 'Post dua',
        ]);

        $this->actingAs($user)
            ->withSession(['tebar_profile_id' => $ws->id])
            ->get(route('statistics.index', ['account_id' => 'all']))
            ->assertOk()
            ->assertSee('Semua akun')
            ->assertSee('550')
            ->assertSee('@akunpertama')
            ->assertSee('@akunkedua');
    }

    public function test_account_info_cache_and_non_numeric_user_id_uses_username_lookup(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create([
            'id' => 'ws-stats-safe',
            'name' => 'Safe Timeout',
            'owner_id' => $user->id,
        ]);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'safe_sess',
            'ig_user_id' => 'ig_priv:bad_non_numeric',
            'username' => 'tokoaman',
            'status' => 'active',
        ]);

        Http::fake([
            'https://aiograpi.test/api/call/account_info' => Http::response([
                'ok' => true,
                'result' => ['pk' => '777888', 'username' => 'tokoaman', 'full_name' => 'Toko Aman'],
            ], 200),
            'https://aiograpi.test/api/call/user_info_by_username' => Http::response([
                'ok' => true,
                'result' => [
                    'pk' => '777888',
                    'username' => 'tokoaman',
                    'follower_count' => 321,
                    'following_count' => 10,
                    'media_count' => 0,
                    'is_business' => false,
                ],
            ], 200),
            'https://aiograpi.test/api/call/user_medias' => Http::response(['ok' => true, 'result' => []], 200),
            'https://aiograpi.test/api/call/insights_account' => Http::response(['detail' => 'Account is not business account'], 400),
            'https://aiograpi.test/api/call/user_stories' => Http::response(['ok' => true, 'result' => []], 200),
        ]);

        /** @var \App\Services\AiograpiService $svc */
        $svc = app(\App\Services\AiograpiService::class);
        $first = $svc->fetchAccountInfo('safe_sess');
        $second = $svc->fetchAccountInfo('safe_sess');
        $this->assertSame('777888', $first['user_id']);
        $this->assertSame('777888', $second['user_id']);
        Http::assertSentCount(1); // Second call served from cache

        // Sync should resolve via user_info_by_username and never send bad non-numeric id to /api/call/user_info
        $this->actingAs($user)
            ->withSession(['tebar_profile_id' => $ws->id])
            ->postJson(route('api.statistics.sync'), ['account_id' => $ig->id])
            ->assertOk()
            ->assertJsonPath('stats.summary.followers', 321);

        Http::assertNotSent(fn ($req) => str_contains($req->url(), '/api/call/user_info') && ! str_contains($req->url(), 'user_info_by_username'));
    }
}
