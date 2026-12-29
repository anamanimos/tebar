<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ig_dm_campaigns')) {
            Schema::table('ig_dm_campaigns', function (Blueprint $table): void {
                if (! Schema::hasColumn('ig_dm_campaigns', 'like_before_dm')) {
                    $table->boolean('like_before_dm')->default(false)->after('follow_delay_seconds');
                }
                if (! Schema::hasColumn('ig_dm_campaigns', 'like_posts_min')) {
                    $table->unsignedSmallInteger('like_posts_min')->default(1)->after('like_before_dm');
                }
                if (! Schema::hasColumn('ig_dm_campaigns', 'like_posts_max')) {
                    $table->unsignedSmallInteger('like_posts_max')->default(3)->after('like_posts_min');
                }
                if (! Schema::hasColumn('ig_dm_campaigns', 'like_recent_pool')) {
                    $table->unsignedSmallInteger('like_recent_pool')->default(6)->after('like_posts_max');
                }
            });
        }

        if (Schema::hasTable('ig_dm_targets')) {
            Schema::table('ig_dm_targets', function (Blueprint $table): void {
                if (! Schema::hasColumn('ig_dm_targets', 'like_status')) {
                    $table->string('like_status', 24)->nullable()->after('followed_at');
                }
                if (! Schema::hasColumn('ig_dm_targets', 'liked_count')) {
                    $table->unsignedSmallInteger('liked_count')->default(0)->after('like_status');
                }
                if (! Schema::hasColumn('ig_dm_targets', 'liked_at')) {
                    $table->timestamp('liked_at')->nullable()->after('liked_count');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ig_dm_campaigns')) {
            Schema::table('ig_dm_campaigns', function (Blueprint $table): void {
                foreach (['like_recent_pool', 'like_posts_max', 'like_posts_min', 'like_before_dm'] as $col) {
                    if (Schema::hasColumn('ig_dm_campaigns', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('ig_dm_targets')) {
            Schema::table('ig_dm_targets', function (Blueprint $table): void {
                foreach (['liked_at', 'liked_count', 'like_status'] as $col) {
                    if (Schema::hasColumn('ig_dm_targets', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
