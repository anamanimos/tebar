<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_providers')) {
            return;
        }

        Schema::create('ai_providers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('name', 120);
            $table->string('preset_key', 60)->nullable();
            $table->string('driver', 32)->default('openai'); // openai | cloudflare | gemini | anthropic
            $table->string('base_url', 255)->nullable();
            $table->string('account_id', 120)->nullable();
            $table->text('api_key')->nullable();
            $table->string('text_model', 150)->nullable();
            $table->string('image_model', 150)->nullable();
            $table->boolean('supports_text')->default(true);
            $table->boolean('supports_image')->default(false);
            $table->decimal('temperature', 4, 2)->nullable();
            $table->unsignedInteger('max_tokens')->nullable();
            $table->unsignedSmallInteger('timeout_seconds')->default(45);
            $table->json('extra_headers')->nullable();
            $table->unsignedInteger('priority')->default(10);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->text('notes')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->string('last_test_message', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_providers');
    }
};
