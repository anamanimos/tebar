<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('media_assets')) {
            return;
        }

        Schema::table('media_assets', function (Blueprint $table) {
            if (! Schema::hasColumn('media_assets', 'retention_policy')) {
                $table->string('retention_policy', 20)->nullable()->index()->after('usages');
            }
            if (! Schema::hasColumn('media_assets', 'delete_after_at')) {
                $table->timestamp('delete_after_at')->nullable()->index()->after('retention_policy');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('media_assets')) {
            return;
        }

        Schema::table('media_assets', function (Blueprint $table) {
            if (Schema::hasColumn('media_assets', 'delete_after_at')) {
                $table->dropColumn('delete_after_at');
            }
            if (Schema::hasColumn('media_assets', 'retention_policy')) {
                $table->dropColumn('retention_policy');
            }
        });
    }
};
