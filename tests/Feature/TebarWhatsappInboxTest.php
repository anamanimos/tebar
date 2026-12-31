<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WhatsappConnection;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TebarWhatsappInboxTest extends TestCase
{
    use RefreshDatabase;

    private function makeWorkspaceUser(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_inbox_page_renders_sidebar_interaksi_and_inbox(): void
    {
        Http::fake([
            '*/v1/overview*' => Http::response(['ok' => true, 'workspace' => ['id' => 'ws-main', 'name' => 'Workspace Utama']], 200),
        ]);

        $user = $this->makeWorkspaceUser();

        $response = $this->actingAs($user)->get('/inbox');
        $response->assertOk();
        $response->assertSee('Interaksi');
        $response->assertSee('Inbox');
        $response->assertSee('Belum selesai');
        $response->assertSee('Butuh kamu');
        $response->assertSee('Selesai');
        $response->assertSeeInOrder([
            'id="sidebar-publikasi-group"',
            'id="sidebar-interaksi-group"',
            'id="interaksi-submenu"',
            'Automation',
            'Template',
            'Agent',
            'Kontak WhatsApp',
        ], false);
    }

    public function test_gowa_webhook_stores_incoming_message_and_reply_sends_via_gowa(): void
    {
        $user = $this->makeWorkspaceUser();
        $connection = WhatsappConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => 'ws-main',
            'device_id' => 'dev-inbox-1',
            'display_name' => 'CS Kipa',
            'phone' => '628111111111',
            'status' => 'active',
        ]);

        $webhookRes = $this->postJson('/webhooks/gowa', [
            'event' => 'message',
            'device_id' => 'dev-inbox-1',
            'payload' => [
                'id' => 'wamid-101',
                'from' => '6281234567890@s.whatsapp.net',
                'pushname' => 'Budi Santoso',
                'body' => 'Halo kak, apakah stok masih ada?',
                'from_me' => false,
                'type' => 'text',
                'timestamp' => 1766100000,
            ],
        ]);

        $webhookRes->assertOk()->assertJson(['ok' => true]);

        $conv = WhatsappConversation::query()->where('whatsapp_connection_id', $connection->id)->first();
        $this->assertNotNull($conv);
        $this->assertSame('ws-main', $conv->workspace_id);
        $this->assertSame('Budi Santoso', $conv->contact_name);
        $this->assertSame('6281234567890', $conv->contact_phone);
        $this->assertSame(1, $conv->unread_count);
        $this->assertSame('open', $conv->status);

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_conversation_id' => $conv->id,
            'external_id' => 'wamid-101',
            'direction' => 'incoming',
            'body' => 'Halo kak, apakah stok masih ada?',
        ]);

        $listRes = $this->actingAs($user)->getJson('/api/inbox/conversations?status=open');
        $listRes->assertOk()->assertJsonPath('conversations.0.id', $conv->id);

        $showRes = $this->actingAs($user)->getJson('/api/inbox/conversations/'.$conv->id);
        $showRes->assertOk()->assertJsonCount(1, 'messages');
        $this->assertSame(0, $conv->fresh()->unread_count);

        Http::fake([
            '*/send/message' => Http::response([
                'code' => 'SUCCESS',
                'results' => ['message_id' => 'wamid-out-202'],
            ], 200),
        ]);

        $replyRes = $this->actingAs($user)->postJson('/api/inbox/conversations/'.$conv->id.'/reply', [
            'message' => 'Halo Kak Budi, stok masih tersedia ya!',
        ]);
        $replyRes->assertOk()->assertJsonPath('message.direction', 'outgoing');

        Http::assertSent(function ($request) {
            return str_ends_with($request->url(), '/send/message')
                && $request->hasHeader('X-Device-Id', 'dev-inbox-1')
                && $request['phone'] === '6281234567890'
                && $request['message'] === 'Halo Kak Budi, stok masih tersedia ya!';
        });

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_conversation_id' => $conv->id,
            'external_id' => 'wamid-out-202',
            'direction' => 'outgoing',
        ]);

        $resolveRes = $this->actingAs($user)->patchJson('/api/inbox/conversations/'.$conv->id.'/status', [
            'status' => 'resolved',
        ]);
        $resolveRes->assertOk()->assertJsonPath('conversation.status', 'resolved');
    }

    public function test_available_newsletters_returns_admin_channels(): void
    {
        $user = $this->makeWorkspaceUser();
        WhatsappConnection::query()->create([
            'user_id' => $user->id,
            'workspace_id' => 'ws-main',
            'device_id' => 'dev-nl-1',
            'display_name' => 'Kikes',
            'phone' => '628111111111',
            'status' => 'active',
        ]);

        Http::fake([
            '*/user/my/newsletters*' => Http::response([
                'results' => [
                    'data' => [
                        [
                            'id' => '12036341408171@newsletter',
                            'thread_metadata' => ['name' => ['text' => 'Kikes Update']],
                            'viewer_metadata' => ['role' => 'ADMIN'],
                        ],
                    ],
                ],
            ], 200),
            '*/user/avatar*' => Http::response(['results' => ['url' => 'https://example.com/nl.jpg']], 200),
        ]);

        $res = $this->actingAs($user)->getJson('/api/whatsapp/newsletters/available');
        $res->assertOk()->assertJsonPath('newsletters.0.newsletter_jid', '12036341408171@newsletter');
    }

    public function test_admin_pages_render_without_500(): void
    {
        $user = $this->makeWorkspaceUser();

        $this->actingAs($user)->get('/admin/users')->assertOk();
        $this->actingAs($user)->get('/admin/sso')->assertOk();
        $this->actingAs($user)->get('/admin/whatsapp')->assertOk();
    }
}
