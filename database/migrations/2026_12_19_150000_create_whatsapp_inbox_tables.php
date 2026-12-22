<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('whatsapp_conversations')) {
            Schema::create('whatsapp_conversations', function (Blueprint $table) {
                $table->id();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->foreignId('whatsapp_connection_id')->constrained('whatsapp_connections')->cascadeOnDelete();
                $table->string('contact_jid', 140);
                $table->string('contact_phone', 60)->nullable();
                $table->string('contact_name', 180)->nullable();
                $table->text('avatar_url')->nullable();
                $table->string('status', 30)->default('open')->index();
                $table->unsignedInteger('unread_count')->default(0);
                $table->text('last_message_preview')->nullable();
                $table->timestamp('last_message_at')->nullable()->index();
                $table->timestamps();

                $table->unique(['whatsapp_connection_id', 'contact_jid'], 'wa_conv_conn_jid_unique');
            });
        }

        if (! Schema::hasTable('whatsapp_messages')) {
            Schema::create('whatsapp_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('whatsapp_conversation_id')->constrained('whatsapp_conversations')->cascadeOnDelete();
                $table->string('direction', 10)->default('in')->index();
                $table->string('external_id', 140)->nullable()->index();
                $table->string('sender_name', 180)->nullable();
                $table->text('body')->nullable();
                $table->text('media_url')->nullable();
                $table->string('media_type', 40)->nullable();
                $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('sent_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_conversations');
    }
};
