<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('whatsapp_newsletters')) {
            return;
        }

        Schema::create('whatsapp_newsletters', function (Blueprint $table): void {
            $table->id();
            $table->string('workspace_id', 120)->nullable()->index();
            $table->foreignId('whatsapp_connection_id')
                ->constrained('whatsapp_connections')
                ->cascadeOnDelete();
            $table->string('newsletter_jid', 120);
            $table->string('name', 190);
            $table->string('avatar_url', 512)->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'newsletter_jid'], 'wa_newsletters_ws_jid_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_newsletters');
    }
};
