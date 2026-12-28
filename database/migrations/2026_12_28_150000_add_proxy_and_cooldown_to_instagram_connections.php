<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('instagram_connections')) {
            return;
        }

        Schema::table('instagram_connections', function (Blueprint $table): void {
            if (! Schema::hasColumn('instagram_connections', 'proxy')) {
                $table->string('proxy', 255)->nullable()->after('login_method');
            }
            if (! Schema::hasColumn('instagram_connections', 'suspended_reason')) {
                $table->string('suspended_reason', 255)->nullable()->after('last_error');
            }
            if (! Schema::hasColumn('instagram_connections', 'cooldown_until')) {
                $table->timestamp('cooldown_until')->nullable()->after('suspended_reason');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('instagram_connections')) {
            return;
        }

        Schema::table('instagram_connections', function (Blueprint $table): void {
            foreach (['cooldown_until', 'suspended_reason', 'proxy'] as $col) {
                if (Schema::hasColumn('instagram_connections', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
