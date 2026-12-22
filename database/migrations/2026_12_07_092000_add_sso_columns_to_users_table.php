<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'sso_provider')) {
                $table->string('sso_provider', 40)->nullable()->after('role');
            }
            if (! Schema::hasColumn('users', 'sso_id')) {
                $table->string('sso_id', 120)->nullable()->index()->after('sso_provider');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'sso_id')) {
                $table->dropColumn('sso_id');
            }
            if (Schema::hasColumn('users', 'sso_provider')) {
                $table->dropColumn('sso_provider');
            }
        });
    }
};
