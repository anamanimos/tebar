<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('recurring_post_schedules')) {
            Schema::create('recurring_post_schedules', function (Blueprint $table): void {
                $table->id();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('title', 180)->nullable();
                $table->text('content')->nullable();
                $table->json('targets');
                $table->json('media_ids')->nullable();
                $table->json('media_asset_ids')->nullable();
                $table->json('media_urls')->nullable();
                $table->unsignedInteger('interval_minutes')->default(1440);
                $table->timestamp('start_at')->index();
                $table->timestamp('end_at')->nullable()->index();
                $table->unsignedInteger('max_runs')->nullable();
                $table->unsignedInteger('runs_count')->default(0);
                $table->string('status', 24)->default('active')->index(); // active | paused | completed | failed
                $table->timestamp('next_run_at')->nullable()->index();
                $table->timestamp('last_run_at')->nullable();
                $table->string('last_status', 24)->nullable(); // success | partial | failed
                $table->text('last_error')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('recurring_post_runs')) {
            Schema::create('recurring_post_runs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('schedule_id')->constrained('recurring_post_schedules')->cascadeOnDelete();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->string('status', 24)->default('success')->index(); // success | partial | failed
                $table->string('summary', 255)->nullable();
                $table->text('error_message')->nullable();
                $table->json('results')->nullable();
                $table->timestamp('executed_at')->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_post_runs');
        Schema::dropIfExists('recurring_post_schedules');
    }
};
