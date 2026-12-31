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
            if (! Schema::hasColumn('ig_automation_rules', 'min_likes_per_hour')) {
                $table->unsignedSmallInteger('min_likes_per_hour')->nullable()->after('max_likes_per_hour');
            }
            if (! Schema::hasColumn('ig_automation_rules', 'min_likes_per_day')) {
                $table->unsignedSmallInteger('min_likes_per_day')->nullable()->after('max_likes_per_day');
            }
            if (! Schema::hasColumn('ig_automation_rules', 'daily_rate_state')) {
                $table->json('daily_rate_state')->nullable()->after('min_likes_per_day');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ig_automation_rules')) {
            return;
        }

        Schema::table('ig_automation_rules', function (Blueprint $table): void {
            foreach (['daily_rate_state', 'min_likes_per_day', 'min_likes_per_hour'] as $col) {
                if (Schema::hasColumn('ig_automation_rules', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
