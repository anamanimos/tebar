<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('meta_connections')) {
            Schema::create('meta_connections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->string('provider', 40)->default('instagram_direct')->index();
                $table->string('platform', 40)->default('instagram')->index();
                $table->string('external_id', 120)->index();
                $table->string('username', 120)->nullable();
                $table->string('display_name', 180);
                $table->text('avatar_url')->nullable();
                $table->text('access_token');
                $table->timestamp('token_expires_at')->nullable()->index();
                $table->json('scopes')->nullable();
                $table->unsignedBigInteger('followers_count')->nullable();
                $table->string('status', 30)->default('active')->index();
                $table->text('last_error')->nullable();
                $table->timestamp('connected_at')->nullable();
                $table->timestamps();

                $table->unique(['workspace_id', 'provider', 'external_id'], 'meta_conn_ws_provider_ext_unique');
            });
        }

        if (! Schema::hasTable('direct_posts')) {
            Schema::create('direct_posts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->foreignId('meta_connection_id')->constrained('meta_connections')->cascadeOnDelete();
                $table->string('platform', 40)->default('instagram')->index();
                $table->text('content')->nullable();
                $table->json('media_asset_ids')->nullable();
                $table->json('media_urls')->nullable();
                $table->string('auto_delete_policy', 20)->nullable();
                $table->string('status', 30)->default('scheduled')->index();
                $table->timestamp('scheduled_at')->nullable()->index();
                $table->timestamp('published_at')->nullable();
                $table->string('external_post_id', 120)->nullable();
                $table->string('external_container_id', 120)->nullable();
                $table->text('permalink')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('direct_posts');
        Schema::dropIfExists('meta_connections');
    }
};
