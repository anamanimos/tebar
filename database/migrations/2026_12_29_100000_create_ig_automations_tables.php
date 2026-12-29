<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ig_automation_rules')) {
            Schema::create('ig_automation_rules', function (Blueprint $table): void {
                $table->id();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('instagram_connection_id')->constrained('instagram_connections')->cascadeOnDelete();
                $table->string('type', 32)->index(); // new_follower | auto_reply_dm
                $table->boolean('is_enabled')->default(false)->index();
                $table->string('webhook_secret', 120);
                $table->string('reply_mode', 24)->default('template'); // template | agent
                $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
                $table->foreignId('wa_template_id')->nullable()->constrained('wa_templates')->nullOnDelete();
                $table->json('message_variants')->nullable();
                $table->unsignedInteger('last_variant_index')->default(0);
                $table->json('keyword_filters')->nullable();
                $table->unsignedSmallInteger('interval_minutes')->default(60);
                $table->unsignedSmallInteger('fetch_amount')->default(50);
                $table->boolean('seed_existing')->default(true);
                $table->boolean('ignore_self')->default(true);
                $table->boolean('skip_already_dmed')->default(true);
                $table->unsignedSmallInteger('cooldown_minutes')->default(30);
                $table->timestamp('last_triggered_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();

                $table->unique(['instagram_connection_id', 'type'], 'ig_auto_conn_type_unique');
            });
        }

        if (! Schema::hasTable('ig_automation_logs')) {
            Schema::create('ig_automation_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('rule_id')->nullable()->constrained('ig_automation_rules')->nullOnDelete();
                $table->foreignId('instagram_connection_id')->constrained('instagram_connections')->cascadeOnDelete();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->string('event_type', 32)->index(); // follower.new | dm.message
                $table->string('external_item_id', 120)->nullable()->index();
                $table->string('actor_ig_user_id', 64)->nullable()->index();
                $table->string('actor_username', 120)->nullable();
                $table->string('thread_id', 120)->nullable()->index();
                $table->text('incoming_text')->nullable();
                $table->text('reply_text')->nullable();
                $table->string('status', 24)->default('sent')->index(); // sent | skipped | failed | handed_off
                $table->text('error_message')->nullable();
                $table->timestamp('executed_at')->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ig_automation_logs');
        Schema::dropIfExists('ig_automation_rules');
    }
};
