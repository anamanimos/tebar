<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('agent_knowledge_items')) {
            Schema::create('agent_knowledge_items', function (Blueprint $table): void {
                $table->id();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('type', 20)->default('text'); // text, link, file
                $table->string('title', 190);
                $table->string('source_url', 512)->nullable();
                $table->string('original_filename', 255)->nullable();
                $table->longText('content');
                $table->unsignedInteger('char_count')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('agents')) {
            Schema::create('agents', function (Blueprint $table): void {
                $table->id();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('name', 120);
                $table->boolean('is_active')->default(false);
                $table->text('instructions')->nullable();
                $table->string('model', 120)->nullable();
                $table->json('handoff_keywords')->nullable();
                $table->boolean('handoff_on_angry')->default(true);
                $table->boolean('handoff_on_missing_knowledge')->default(true);
                $table->boolean('ai_notice_enabled')->default(false);
                $table->unsignedTinyInteger('max_steps')->default(5);
                $table->json('wa_connection_ids')->nullable();
                $table->json('knowledge_item_ids')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('agent_runs')) {
            Schema::create('agent_runs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->unsignedBigInteger('whatsapp_conversation_id')->nullable()->index();
                $table->string('source', 30)->default('test'); // test, whatsapp
                $table->string('customer_name', 120)->nullable();
                $table->text('user_message');
                $table->text('agent_reply')->nullable();
                $table->string('status', 30)->default('replied'); // replied, handed_off, error
                $table->string('handoff_reason', 255)->nullable();
                $table->string('model_used', 120)->nullable();
                $table->unsignedTinyInteger('steps_used')->default(1);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_runs');
        Schema::dropIfExists('agents');
        Schema::dropIfExists('agent_knowledge_items');
    }
};
