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
                if (! Schema::hasColumn('ig_dm_campaigns', 'follow_before_dm')) {
                    $table->boolean('follow_before_dm')->default(false)->after('skip_already_dmed');
                }
                if (! Schema::hasColumn('ig_dm_campaigns', 'follow_delay_seconds')) {
                    $table->unsignedSmallInteger('follow_delay_seconds')->default(5)->after('follow_before_dm');
                }
            });
        }

        if (Schema::hasTable('ig_dm_targets')) {
            Schema::table('ig_dm_targets', function (Blueprint $table): void {
                if (! Schema::hasColumn('ig_dm_targets', 'follow_status')) {
                    $table->string('follow_status', 24)->nullable()->after('sent_at');
                }
                if (! Schema::hasColumn('ig_dm_targets', 'followed_at')) {
                    $table->timestamp('followed_at')->nullable()->after('follow_status');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ig_dm_campaigns')) {
            Schema::table('ig_dm_campaigns', function (Blueprint $table): void {
                foreach (['follow_delay_seconds', 'follow_before_dm'] as $col) {
                    if (Schema::hasColumn('ig_dm_campaigns', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('ig_dm_targets')) {
            Schema::table('ig_dm_targets', function (Blueprint $table): void {
                foreach (['followed_at', 'follow_status'] as $col) {
                    if (Schema::hasColumn('ig_dm_targets', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
