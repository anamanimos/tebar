<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('meta_connections')) {
            return;
        }

        Schema::table('meta_connections', function (Blueprint $table) {
            if (! Schema::hasColumn('meta_connections', 'api_host')) {
                $table->string('api_host', 20)->default('instagram')->after('provider');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('meta_connections')) {
            return;
        }

        Schema::table('meta_connections', function (Blueprint $table) {
            if (Schema::hasColumn('meta_connections', 'api_host')) {
                $table->dropColumn('api_host');
            }
        });
    }
};
