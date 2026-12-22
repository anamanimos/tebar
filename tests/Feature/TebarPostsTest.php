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
            ->assertJsonPath('posts.0.permalink', 'https://instagram.com/p/abc123')
            ->assertJsonPath('posts.1.id', 'post-multi-1::tgt-th')
            ->assertJsonPath('posts.1.post_id', 'post-multi-1')
            ->assertJsonPath('posts.1.platform', 'threads')
            ->assertJsonPath('posts.1.content', 'Versi khusus Threads')
            ->assertJsonPath('posts.1.is_published', false)
            ->assertJsonPath('posts.1.can_edit', true)
            ->assertJsonPath('posts.1.permalink', null);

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

        // Schedule-only inline edit works without resending content
        $this->patchJson('/api/posts/post-scheduled-2', [
            'scheduled_at' => '2026-12-07T14:30',
        ])->assertOk()->assertJsonPath('ok', true);

        $this->postJson('/api/posts/duplicate', [
            'content' => 'Konten duplikat',
            'account_ids' => ['acc-1'],
        ])->assertOk()->assertJsonPath('ok', true);

        Http::assertSent(fn ($req) => $req->method() === 'PATCH' && str_ends_with($req->url(), '/v1/posts/post-scheduled-2'));
        Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v1/posts') && $req->hasHeader('Idempotency-Key'));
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

    public function test_posts_csv_export_returns_csv(): void
    {
        config(['services.tebar.api_key' => null]);

        $response = $this->get('/posts/export');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
    }

    public function test_posts_page_paginates_all_pages_via_next_cursor(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_page_key',
            'services.tebar.profile_id' => 'prof-1',
        ]);

        $buildPosts = function (int $start, int $count): array {
            $items = [];
            for ($i = $start; $i < $start + $count; $i++) {
                $items[] = [
                    'id' => "post-{$i}",
                    'profile_id' => 'prof-1',
                    'content' => "Konten #{$i}",
                    'type' => 'image',
                    'status' => 'scheduled',
                    'scheduled_at' => '2026-12-08T10:00:00+07:00',
                    'created_at' => '2026-12-07T10:00:00+07:00',
                    'media' => [],
                    'targets' => [[
                        'id' => "tgt-{$i}",
                        'account_id' => 'acc-1',
                        'platform' => 'instagram',
                        'username' => 'toko',
                        'display_name' => 'Toko IG',
                        'status' => 'pending',
                    ]],
                ];
            }

            return $items;
        };

        Http::fake([
            'https://api.tebar.app/v1/accounts*' => Http::response(['data' => []], 200),
            'https://api.tebar.app/v1/posts*' => function ($req) use ($buildPosts) {
                parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $q);
                if (($q['cursor'] ?? '') === 'cursor-page-2') {
                    return Http::response([
                        'data' => $buildPosts(51, 39),
                        'next_cursor' => null,
                    ], 200);
                }

                return Http::response([
                    'data' => $buildPosts(1, 50),
                    'next_cursor' => 'cursor-page-2',
                ], 200);
            },
        ]);

        $this->getJson('/api/posts?refresh=1')
            ->assertOk()
            ->assertJsonPath('source', 'live')
            ->assertJsonCount(89, 'posts');
    }

    public function test_posts_bulk_schedule_updates_multiple_posts_via_patch(): void
    {
        config([
            'services.tebar.base_url' => 'https://api.tebar.app/v1',
            'services.tebar.api_key' => 'tb_live_bulk_sched',
            'services.tebar.profile_id' => 'prof-1',
        ]);

        Http::fake([
            'https://api.tebar.app/v1/accounts*' => Http::response(['data' => []], 200),
            'https://api.tebar.app/v1/posts*' => function ($req) {
                if ($req->method() === 'PATCH') {
                    return Http::response(['data' => ['id' => basename((string) parse_url($req->url(), PHP_URL_PATH))]], 200);
                }

                return Http::response(['data' => []], 200);
            },
        ]);

        $this->get('/posts')
            ->assertOk()
            ->assertSee('btn-posts-bulk-schedule-top')
            ->assertSee('posts-bulk-schedule-modal')
            ->assertSee('posts-pagination-controls')
            ->assertSee('posts-per-page');

        $this->postJson('/api/posts/bulk-schedule', [
            'items' => [
                ['post_id' => 'post-101', 'scheduled_at' => '2026-12-09T09:00'],
                ['post_id' => 'post-102', 'scheduled_at' => '2026-12-09T10:30'],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('updated_count', 2)
            ->assertJsonPath('failed_count', 0);

        Http::assertSent(fn ($req) => $req->method() === 'PATCH'
            && str_ends_with($req->url(), '/v1/posts/post-101')
            && str_contains((string) ($req['scheduled_at'] ?? ''), '2026-12-09T09:00:00+07:00'));

        Http::assertSent(fn ($req) => $req->method() === 'PATCH'
            && str_ends_with($req->url(), '/v1/posts/post-102')
            && str_contains((string) ($req['scheduled_at'] ?? ''), '2026-12-09T10:30:00+07:00'));
    }
}
