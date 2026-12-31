<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarPostsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_posts_page_renders_empty_state_without_dummy_data_when_unconfigured(): void
    {
        config(['services.tebar.api_key' => null]);

        $this->get('/posts')
            ->assertOk()
            ->assertSee('Daftar Post')
            ->assertSee('Belum ada koneksi Tebar API');

        $this->get('/posts/')
            ->assertOk()
            ->assertSee('Daftar Post');

        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonPath('source', 'unconfigured')
            ->assertJsonCount(0, 'posts');
    }

    public function test_posts_page_splits_multi_platform_posts_and_enforces_action_rules(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_test_key',
            'services.tebar.profile_id' => '',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/accounts' => Http::response([
                'data' => [
                    [
                        'id' => 'acc-1',
                        'profile_id' => 'prof-1',
                        'platform' => 'instagram',
                        'username' => 'toko.kopi',
                        'display_name' => 'Toko Kopi IG',
                        'avatar_url' => null,
                        'status' => 'active',
                        'scopes' => [],
                        'token_expires_at' => null,
                        'connected_at' => '2026-10-01T00:00:00Z',
                        'plan_suspended' => false,
                        'expired_at' => null,
                        'expired_reason' => null,
                        'permission_issues' => [],
                        'followers_count' => 100,
                        'following_count' => null,
                        'media_count' => null,
                        'counts_updated_at' => null,
                    ],
                    [
                        'id' => 'acc-2',
                        'profile_id' => 'prof-1',
                        'platform' => 'threads',
                        'username' => 'toko.kopi',
                        'display_name' => 'Toko Kopi Threads',
                        'avatar_url' => null,
                        'status' => 'active',
                        'scopes' => [],
                        'token_expires_at' => null,
                        'connected_at' => '2026-10-01T00:00:00Z',
                        'plan_suspended' => false,
                        'expired_at' => null,
                        'expired_reason' => null,
                        'permission_issues' => [],
                        'followers_count' => 50,
                        'following_count' => null,
                        'media_count' => null,
                        'counts_updated_at' => null,
                    ],
                ],
            ], 200),
            'https://api.tebar.app/v1/posts*' => Http::response([
                'data' => [
                    [
                        'id' => 'post-multi-1',
                        'profile_id' => 'prof-1',
                        'content' => 'Postingan multi platform',
                        'type' => 'image',
                        'status' => 'partial',
                        'source' => 'dashboard',
                        'idea_id' => null,
                        'scheduled_at' => '2026-12-04T08:00:00Z',
                        'queued_at' => null,
                        'created_at' => '2026-12-04T07:00:00Z',
                        'created_by' => null,
                        'media' => [],
                        'targets' => [
                            [
                                'id' => 'tgt-ig',
                                'account_id' => 'acc-1',
                                'platform' => 'instagram',
                                'username' => 'toko.kopi',
                                'display_name' => 'Toko Kopi IG',
                                'status' => 'published',
                                'options' => [],
                                'content' => null,
                                'media' => [],
                                'cover' => null,
                                'platform_post_id' => 'ig-999',
                                'permalink' => 'https://instagram.com/p/abc123',
                                'error_code' => null,
                                'error_message' => null,
                                'retry_after' => null,
                                'published_at' => '2026-12-04T08:01:00Z',
                                'first_comment' => null,
                            ],
                            [
                                'id' => 'tgt-th',
                                'account_id' => 'acc-2',
                                'platform' => 'threads',
                                'username' => 'toko.kopi',
                                'display_name' => 'Toko Kopi Threads',
                                'status' => 'pending',
                                'options' => [],
                                'content' => 'Versi khusus Threads',
                                'media' => [],
                                'cover' => null,
                                'platform_post_id' => null,
                                'permalink' => null,
                                'error_code' => null,
                                'error_message' => null,
                                'retry_after' => null,
                                'published_at' => null,
                                'first_comment' => null,
                            ],
                        ],
                        'media_missing' => false,
                    ],
                ],
                'next_cursor' => null,
            ], 200),
        ]);

        // 1 multi-platform post must split into 2 separate rows
        $this->getJson('/api/posts?refresh=1')
            ->assertOk()
            ->assertJsonPath('source', 'live')
            ->assertJsonCount(2, 'posts')
            ->assertJsonPath('posts.0.id', 'post-multi-1::tgt-ig')
            ->assertJsonPath('posts.0.post_id', 'post-multi-1')
            ->assertJsonPath('posts.0.platform', 'instagram')
            ->assertJsonPath('posts.0.is_published', true)
            ->assertJsonPath('posts.0.can_edit', false)
            ->assertJsonPath('posts.0.can_cancel', false)
            ->assertJsonPath('posts.0.permalink', 'https://instagram.com/p/abc123')
            ->assertJsonPath('posts.1.id', 'post-multi-1::tgt-th')
            ->assertJsonPath('posts.1.post_id', 'post-multi-1')
            ->assertJsonPath('posts.1.platform', 'threads')
            ->assertJsonPath('posts.1.content', 'Versi khusus Threads')
            ->assertJsonPath('posts.1.is_published', false)
            ->assertJsonPath('posts.1.can_edit', true)
            ->assertJsonPath('posts.1.can_cancel', true)
            ->assertJsonPath('posts.1.permalink', null);

        // Multi-select account filtering & account filter counts
        $this->getJson('/api/posts?accounts=acc-2')
            ->assertOk()
            ->assertJsonCount(1, 'posts')
            ->assertJsonPath('posts.0.account_id', 'acc-2')
            ->assertJsonPath('filter_counts.accounts.acc-1', 1)
            ->assertJsonPath('filter_counts.accounts.acc-2', 1);

        $this->getJson('/api/posts?counts_only=1')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('filter_counts.accounts.acc-1', 1)
            ->assertJsonPath('filter_counts.account_meta.acc-2.key', 'acc-2');

        // Verify SSR HTML: no Platform column, avatar-platform-badge present, blank action header, dropdown triggers
        $html = $this->get('/posts')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-post-sort="platform"', $html);
        $this->assertStringContainsString('avatar-platform-badge plat-instagram', $html);
        $this->assertStringContainsString('avatar-platform-badge plat-threads', $html);
        $this->assertStringContainsString('<th class="col-actions" aria-label="Aksi"></th>', $html);
        $this->assertStringContainsString('data-action-trigger="post-multi-1::tgt-ig"', $html);
        $this->assertStringContainsString('data-action-trigger="post-multi-1::tgt-th"', $html);
    }

    public function test_edit_and_duplicate_endpoints_proxy_to_tebar_api(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_test_key',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/posts/post-scheduled-2' => Http::response(['data' => ['id' => 'post-scheduled-2']], 200),
            'https://api.tebar.app/v1/posts*' => Http::response(['data' => [], 'next_cursor' => null], 200),
            'https://api.tebar.app/v1/accounts' => Http::response(['data' => []], 200),
        ]);

        $this->patchJson('/api/posts/post-scheduled-2', [
            'content' => 'Konten baru hasil edit',
            'scheduled_at' => '2026-12-06T10:00',
        ])->assertOk()->assertJsonPath('ok', true);

        $this->postJson('/api/posts/duplicate', [
            'content' => 'Konten duplikat',
            'account_ids' => ['acc-1'],
        ])->assertOk()->assertJsonPath('ok', true);

        Http::assertSent(fn ($req) => $req->method() === 'PATCH' && str_ends_with($req->url(), '/v1/posts/post-scheduled-2'));
        Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v1/posts') && $req->hasHeader('Idempotency-Key'));
    }

    public function test_cancel_post_endpoint_proxies_delete_to_tebar_api(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_test_key',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/posts/post-scheduled-2*' => Http::response([
                'data' => ['id' => 'post-scheduled-2', 'status' => 'canceled'],
            ], 200),
            'https://api.tebar.app/v1/posts*' => Http::response(['data' => [], 'next_cursor' => null], 200),
            'https://api.tebar.app/v1/accounts' => Http::response(['data' => []], 200),
        ]);

        $this->deleteJson('/api/posts/post-scheduled-2?account_ids=acc-2')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('post.status', 'canceled');

        Http::assertSent(fn ($req) => $req->method() === 'DELETE'
            && str_contains($req->url(), '/v1/posts/post-scheduled-2?account_ids=acc-2'));
    }

    public function test_bulk_cancel_posts_groups_targets_and_proxies_delete_to_tebar_api(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_test_key',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/posts/post-multi-1*' => Http::response([
                'data' => ['id' => 'post-multi-1', 'status' => 'canceled'],
            ], 200),
            'https://api.tebar.app/v1/posts/post-draft-3' => Http::response([
                'data' => ['id' => 'post-draft-3', 'status' => 'canceled'],
            ], 200),
            'https://api.tebar.app/v1/posts*' => Http::response(['data' => [], 'next_cursor' => null], 200),
            'https://api.tebar.app/v1/accounts' => Http::response(['data' => []], 200),
        ]);

        $this->postJson('/api/posts/bulk-cancel', [
            'items' => [
                ['post_id' => 'post-multi-1', 'account_id' => 'acc-1'],
                ['post_id' => 'post-multi-1', 'account_id' => 'acc-2'],
                ['post_id' => 'post-draft-3', 'account_id' => null],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('succeeded_count', 3)
            ->assertJsonPath('failed_count', 0);

        Http::assertSent(fn ($req) => $req->method() === 'DELETE'
            && str_contains($req->url(), '/v1/posts/post-multi-1?account_ids=acc-1%2Cacc-2'));
        Http::assertSent(fn ($req) => $req->method() === 'DELETE'
            && str_ends_with($req->url(), '/v1/posts/post-draft-3'));
    }

    public function test_posts_page_merges_local_aiograpi_schedules_and_supports_edit_and_cancel(): void
    {
        $user = User::query()->first();
        $ws = \App\Models\Workspace::query()->create([
            'id' => 'ws-local-sched',
            'name' => 'Local Sched Workspace',
            'owner_user_id' => $user->id,
        ]);
        session(['tebar_profile_id' => $ws->id]);

        $igConn = \App\Models\InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_sched_list',
            'username' => 'toko_ig_lokal',
            'status' => 'active',
        ]);

        $asset = \App\Models\MediaAsset::recordAsset([
            'stored_file' => 'sched_thumb.png',
            'disk_path' => 'gallery_uploads/sched_thumb.png',
            'original_name' => 'sched_thumb.png',
            'renamed_name' => 'sched_thumb.png',
            'mime_type' => 'image/png',
            'source_type' => 'manual_bulk',
        ]);

        $sched = \App\Models\RecurringPostSchedule::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'title' => 'Caption jadwal Aiograpi',
            'content' => 'Caption jadwal Aiograpi lengkap',
            'targets' => [[
                'account_id' => 'ig_priv:'.$igConn->id,
                'platform' => 'instagram',
                'publish_via' => 'aiograpi',
            ]],
            'media_asset_ids' => $asset ? [$asset->id] : [],
            'interval_minutes' => 0,
            'start_at' => now()->addDay(),
            'max_runs' => 1,
            'runs_count' => 0,
            'status' => \App\Models\RecurringPostSchedule::STATUS_ACTIVE,
            'next_run_at' => now()->addDay(),
        ]);

        // 1. Visible even without TEBAR_API_KEY configured
        config(['services.tebar.api_key' => null, 'services.tebar.profile_id' => $ws->id]);

        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonPath('source', 'local')
            ->assertJsonCount(1, 'posts')
            ->assertJsonPath('posts.0.post_id', 'local_sched:'.$sched->id)
            ->assertJsonPath('posts.0.publish_via_label', 'Aiograpi')
            ->assertJsonPath('posts.0.status', 'scheduled')
            ->assertJsonPath('posts.0.can_edit', true)
            ->assertJsonPath('posts.0.can_cancel', true);

        $this->get('/posts')
            ->assertOk()
            ->assertSee('Aiograpi')
            ->assertSee('Caption jadwal Aiograpi lengkap');

        // 2. Editable via PATCH /api/posts/local_sched:{id}
        $this->patchJson('/api/posts/local_sched:'.$sched->id, [
            'content' => 'Caption jadwal Aiograpi sudah diedit',
            'scheduled_at' => '2027-02-01T09:30',
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertSame('Caption jadwal Aiograpi sudah diedit', $sched->fresh()->content);

        // 3. Cancelable via DELETE /api/posts/local_sched:{id}
        $this->deleteJson('/api/posts/local_sched:'.$sched->id.'?account_ids=ig_priv:'.$igConn->id)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('post.status', 'canceled');

        $this->assertSame(\App\Models\RecurringPostSchedule::STATUS_CANCELED, $sched->fresh()->status);
        $this->assertNull($sched->fresh()->next_run_at);

        // 4. Completed Aiograpi schedule exposes permalink saved on RecurringPostRun
        $doneSched = \App\Models\RecurringPostSchedule::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'title' => 'Post Aiograpi selesai',
            'content' => 'Post Aiograpi sudah terbit dengan permalink',
            'targets' => [[
                'account_id' => 'ig_priv:'.$igConn->id,
                'platform' => 'instagram',
                'publish_via' => 'aiograpi',
            ]],
            'media_asset_ids' => $asset ? [$asset->id] : [],
            'interval_minutes' => 0,
            'start_at' => now()->subHour(),
            'max_runs' => 1,
            'runs_count' => 1,
            'status' => \App\Models\RecurringPostSchedule::STATUS_COMPLETED,
            'next_run_at' => null,
            'last_run_at' => now()->subHour(),
            'last_status' => 'success',
        ]);

        \App\Models\RecurringPostRun::query()->create([
            'schedule_id' => $doneSched->id,
            'workspace_id' => $ws->id,
            'status' => 'success',
            'summary' => 'Berhasil diposting via Aiograpi.',
            'results' => [
                'aiograpi_results' => [[
                    'ok' => true,
                    'account_id' => 'ig_priv:'.$igConn->id,
                    'username' => '@toko_ig_lokal',
                    'media_id' => '4064040714349500098_50768516423',
                    'permalink' => 'https://www.instagram.com/p/DhmX39bhtbC/',
                ]],
            ],
            'executed_at' => now()->subHour(),
        ]);

        $this->getJson('/api/posts?statuses=published')
            ->assertOk()
            ->assertJsonCount(1, 'posts')
            ->assertJsonPath('posts.0.post_id', 'local_sched:'.$doneSched->id)
            ->assertJsonPath('posts.0.is_published', true)
            ->assertJsonPath('posts.0.permalink', 'https://www.instagram.com/p/DhmX39bhtbC/')
            ->assertJsonPath('posts.0.media_asset_ids', $asset ? [$asset->id] : []);

        // 5. Editing a schedule with target-level content override updates visible copy cleanly
        $overrideSched = \App\Models\RecurringPostSchedule::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'title' => 'Caption awal',
            'content' => 'Caption awal',
            'targets' => [[
                'account_id' => 'ig_priv:'.$igConn->id,
                'platform' => 'instagram',
                'publish_via' => 'aiograpi',
                'content' => 'Override target lama',
                'options' => ['format' => 'feed'],
            ]],
            'media_asset_ids' => $asset ? [$asset->id] : [],
            'interval_minutes' => 0,
            'start_at' => now()->addDays(2),
            'max_runs' => 1,
            'runs_count' => 0,
            'status' => \App\Models\RecurringPostSchedule::STATUS_ACTIVE,
            'next_run_at' => now()->addDays(2),
        ]);

        $this->patchJson('/api/posts/local_sched:'.$overrideSched->id, [
            'content' => 'Override target baru',
            'account_id' => 'ig_priv:'.$igConn->id,
        ])->assertOk()->assertJsonPath('ok', true);

        $this->getJson('/api/posts?q=Override+target+baru')
            ->assertOk()
            ->assertJsonCount(1, 'posts')
            ->assertJsonPath('posts.0.content', 'Override target baru');

        // 6. Duplicating a local Aiograpi post (scheduled) creates a new local schedule with inherited media & options
        \Illuminate\Support\Facades\Storage::disk('local')->put('gallery_uploads/sched_thumb.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        ));
        config([
            'services.aiograpi.base_url' => 'https://aiograpi.test',
            'services.aiograpi.api_key' => 'aiograpi-test-key',
        ]);
        Http::fake([
            'https://aiograpi.test/api/upload/photo' => Http::response([
                'ok' => true,
                'result' => ['id' => 'media-dup-1', 'code' => 'DupCode99'],
            ], 200),
            'https://api.tebar.app/*' => Http::response([], 500),
        ]);

        $this->postJson('/api/posts/duplicate', [
            'source_post_id' => 'local_sched:'.$doneSched->id,
            'account_id' => 'ig_priv:'.$igConn->id,
            'publish_via' => 'aiograpi',
            'content' => 'Duplikat terjadwal Aiograpi',
            'account_ids' => ['ig_priv:'.$igConn->id],
            'scheduled_at' => '2027-03-01T14:00',
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertDatabaseHas('recurring_post_schedules', [
            'workspace_id' => $ws->id,
            'content' => 'Duplikat terjadwal Aiograpi',
            'status' => \App\Models\RecurringPostSchedule::STATUS_ACTIVE,
        ]);

        // 7. Duplicating a local Aiograpi post immediately dispatches via Aiograpi without calling api.tebar.app
        $this->postJson('/api/posts/duplicate', [
            'source_post_id' => 'local_sched:'.$doneSched->id,
            'account_id' => 'ig_priv:'.$igConn->id,
            'publish_via' => 'aiograpi',
            'content' => 'Duplikat langsung Aiograpi',
            'account_ids' => ['ig_priv:'.$igConn->id],
            'scheduled_at' => null,
        ])->assertOk()->assertJsonPath('ok', true);

        Http::assertSent(fn ($req) => $req->url() === 'https://aiograpi.test/api/upload/photo');
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'api.tebar.app/v1/posts'));
    }

    public function test_bulk_schedule_reschedules_all_scheduled_posts_across_tebar_and_local_aiograpi(): void
    {
        $user = User::query()->first();
        $ws = \App\Models\Workspace::query()->create([
            'id' => 'ws-bulk-resched',
            'name' => 'Bulk Reschedule WS',
            'owner_user_id' => $user->id,
        ]);
        session(['tebar_profile_id' => $ws->id]);

        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_resched',
            'services.tebar.profile_id' => $ws->id,
        ]);

        $igConn = \App\Models\InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_bulk_sched',
            'username' => 'akun_ig_resched',
            'status' => 'active',
        ]);

        $localSched1 = \App\Models\RecurringPostSchedule::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'title' => 'Lokal 1',
            'content' => 'Lokal 1',
            'targets' => [['account_id' => 'ig_priv:'.$igConn->id, 'platform' => 'instagram', 'publish_via' => 'aiograpi']],
            'interval_minutes' => 0,
            'start_at' => now()->addHour(),
            'max_runs' => 1,
            'status' => \App\Models\RecurringPostSchedule::STATUS_ACTIVE,
            'next_run_at' => now()->addHour(),
        ]);

        $localSched2 = \App\Models\RecurringPostSchedule::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'title' => 'Lokal 2',
            'content' => 'Lokal 2',
            'targets' => [['account_id' => 'ig_priv:'.$igConn->id, 'platform' => 'instagram', 'publish_via' => 'aiograpi']],
            'interval_minutes' => 0,
            'start_at' => now()->addHours(2),
            'max_runs' => 1,
            'status' => \App\Models\RecurringPostSchedule::STATUS_ACTIVE,
            'next_run_at' => now()->addHours(2),
        ]);

        $localPublished = \App\Models\RecurringPostSchedule::query()->create([
            'workspace_id' => $ws->id,
            'user_id' => $user->id,
            'title' => 'Sudah Selesai',
            'content' => 'Sudah Selesai',
            'targets' => [['account_id' => 'ig_priv:'.$igConn->id, 'platform' => 'instagram', 'publish_via' => 'aiograpi']],
            'interval_minutes' => 0,
            'start_at' => now()->subDay(),
            'max_runs' => 1,
            'runs_count' => 1,
            'status' => \App\Models\RecurringPostSchedule::STATUS_COMPLETED,
            'next_run_at' => null,
        ]);

        Http::fake([
            'https://api.tebar.app/v1/accounts' => Http::response(['data' => [
                ['id' => 'acc-tb-1', 'profile_id' => $ws->id, 'platform' => 'instagram', 'username' => 'toko_tebar', 'display_name' => 'Toko Tebar', 'status' => 'active'],
            ]], 200),
            'https://api.tebar.app/v1/posts/post-tb-sched-1' => Http::response(['data' => ['id' => 'post-tb-sched-1']], 200),
            'https://api.tebar.app/v1/posts*' => Http::response([
                'data' => [
                    [
                        'id' => 'post-tb-sched-1',
                        'content' => 'Post Tebar terjadwal',
                        'status' => 'scheduled',
                        'scheduled_at' => now()->addHours(3)->toIso8601String(),
                        'targets' => [['id' => 't1', 'account_id' => 'acc-tb-1', 'platform' => 'instagram', 'status' => 'pending']],
                    ],
                    [
                        'id' => 'post-tb-pub-1',
                        'content' => 'Post Tebar sudah terbit',
                        'status' => 'published',
                        'scheduled_at' => now()->subHours(2)->toIso8601String(),
                        'targets' => [['id' => 't2', 'account_id' => 'acc-tb-1', 'platform' => 'instagram', 'status' => 'published']],
                    ],
                ],
                'next_cursor' => null,
            ], 200),
        ]);

        $this->get('/posts')
            ->assertOk()
            ->assertDontSee('id="btn-open-bulk-schedule"', false)
            ->assertSee('id="posts-bulk-schedule-modal"', false)
            ->assertDontSee('for="bulk-sched-scope"', false)
            ->assertSee('id="posts-bulk-bar" hidden', false)
            ->assertSee('id="btn-posts-bulk-schedule-selected"', false);

        // Past start time rejected
        $this->postJson('/api/posts/bulk-schedule', [
            'scope' => 'all_scheduled',
            'start_at' => '2020-01-01T10:00',
            'interval_min' => 1,
            'interval_max' => 1,
            'interval_unit' => 'hours',
            'distribution_mode' => 'per_account',
        ])->assertStatus(422);

        // Valid per_account bulk reschedule of ALL scheduled posts (2 local Aiograpi + 1 Tebar scheduled; ignores completed/published)
        $this->postJson('/api/posts/bulk-schedule', [
            'scope' => 'all_scheduled',
            'start_at' => '2027-06-01T09:00',
            'interval_min' => 2,
            'interval_max' => 2,
            'interval_unit' => 'hours',
            'distribution_mode' => 'per_account',
            'order_mode' => 'existing',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total_targets', 3)
            ->assertJsonPath('succeeded_count', 3)
            ->assertJsonPath('failed_count', 0);

        $this->assertSame('2027-06-01 09:00', $localSched1->fresh()->next_run_at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->assertSame('2027-06-01 11:00', $localSched2->fresh()->next_run_at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->assertNull($localPublished->fresh()->next_run_at);

        Http::assertSent(fn ($req) => $req->method() === 'PATCH'
            && str_ends_with($req->url(), '/v1/posts/post-tb-sched-1')
            && str_contains((string) $req['scheduled_at'], '2027-06-01T09:00:00'));

        // Scope selected reschedules only selected posts sequentially
        $this->postJson('/api/posts/bulk-schedule', [
            'scope' => 'selected',
            'items' => [
                ['post_id' => 'local_sched:'.$localSched1->id, 'account_id' => 'ig_priv:'.$igConn->id, 'scheduled_ts' => 100],
                ['post_id' => 'local_sched:'.$localSched2->id, 'account_id' => 'ig_priv:'.$igConn->id, 'scheduled_ts' => 200],
            ],
            'start_at' => '2027-07-10T10:00',
            'interval_min' => 30,
            'interval_max' => 30,
            'interval_unit' => 'minutes',
            'distribution_mode' => 'sequential',
            'order_mode' => 'existing',
        ])
            ->assertOk()
            ->assertJsonPath('succeeded_count', 2);

        $this->assertSame('2027-07-10 10:00', $localSched1->fresh()->next_run_at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->assertSame('2027-07-10 10:30', $localSched2->fresh()->next_run_at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));
    }

    public function test_create_post_and_media_upload_endpoints_proxy_to_tebar_api(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_write_key',
            'services.tebar.profile_id' => 'prof-1',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/media/upload*' => Http::response([
                'id' => 'media-uuid-1',
                'type' => 'image',
            ], 201),
            'https://api.tebar.app/v1/posts*' => Http::response([
                'id' => 'post-new-1',
                'data' => [],
                'next_cursor' => null,
            ], 201),
            'https://api.tebar.app/v1/accounts/acc-pin/pinterest/boards' => Http::response([
                'data' => [
                    ['id' => 'board-1', 'name' => 'Inspirasi Kopi', 'privacy' => 'PUBLIC'],
                ],
            ], 200),
            'https://api.tebar.app/v1/accounts' => Http::response(['data' => []], 200),
        ]);

        $this->get('/posts/create')
            ->assertOk()
            ->assertSee('Buat post')
            ->assertSee('Konten sendiri')
            ->assertSee('Pratinjau')
            ->assertSee('Posting');

        $this->getJson('/api/accounts/acc-pin/pinterest-boards')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('boards.0.name', 'Inspirasi Kopi');

        $file = UploadedFile::fake()->image('promo.jpg');
        $this->postJson('/api/media/upload', ['file' => $file])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('media.id', 'media-uuid-1');

        $this->postJson('/api/posts', [
            'content' => 'Promo akhir pekan!',
            'targets' => [
                [
                    'account_id' => 'acc-1',
                    'content' => 'Versi Instagram khusus',
                    'options' => [
                        'format' => 'feed',
                        'first_comment' => 'Link di bio!',
                        'empty_field' => '',
                    ],
                ],
                [
                    'account_id' => 'acc-2',
                    'options' => [
                        'reply_control' => 'followers_only',
                        'is_made_with_ai' => true,
                    ],
                ],
            ],
            'media_ids' => ['media-uuid-1'],
            'scheduled_at' => '2026-12-08T09:00',
        ])->assertCreated()->assertJsonPath('ok', true);

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_contains($req->url(), '/v1/media/upload?name=promo.jpg')
            && $req->hasHeader('Tebar-Profile', 'prof-1'));

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_ends_with($req->url(), '/v1/posts')
            && $req->hasHeader('Idempotency-Key')
            && $req['content'] === 'Promo akhir pekan!'
            && count($req['targets']) === 2
            && $req['targets'][0]['content'] === 'Versi Instagram khusus'
            && $req['targets'][0]['options'] === ['format' => 'feed', 'first_comment' => 'Link di bio!']
            && $req['targets'][1]['options'] === ['reply_control' => 'followers_only', 'is_made_with_ai' => true]
            && $req['media_ids'] === ['media-uuid-1']);
    }

    public function test_video_media_upload_uses_extended_timeout_and_streams_preview(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_write_key',
            'services.tebar.profile_id' => 'prof-1',
            'services.tebar.timeout' => 15,
            'services.tebar.upload_timeout' => 180,
        ]);

        Http::fake([
            'https://api.tebar.app/v1/media/upload*' => Http::response([
                'id' => 'media-video-1',
                'type' => 'video',
            ], 201),
        ]);

        $client = app(\App\Services\TebarApiClient::class);
        $uploadReq = $client->buildRequest('tb_live_write_key', 'prof-1', 180);
        $this->assertSame(180, $uploadReq->getOptions()['timeout'] ?? null);
        $defaultReq = $client->buildRequest('tb_live_write_key', 'prof-1');
        $this->assertSame(15, $defaultReq->getOptions()['timeout'] ?? null);

        $client->uploadBinary('/media/upload', 'tb_live_write_key', 'prof-1', 'fake-video-bytes', [
            'name' => 'demo.mp4',
        ]);

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_contains($req->url(), '/v1/media/upload?name=demo.mp4'));

        $videoFile = UploadedFile::fake()->create('reel-promo.mp4', 2048, 'video/mp4');
        $res = $this->postJson('/api/media/upload', ['file' => $videoFile])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('media.id', 'media-video-1');

        $assetId = (int) $res->json('media_asset_id');
        $this->assertGreaterThan(0, $assetId);
        $asset = \App\Models\MediaAsset::query()->findOrFail($assetId);
        $this->assertSame('video/mp4', $asset->mime_type);

        $this->get(route('gallery.preview', $asset))
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp4');
    }

    public function test_posts_csv_export_returns_csv(): void
    {
        config(['services.tebar.api_key' => null]);

        $response = $this->get('/posts/export');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
    }

    public function test_posts_supports_cursor_pagination_and_limit_controls(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_test_key',
            'services.tebar.profile_id' => 'prof-1',
        ]);

        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/v1/accounts')) {
                return Http::response(['data' => []], 200);
            }

            if (str_contains($request->url(), '/v1/posts')) {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
                $cursor = $q['cursor'] ?? null;

                if ($cursor === 'cur_page_2') {
                    return Http::response([
                        'data' => [[
                            'id' => 'post-page-2',
                            'profile_id' => 'prof-1',
                            'content' => 'Postingan halaman kedua',
                            'type' => 'text',
                            'status' => 'published',
                            'targets' => [],
                        ]],
                        'next_cursor' => null,
                    ], 200);
                }

                return Http::response([
                    'data' => [[
                        'id' => 'post-page-1',
                        'profile_id' => 'prof-1',
                        'content' => 'Postingan halaman pertama',
                        'type' => 'text',
                        'status' => 'published',
                        'targets' => [],
                    ]],
                    'next_cursor' => 'cur_page_2',
                ], 200);
            }

            return Http::response([], 200);
        });

        $this->get('/posts?limit=25')
            ->assertOk()
            ->assertSee('Postingan halaman pertama')
            ->assertSee('Menampilkan 1 dari 2 post (Halaman 1)')
            ->assertSee('data-posts-page="1"', false)
            ->assertSee('data-posts-page="2"', false)
            ->assertDontSee('btn-posts-prev')
            ->assertDontSee('btn-posts-next')
            ->assertSee('id="posts-per-page"', false);

        $this->getJson('/api/posts?limit=25')
            ->assertOk()
            ->assertJsonPath('limit', 25)
            ->assertJsonPath('page', 1)
            ->assertJsonPath('known_pages', 2)
            ->assertJsonPath('start_row', 1)
            ->assertJsonPath('end_row', 1)
            ->assertJsonPath('total_label', '2')
            ->assertJsonPath('next_cursor', 'cur_page_2')
            ->assertJsonPath('posts.0.content', 'Postingan halaman pertama');

        $this->getJson('/api/posts?limit=25&page=2')
            ->assertOk()
            ->assertJsonPath('page', 2)
            ->assertJsonPath('start_row', 2)
            ->assertJsonPath('end_row', 2)
            ->assertJsonPath('total_label', '2')
            ->assertJsonPath('cursor', 'cur_page_2')
            ->assertJsonPath('next_cursor', null)
            ->assertJsonPath('posts.0.content', 'Postingan halaman kedua');

        // Selecting "Semua" (limit=all) aggregates all cursor pages
        $this->getJson('/api/posts?limit=all')
            ->assertOk()
            ->assertJsonPath('limit', 'all')
            ->assertJsonPath('known_pages', 1)
            ->assertJsonPath('has_more_pages', false)
            ->assertJsonPath('total_label', '2')
            ->assertJsonCount(2, 'posts')
            ->assertJsonPath('posts.0.content', 'Postingan halaman pertama')
            ->assertJsonPath('posts.1.content', 'Postingan halaman kedua');
    }

    public function test_posts_server_side_filter_for_unscheduled_and_status_across_pages(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_test_key',
            'services.tebar.profile_id' => 'prof-1',
        ]);

        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/v1/accounts')) {
                return Http::response(['data' => []], 200);
            }

            if (str_contains($request->url(), '/v1/posts')) {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
                $cursor = $q['cursor'] ?? null;

                if ($cursor === 'cur_p2') {
                    return Http::response([
                        'data' => [
                            [
                                'id' => 'post-pub-no-sched',
                                'profile_id' => 'prof-1',
                                'content' => 'Terbit langsung tanpa jadwal',
                                'type' => 'text',
                                'status' => 'published',
                                'scheduled_at' => null,
                                'targets' => [['id' => 't2', 'account_id' => 'a1', 'platform' => 'instagram', 'status' => 'published']],
                            ],
                            [
                                'id' => 'post-draft-1',
                                'profile_id' => 'prof-1',
                                'content' => 'Draft belum dijadwalkan',
                                'type' => 'text',
                                'status' => 'draft',
                                'scheduled_at' => null,
                                'targets' => [['id' => 't3', 'account_id' => 'a1', 'platform' => 'threads', 'status' => 'pending']],
                            ],
                        ],
                        'next_cursor' => null,
                    ], 200);
                }

                return Http::response([
                    'data' => [[
                        'id' => 'post-sched-1',
                        'profile_id' => 'prof-1',
                        'content' => 'Post terjadwal halaman satu',
                        'type' => 'text',
                        'status' => 'scheduled',
                        'scheduled_at' => '2026-12-30T10:00:00Z',
                        'targets' => [['id' => 't1', 'account_id' => 'a1', 'platform' => 'instagram', 'status' => 'pending']],
                    ]],
                    'next_cursor' => 'cur_p2',
                ], 200);
            }

            return Http::response([], 200);
        });

        // Filter unscheduled returns BOTH page-2 items (published & draft) and excludes scheduled post
        $this->getJson('/api/posts?schedules=unscheduled')
            ->assertOk()
            ->assertJsonPath('known_total_rows', 2)
            ->assertJsonCount(2, 'posts')
            ->assertJsonPath('posts.0.schedule_state', 'unscheduled')
            ->assertJsonPath('posts.1.schedule_state', 'unscheduled');

        // Filter statuses=draft finds draft even though page 1 only has scheduled posts
        $this->getJson('/api/posts?statuses=draft')
            ->assertOk()
            ->assertJsonCount(1, 'posts')
            ->assertJsonPath('posts.0.content', 'Draft belum dijadwalkan');

        // counts_only returns full cross-page counts for Filter modal
        $this->getJson('/api/posts?counts_only=1')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('filter_counts.schedules.scheduled', 1)
            ->assertJsonPath('filter_counts.schedules.unscheduled', 2)
            ->assertJsonPath('filter_counts.statuses.draft', 1)
            ->assertJsonPath('filter_counts.statuses.published', 1);
    }

    public function test_posts_create_uploads_and_publishes_via_standalone_aiograpi_without_tebar_key(): void
    {
        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_post_key',
        ]);

        $ws = \App\Models\Workspace::query()->create([
            'id' => 'ws-post-aio',
            'name' => 'WS Post Aiograpi',
            'is_default' => true,
        ]);
        $this->session(['tebar_profile_id' => $ws->id]);

        $conn = \App\Models\InstagramConnection::query()->create([
            'user_id' => auth()->id(),
            'workspace_id' => $ws->id,
            'session_name' => 'ig_post_sender',
            'ig_user_id' => '7001',
            'username' => 'toko_seragam_ig',
            'display_name' => 'Toko Seragam IG',
            'status' => 'active',
            'connected_at' => now(),
        ]);

        // Upload photo without TEBAR_API_KEY succeeds cleanly as local:<id> MediaAsset
        $photo = UploadedFile::fake()->image('katalog-ig.jpg', 800, 800);
        $up = $this->postJson('/api/media/upload', ['file' => $photo])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tebar_uploaded', false);

        $assetId = (int) $up->json('media_asset_id');
        $this->assertSame('local:'.$assetId, $up->json('media.id'));

        Http::fake([
            'https://aiograpi.nams.my.id/api/upload/photo' => Http::response([
                'ok' => true,
                'result' => ['id' => '333444555_7001', 'code' => 'CxyzAbc123'],
            ], 200),
            'https://aiograpi.nams.my.id/api/call/media_comment' => Http::response([
                'ok' => true,
                'result' => ['pk' => 'comment_1'],
            ], 200),
        ]);

        // Scheduling (mode Jadwalkan) is queued via server scheduler for Aiograpi route
        $this->postJson('/api/posts', [
            'content' => 'Post terjadwal untuk Aiograpi',
            'media_ids' => ['local:'.$assetId],
            'media_asset_ids' => [$assetId],
            'targets' => [[
                'account_id' => $conn->syntheticAccountId(),
                'publish_via' => 'aiograpi',
            ]],
            'scheduled_at' => '2026-12-30T10:00',
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('is_one_time_scheduled', true);

        // Immediate publish routes to /api/upload/photo + first_comment via /api/call/media_comment
        $this->postJson('/api/posts', [
            'content' => 'Katalog seragam terbaru siap kirim!',
            'media_ids' => ['local:'.$assetId],
            'media_asset_ids' => [$assetId],
            'targets' => [[
                'account_id' => $conn->syntheticAccountId(),
                'publish_via' => 'aiograpi',
                'options' => [
                    'format' => 'feed',
                    'first_comment' => 'Pemesanan WA di bio ya Kak!',
                ],
            ]],
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tebar_dispatched', false)
            ->assertJsonPath('aiograpi_results.0.ok', true)
            ->assertJsonPath('aiograpi_results.0.endpoint', '/api/upload/photo')
            ->assertJsonPath('aiograpi_results.0.permalink', 'https://www.instagram.com/p/CxyzAbc123/');

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_ends_with($req->url(), '/api/upload/photo')
            && $req->hasHeader('X-API-Key', 'aio_post_key'));

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_ends_with($req->url(), '/api/call/media_comment')
            && data_get($req->data(), 'kwargs.media_id') === '333444555_7001'
            && data_get($req->data(), 'kwargs.text') === 'Pemesanan WA di bio ya Kak!');
    }

    public function test_posts_create_splits_dual_instagram_via_aiograpi_and_threads_via_tebar_and_lazily_uploads_local_media(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_write_key',
            'services.tebar.profile_id' => 'ws-split-1',
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_post_key',
        ]);

        $ws = \App\Models\Workspace::query()->create([
            'id' => 'ws-split-1',
            'name' => 'WS Split',
            'is_default' => true,
        ]);
        $this->session(['tebar_profile_id' => $ws->id]);

        $conn = \App\Models\InstagramConnection::query()->create([
            'user_id' => auth()->id(),
            'workspace_id' => $ws->id,
            'tebar_account_id' => 'acc-ig-dual',
            'session_name' => 'ig_dual_split',
            'ig_user_id' => '8001',
            'username' => 'seragammalang',
            'display_name' => 'Seragam Malang',
            'status' => 'active',
            'connected_at' => now(),
        ]);

        Http::fake([
            'https://api.tebar.app/v1/accounts' => Http::response([
                'data' => [
                    [
                        'id' => 'acc-ig-dual',
                        'profile_id' => $ws->id,
                        'platform' => 'instagram',
                        'username' => 'seragammalang',
                        'display_name' => 'Seragam Malang',
                        'status' => 'active',
                    ],
                    [
                        'id' => 'acc-th-1',
                        'profile_id' => $ws->id,
                        'platform' => 'threads',
                        'username' => 'seragammalang',
                        'display_name' => 'Seragam Malang Threads',
                        'status' => 'active',
                    ],
                ],
            ], 200),
            'https://api.tebar.app/v1/media/upload*' => Http::response([
                'id' => 'tebar-lazy-video-1',
                'type' => 'video',
            ], 201),
            'https://api.tebar.app/v1/posts*' => Http::response([
                'id' => 'post-split-1',
                'data' => [],
                'next_cursor' => null,
            ], 201),
            'https://aiograpi.nams.my.id/api/upload/clip' => Http::response([
                'ok' => true,
                'result' => ['id' => 'reel_999', 'code' => 'CreelSplit99'],
            ], 200),
        ]);

        // Upload video with skip_tebar=1 (e.g. uploaded while only Aiograpi was selected)
        $video = UploadedFile::fake()->create('reels-promo.mp4', 1024, 'video/mp4');
        $up = $this->postJson('/api/media/upload', ['file' => $video, 'skip_tebar' => 1])
            ->assertCreated()
            ->assertJsonPath('tebar_uploaded', false);

        $assetId = (int) $up->json('media_asset_id');

        // Submit combined targets: Dual IG routed via Aiograpi (Reels) + Threads routed via Tebar (lazily uploads asset to Tebar!)
        $this->postJson('/api/posts', [
            'content' => 'Video proses produksi konveksi hari ini',
            'media_ids' => ['local:'.$assetId],
            'media_asset_ids' => [$assetId],
            'targets' => [
                [
                    'account_id' => 'acc-ig-dual',
                    'publish_via' => 'aiograpi',
                    'options' => ['format' => 'feed', 'video_as' => 'clip'],
                ],
                [
                    'account_id' => 'acc-th-1',
                    'options' => ['reply_control' => 'everyone'],
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tebar_dispatched', true)
            ->assertJsonPath('aiograpi_results.0.ok', true)
            ->assertJsonPath('aiograpi_results.0.endpoint', '/api/upload/clip');

        // Tebar API received ONLY acc-th-1 target and lazily uploaded media_ids ['tebar-lazy-video-1']
        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_ends_with($req->url(), '/v1/posts')
            && count($req['targets']) === 1
            && $req['targets'][0]['account_id'] === 'acc-th-1'
            && $req['media_ids'] === ['tebar-lazy-video-1']);

        // Aiograpi received Reels upload
        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_ends_with($req->url(), '/api/upload/clip'));
    }

    public function test_posts_create_publishes_multi_media_carousel_via_aiograpi_album_upload(): void
    {
        config([
            'services.tebar.api_key' => null,
            'services.aiograpi.base_url' => 'https://aiograpi.nams.my.id',
            'services.aiograpi.api_key' => 'aio_album_key',
        ]);

        $ws = \App\Models\Workspace::query()->create([
            'id' => 'ws-album-1',
            'name' => 'WS Album',
            'is_default' => true,
        ]);
        $this->session(['tebar_profile_id' => $ws->id]);

        $conn = \App\Models\InstagramConnection::query()->create([
            'user_id' => auth()->id(),
            'workspace_id' => $ws->id,
            'session_name' => 'ig_album_sender',
            'ig_user_id' => '8088',
            'username' => 'toko_carousel',
            'display_name' => 'Toko Carousel',
            'status' => 'active',
            'connected_at' => now(),
        ]);

        $slide1 = $this->postJson('/api/media/upload', ['file' => UploadedFile::fake()->image('slide-1.jpg')])
            ->assertCreated()
            ->json('media_asset_id');
        $slide2 = $this->postJson('/api/media/upload', ['file' => UploadedFile::fake()->image('slide-2.jpg')])
            ->assertCreated()
            ->json('media_asset_id');

        Http::fake([
            'https://aiograpi.nams.my.id/api/upload/album' => Http::response([
                'ok' => true,
                'result' => ['id' => 'album_777', 'code' => 'Calbum777'],
            ], 200),
        ]);

        // Story still rejects >1 media
        $this->postJson('/api/posts', [
            'content' => '',
            'media_ids' => ['local:'.$slide1, 'local:'.$slide2],
            'media_asset_ids' => [(int) $slide1, (int) $slide2],
            'targets' => [[
                'account_id' => $conn->syntheticAccountId(),
                'publish_via' => 'aiograpi',
                'options' => ['format' => 'story'],
            ]],
        ])->assertStatus(422);

        // Feed with 2+ media routes to /api/upload/album with multiple 'files' parts
        $this->postJson('/api/posts', [
            'content' => 'Carousel koleksi seragam sekolah',
            'media_ids' => ['local:'.$slide1, 'local:'.$slide2],
            'media_asset_ids' => [(int) $slide1, (int) $slide2],
            'targets' => [[
                'account_id' => $conn->syntheticAccountId(),
                'publish_via' => 'aiograpi',
                'options' => ['format' => 'feed'],
            ]],
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tebar_dispatched', false)
            ->assertJsonPath('aiograpi_results.0.ok', true)
            ->assertJsonPath('aiograpi_results.0.endpoint', '/api/upload/album')
            ->assertJsonPath('aiograpi_results.0.permalink', 'https://www.instagram.com/p/Calbum777/');

        Http::assertSent(function ($req) {
            if ($req->method() !== 'POST' || ! str_ends_with($req->url(), '/api/upload/album')) {
                return false;
            }
            $data = $req->data();
            $fileParts = collect($data)->where('name', 'files');

            return $fileParts->count() === 2;
        });
    }

    public function test_posts_create_forwards_instagram_reel_cover_media_id_and_thumb_offset_ms(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_reel_cover',
            'services.tebar.profile_id' => 'prof-reel',
        ]);

        // Upload cover image locally only first (skip_tebar=1) so store() exercises lazy upload of local:<id>
        $coverAssetId = $this->postJson('/api/media/upload', [
            'file' => UploadedFile::fake()->image('reel-cover.jpg', 1080, 1920),
            'skip_tebar' => '1',
        ])->assertCreated()
            ->json('media_asset_id');

        Http::fake([
            'https://api.tebar.app/v1/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => 'acc-ig-reel',
                        'profile_id' => 'prof-reel',
                        'platform' => 'instagram',
                        'username' => 'toko_reel',
                        'display_name' => 'Toko Reel IG',
                        'status' => 'active',
                    ],
                    [
                        'id' => 'acc-ig-reel-2',
                        'profile_id' => 'prof-reel',
                        'platform' => 'instagram',
                        'username' => 'toko_reel_2',
                        'display_name' => 'Toko Reel IG 2',
                        'status' => 'active',
                    ],
                ],
            ], 200),
            'https://api.tebar.app/v1/media/upload*' => Http::response([
                'data' => ['id' => 'tebar-cover-991'],
            ], 201),
            'https://api.tebar.app/v1/posts*' => Http::response([
                'data' => ['id' => 'post-reel-100', 'status' => 'scheduled'],
            ], 201),
        ]);

        $this->postJson('/api/posts', [
            'content' => 'Reels produk baru dengan cover kustom',
            'media_ids' => ['tebar-video-123'],
            'targets' => [
                [
                    'account_id' => 'acc-ig-reel',
                    'publish_via' => 'tebar',
                    'options' => [
                        'format' => 'feed',
                        'share_to_feed' => true,
                        'reel_cover_mode' => 'custom',
                        'cover_media_id' => 'local:'.$coverAssetId,
                        'cover_media_asset_id' => $coverAssetId,
                        'cover_name' => 'reel-cover.jpg',
                        'cover_preview_url' => 'https://tebar.test/api/gallery/'.$coverAssetId.'/preview',
                    ],
                ],
                [
                    'account_id' => 'acc-ig-reel-2',
                    'publish_via' => 'tebar',
                    'options' => [
                        'format' => 'feed',
                        'reel_cover_mode' => 'offset',
                        'thumb_offset_ms' => '4500',
                    ],
                ],
            ],
            'scheduled_at' => '2026-12-30T11:00',
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tebar_dispatched', true);

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_contains($req->url(), '/v1/media/upload?name=reel-cover.jpg'));

        Http::assertSent(function ($req) {
            if ($req->method() !== 'POST' || ! str_ends_with($req->url(), '/v1/posts')) {
                return false;
            }
            $t0 = $req['targets'][0]['options'] ?? [];
            $t1 = $req['targets'][1]['options'] ?? [];

            return ($t0['cover_media_id'] ?? null) === 'tebar-cover-991'
                && ! array_key_exists('reel_cover_mode', $t0)
                && ! array_key_exists('cover_name', $t0)
                && ! array_key_exists('cover_preview_url', $t0)
                && ! array_key_exists('cover_media_asset_id', $t0)
                && ($t1['thumb_offset_ms'] ?? null) === 4500;
        });
    }
}
