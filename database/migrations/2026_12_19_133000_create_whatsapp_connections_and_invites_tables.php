<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('whatsapp_connections')) {
            Schema::create('whatsapp_connections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->string('device_id', 120)->unique();
                $table->string('display_name', 180)->default('WhatsApp');
                $table->string('phone', 60)->nullable();
                $table->string('status', 30)->default('pending')->index();
                $table->text('qr_link')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamp('connected_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('connect_invites')) {
            Schema::create('connect_invites', function (Blueprint $table) {
                $table->id();
                $table->string('token', 64)->unique();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->string('platform', 40)->default('whatsapp');
                $table->string('device_id', 120)->nullable();
                $table->string('status', 30)->default('pending')->index();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('connect_invites');
        Schema::dropIfExists('whatsapp_connections');
    }
};
