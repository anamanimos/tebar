<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ig_automation_rules')) {
            return;
        }

        Schema::table('ig_automation_rules', function (Blueprint $table): void {
            if (! Schema::hasColumn('ig_automation_rules', 'scroll_source')) {
                $table->string('scroll_source', 24)->default('feed')->after('cooldown_minutes');
            }
            if (! Schema::hasColumn('ig_automation_rules', 'scroll_hashtag')) {
                $table->string('scroll_hashtag', 120)->nullable()->after('scroll_source');
            }
            if (! Schema::hasColumn('ig_automation_rules', 'max_likes_per_hour')) {
                $table->unsignedSmallInteger('max_likes_per_hour')->default(10)->after('scroll_hashtag');
            }
            if (! Schema::hasColumn('ig_automation_rules', 'max_likes_per_day')) {
                $table->unsignedSmallInteger('max_likes_per_day')->default(60)->after('max_likes_per_hour');
            }
            if (! Schema::hasColumn('ig_automation_rules', 'delay_min_seconds')) {
                $table->unsignedSmallInteger('delay_min_seconds')->default(180)->after('max_likes_per_day');
            }
            if (! Schema::hasColumn('ig_automation_rules', 'delay_max_seconds')) {
                $table->unsignedSmallInteger('delay_max_seconds')->default(480)->after('delay_min_seconds');
            }
            if (! Schema::hasColumn('ig_automation_rules', 'active_hours_enabled')) {
                $table->boolean('active_hours_enabled')->default(true)->after('delay_max_seconds');
            }
            if (! Schema::hasColumn('ig_automation_rules', 'active_start_time')) {
                $table->string('active_start_time', 5)->default('08:00')->after('active_hours_enabled');
            }
            if (! Schema::hasColumn('ig_automation_rules', 'active_end_time')) {
                $table->string('active_end_time', 5)->default('21:00')->after('active_start_time');
            }
            if (! Schema::hasColumn('ig_automation_rules', 'next_run_at')) {
                $table->timestamp('next_run_at')->nullable()->index()->after('active_end_time');
            }
            if (! Schema::hasColumn('ig_automation_rules', 'scroll_cursor')) {
                $table->string('scroll_cursor', 255)->nullable()->after('next_run_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ig_automation_rules')) {
            return;
        }

        $cols = array_filter([
            'scroll_source',
            'scroll_hashtag',
            'max_likes_per_hour',
            'max_likes_per_day',
            'delay_min_seconds',
            'delay_max_seconds',
            'active_hours_enabled',
            'active_start_time',
            'active_end_time',
            'next_run_at',
            'scroll_cursor',
        ], fn (string $c) => Schema::hasColumn('ig_automation_rules', $c));

        if ($cols !== []) {
            Schema::table('ig_automation_rules', function (Blueprint $table) use ($cols): void {
                $table->dropColumn($cols);
            });
        }
    }
};
