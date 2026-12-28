<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ig_dm_target_groups')) {
            Schema::create('ig_dm_target_groups', function (Blueprint $table) {
                $table->id();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('name', 180);
                $table->string('keyword', 180)->nullable();
                $table->string('search_source', 40)->default('search_users');
                $table->foreignId('search_connection_id')->nullable()->constrained('instagram_connections')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ig_dm_target_group_items')) {
            Schema::create('ig_dm_target_group_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('group_id')->constrained('ig_dm_target_groups')->cascadeOnDelete();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->string('ig_user_id', 64)->index();
                $table->string('username', 120)->index();
                $table->string('full_name', 180)->nullable();
                $table->text('avatar_url')->nullable();
                $table->text('biography')->nullable();
                $table->unsignedInteger('follower_count')->nullable();
                $table->boolean('is_private')->default(false);
                $table->boolean('is_verified')->default(false);
                $table->string('source_label', 80)->nullable();
                $table->boolean('is_selected')->default(true)->index();
                $table->timestamps();

                $table->unique(['group_id', 'ig_user_id']);
            });
        }

        if (Schema::hasTable('ig_dm_campaigns') && ! Schema::hasColumn('ig_dm_campaigns', 'target_group_id')) {
            Schema::table('ig_dm_campaigns', function (Blueprint $table) {
                $table->foreignId('target_group_id')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('ig_dm_target_groups')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ig_dm_campaigns') && Schema::hasColumn('ig_dm_campaigns', 'target_group_id')) {
            Schema::table('ig_dm_campaigns', function (Blueprint $table) {
                $table->dropConstrainedForeignId('target_group_id');
            });
        }
        Schema::dropIfExists('ig_dm_target_group_items');
        Schema::dropIfExists('ig_dm_target_groups');
    }
};
