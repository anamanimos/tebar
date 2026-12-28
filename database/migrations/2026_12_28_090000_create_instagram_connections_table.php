<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('instagram_connections')) {
            Schema::create('instagram_connections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->string('tebar_account_id', 120)->nullable()->index();
                $table->string('session_name', 120)->unique();
                $table->string('ig_user_id', 64)->nullable()->index();
                $table->string('username', 120)->nullable()->index();
                $table->string('display_name', 180)->default('Instagram');
                $table->text('avatar_url')->nullable();
                $table->string('login_method', 30)->default('sessionid');
                $table->longText('session_settings')->nullable();
                $table->string('status', 30)->default('active')->index();
                $table->text('last_error')->nullable();
                $table->timestamp('connected_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_connections');
    }
};
