<?php

namespace Tests\Feature;

use App\Models\InstagramConnection;
use App\Models\MediaAsset;
use App\Models\RecurringPostRun;
use App\Models\RecurringPostSchedule;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappConnection;
use App\Models\Workspace;
use App\Services\RecurringPostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TebarRecurringPostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.tebar.api_key' => null]);
        config(['services.gowa.base_url' => 'https://gowa.test']);
        config(['services.aiograpi.base_url' => 'https://aiograpi.test']);
        config(['services.aiograpi.api_key' => 'aio-test-key']);
    }

    public function test_recurring_schedule_validation_rejects_invalid_start_or_end(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create(['id' => 'ws-rec-val', 'name' => 'Test WS', 'owner_id' => $user->id]);
        $this->actingAs($user);
        $this->session(['tebar_profile_id' => $ws->id]);

        $this->postJson('/api/posts', [
            'content' => 'Promo Status WA',
            'targets' => [['account_id' => 'wa:1']],
            'publish_mode' => 'recurring',
            'recurring' => [
                'start_at' => '',
                'interval_value' => 24,
                'interval_unit' => 'hours',
                'limit_type' => 'max_runs',
                'max_runs' => 5,
            ],
        ])->assertStatus(422);

        $this->postJson('/api/posts', [
            'content' => 'Promo Status WA',
            'targets' => [['account_id' => 'wa:1']],
            'publish_mode' => 'recurring',
            'recurring' => [
                'start_at' => '2026-12-30T10:00',
                'interval_value' => 24,
                'interval_unit' => 'hours',
                'limit_type' => 'end_at',
                'end_at' => '2026-12-30T09:00',
            ],
        ])->assertStatus(422);
    }

    public function test_recurring_wa_status_and_ig_story_schedule_runs_and_stops_at_max_runs(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create(['id' => 'ws-rec-1', 'name' => 'Seragam Malang', 'owner_id' => $user->id]);

        Setting::setMany([
            'gowa.base_url' => 'https://gowa.test',
            'aiograpi.base_url' => 'https://aiograpi.test',
            'aiograpi.api_key' => 'aio-test-key',
        ], 0);

        $wa = WhatsappConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'device_id' => 'dev-wa-1',
            'display_name' => 'WA Promo',
            'phone' => '6281234567890',
            'status' => 'active',
        ]);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_seragam_story',
            'username' => 'seragammalang',
            'status' => 'active',
        ]);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        Storage::disk('local')->put('media-test/story.png', $pngBytes);
        $asset = MediaAsset::recordAsset([
            'asset_id' => 'story-asset-1',
            'stored_file' => 'story.png',
            'disk_path' => 'media-test/story.png',
            'original_name' => 'story.png',
            'renamed_name' => 'story.png',
            'mime_type' => 'image/png',
            'file_size' => strlen($pngBytes),
            'width' => 1,
            'height' => 1,
            'source_type' => 'manual_single',
        ], $pngBytes);

        $this->actingAs($user);
        $this->session(['tebar_profile_id' => $ws->id]);

        // Composer page includes recurring UI controls
        $this->get('/posts/create')
            ->assertOk()
            ->assertSee('data-composer-mode="recurring"', false)
            ->assertSee('composer-recurring-start', false)
            ->assertSee('composer-recurring-limit-type', false);

        $startWib = now()->setTimezone('Asia/Jakarta')->addMinutes(30)->format('Y-m-d\TH:i');

        $createRes = $this->postJson('/api/posts', [
            'content' => 'Promo Seragam Sekolah!',
            'media_asset_ids' => [$asset->id],
            'targets' => [
                ['account_id' => 'wa:'.$wa->id],
                ['account_id' => 'ig_priv:'.$ig->id, 'publish_via' => 'aiograpi', 'options' => ['format' => 'story']],
            ],
            'publish_mode' => 'recurring',
            'recurring' => [
                'start_at' => $startWib,
                'interval_value' => 24,
                'interval_unit' => 'hours',
                'limit_type' => 'max_runs',
                'max_runs' => 2,
            ],
        ])->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('is_recurring', true)
            ->assertJsonPath('schedule.interval_minutes', 1440)
            ->assertJsonPath('schedule.max_runs', 2)
            ->assertJsonPath('schedule.runs_count', 0)
            ->assertJsonPath('schedule.status', 'active');

        $scheduleId = (int) $createRes->json('schedule.id');

        Http::fake([
            'https://gowa.test/send/image' => Http::response(['results' => ['message_id' => 'wa-msg-1']], 200),
            'https://aiograpi.test/api/upload/story' => Http::response(['media_id' => 'ig-story-1', 'ok' => true], 200),
        ]);

        /** @var RecurringPostService $svc */
        $svc = app(RecurringPostService::class);

        // Run #1 at start_at + 1 min
        $dueAt1 = now()->addMinutes(31);
        $sum1 = $svc->processDueSchedules($dueAt1);
        $this->assertSame(1, $sum1['processed']);
        $this->assertSame(1, $sum1['succeeded']);
        $this->assertSame(0, $sum1['completed']);

        $schedAfter1 = RecurringPostSchedule::query()->findOrFail($scheduleId);
        $this->assertSame(1, $schedAfter1->runs_count);
        $this->assertSame('active', $schedAfter1->status);
        $this->assertSame('success', $schedAfter1->last_status);
        $this->assertNotNull($schedAfter1->next_run_at);

        // Run #2 at next_run_at -> reaches max_runs=2 and completes
        $dueAt2 = $schedAfter1->next_run_at->copy()->addMinute();
        $sum2 = $svc->processDueSchedules($dueAt2);
        $this->assertSame(1, $sum2['processed']);
        $this->assertSame(1, $sum2['succeeded']);
        $this->assertSame(1, $sum2['completed']);

        $schedAfter2 = RecurringPostSchedule::query()->findOrFail($scheduleId);
        $this->assertSame(2, $schedAfter2->runs_count);
        $this->assertSame('completed', $schedAfter2->status);
        $this->assertNull($schedAfter2->next_run_at);
        $this->assertSame(2, RecurringPostRun::query()->where('schedule_id', $scheduleId)->count());

        // Check /logs shows recurring post runs under category=recurring_post
        $this->get('/logs?category=recurring_post')
            ->assertOk()
            ->assertSee('Promo Seragam Sekolah!')
            ->assertSee('WA Promo');
    }

    public function test_recurring_schedule_can_be_paused_resumed_deleted_and_stops_at_end_at(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create(['id' => 'ws-rec-2', 'name' => 'Test WS 2', 'owner_id' => $user->id]);
        $this->actingAs($user);
        $this->session(['tebar_profile_id' => $ws->id]);

        $startWib = now()->setTimezone('Asia/Jakarta')->addHour()->format('Y-m-d\TH:i');
        $endWib = now()->setTimezone('Asia/Jakarta')->addHours(2)->format('Y-m-d\TH:i');

        $res = $this->postJson('/api/posts', [
            'content' => 'Status Text Berulang',
            'targets' => [['account_id' => 'wa:99']],
            'publish_mode' => 'recurring',
            'recurring' => [
                'start_at' => $startWib,
                'interval_value' => 12,
                'interval_unit' => 'hours',
                'limit_type' => 'end_at',
                'end_at' => $endWib,
            ],
        ])->assertStatus(201);

        $id = (int) $res->json('schedule.id');

        // List recurring schedules
        $this->getJson('/api/posts/recurring')
            ->assertOk()
            ->assertJsonPath('schedules.0.id', $id);

        // Toggle pause
        $this->postJson("/api/posts/recurring/{$id}/toggle")
            ->assertOk()
            ->assertJsonPath('schedule.status', 'paused');

        // Toggle resume
        $this->postJson("/api/posts/recurring/{$id}/toggle")
            ->assertOk()
            ->assertJsonPath('schedule.status', 'active');

        // Delete
        $this->deleteJson("/api/posts/recurring/{$id}")
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseMissing('recurring_post_schedules', ['id' => $id]);
    }

    public function test_one_time_jadwalkan_mode_works_with_aiograpi_and_executes_at_scheduled_time(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $ws = Workspace::query()->create(['id' => 'ws-rec-3', 'name' => 'Jadwal 1x IG', 'owner_id' => $user->id]);

        Setting::setMany([
            'aiograpi.base_url' => 'https://aiograpi.test',
            'aiograpi.api_key' => 'aio-test-key',
        ], 0);

        $ig = InstagramConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => $ws->id,
            'session_name' => 'ig_sched_1x',
            'username' => 'sevencolssport',
            'status' => 'active',
        ]);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        Storage::disk('local')->put('media-test/feed-1x.png', $pngBytes);
        $asset = MediaAsset::recordAsset([
            'asset_id' => 'feed-1x-1',
            'stored_file' => 'feed-1x.png',
            'disk_path' => 'media-test/feed-1x.png',
            'original_name' => 'feed-1x.png',
            'renamed_name' => 'feed-1x.png',
            'mime_type' => 'image/png',
            'file_size' => strlen($pngBytes),
            'width' => 1,
            'height' => 1,
            'source_type' => 'manual_single',
        ], $pngBytes);

        $this->actingAs($user);
        $this->session(['tebar_profile_id' => $ws->id]);

        $scheduledWib = now()->setTimezone('Asia/Jakarta')->addMinutes(20)->format('Y-m-d\TH:i');

        $res = $this->postJson('/api/posts', [
            'content' => 'Post Terjadwal 1x Aiograpi',
            'media_asset_ids' => [$asset->id],
            'targets' => [
                ['account_id' => 'ig_priv:'.$ig->id, 'publish_via' => 'aiograpi', 'options' => ['format' => 'feed']],
            ],
            'publish_mode' => 'schedule',
            'scheduled_at' => $scheduledWib,
        ])->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('is_one_time_scheduled', true)
            ->assertJsonPath('schedule.interval_minutes', 0)
            ->assertJsonPath('schedule.max_runs', 1)
            ->assertJsonPath('schedule.interval_label', 'Jadwal 1x (Sekali Terbit)')
            ->assertJsonPath('schedule.status', 'active');

        $scheduleId = (int) $res->json('schedule.id');

        Http::fake([
            'https://aiograpi.test/api/upload/photo' => Http::response([
                'ok' => true,
                'result' => ['id' => 'ig-photo-1x', 'code' => 'C_1X_ABC'],
            ], 200),
        ]);

        /** @var RecurringPostService $svc */
        $svc = app(RecurringPostService::class);
        $sum = $svc->processDueSchedules(now()->addMinutes(21));

        $this->assertSame(1, $sum['processed']);
        $this->assertSame(1, $sum['succeeded']);
        $this->assertSame(1, $sum['completed']);

        $after = RecurringPostSchedule::query()->findOrFail($scheduleId);
        $this->assertSame(1, $after->runs_count);
        $this->assertSame('completed', $after->status);
        $this->assertNull($after->next_run_at);

        $this->get('/logs?category=recurring_post')
            ->assertOk()
            ->assertSee('Post Terjadwal 1x Aiograpi')
            ->assertSee('Jadwal 1x (Sekali Terbit)');
    }
}
