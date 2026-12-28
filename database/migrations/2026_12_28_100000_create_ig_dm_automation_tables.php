<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ig_dm_campaigns')) {
            Schema::create('ig_dm_campaigns', function (Blueprint $table) {
                $table->id();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('name', 180);
                $table->string('keyword', 180)->nullable();
                $table->string('search_source', 40)->default('search_users');
                $table->foreignId('search_connection_id')->nullable()->constrained('instagram_connections')->nullOnDelete();
                $table->foreignId('sender_connection_id')->nullable()->constrained('instagram_connections')->nullOnDelete();
                $table->foreignId('wa_template_id')->nullable()->constrained('wa_templates')->nullOnDelete();
                $table->json('message_variants')->nullable();
                $table->unsignedSmallInteger('last_variant_index')->default(0);
                $table->unsignedSmallInteger('hourly_limit')->default(8);
                $table->unsignedSmallInteger('daily_limit')->default(30);
                $table->unsignedInteger('delay_min_seconds')->default(90);
                $table->unsignedInteger('delay_max_seconds')->default(240);
                $table->string('active_hours_start', 5)->nullable();
                $table->string('active_hours_end', 5)->nullable();
                $table->boolean('skip_already_dmed')->default(true);
                $table->string('status', 30)->default('draft')->index();
                $table->text('pause_reason')->nullable();
                $table->timestamp('next_run_at')->nullable()->index();
                $table->timestamp('last_sent_at')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ig_dm_targets')) {
            Schema::create('ig_dm_targets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('campaign_id')->constrained('ig_dm_campaigns')->cascadeOnDelete();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->foreignId('sender_connection_id')->nullable()->constrained('instagram_connections')->nullOnDelete();
                $table->string('ig_user_id', 64)->index();
                $table->string('username', 120)->index();
                $table->string('full_name', 180)->nullable();
                $table->text('avatar_url')->nullable();
                $table->text('biography')->nullable();
                $table->unsignedInteger('follower_count')->nullable();
                $table->boolean('is_private')->default(false);
                $table->boolean('is_verified')->default(false);
                $table->string('source_label', 80)->nullable();
                $table->boolean('is_selected')->default(true)->index();
                $table->string('status', 30)->default('pending')->index();
                $table->text('rendered_message')->nullable();
                $table->unsignedSmallInteger('variant_index')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('scheduled_at')->nullable()->index();
                $table->timestamp('sent_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ig_dm_optouts')) {
            Schema::create('ig_dm_optouts', function (Blueprint $table) {
                $table->id();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->string('ig_user_id', 64)->index();
                $table->string('username', 120)->nullable();
                $table->string('reason', 180)->nullable();
                $table->timestamps();

                $table->unique(['workspace_id', 'ig_user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ig_dm_optouts');
        Schema::dropIfExists('ig_dm_targets');
        Schema::dropIfExists('ig_dm_campaigns');
    }
};
