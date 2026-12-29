<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('idea_columns')) {
            Schema::create('idea_columns', function (Blueprint $table): void {
                $table->id();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('name', 100);
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_ready_column')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ideas')) {
            Schema::create('ideas', function (Blueprint $table): void {
                $table->id();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('column_id')->constrained('idea_columns')->cascadeOnDelete();
                $table->text('content');
                $table->json('media_asset_ids')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamp('converted_post_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ideas');
        Schema::dropIfExists('idea_columns');
    }
};
