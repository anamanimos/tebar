<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ig_account_snapshots')) {
            Schema::create('ig_account_snapshots', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('instagram_connection_id')->constrained('instagram_connections')->cascadeOnDelete();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->date('snapshot_date')->index();
                $table->timestamp('captured_at')->nullable();
                $table->unsignedInteger('follower_count')->default(0);
                $table->unsignedInteger('following_count')->default(0);
                $table->unsignedInteger('media_count')->default(0);
                $table->boolean('is_business')->default(false);
                $table->unsignedBigInteger('total_likes')->default(0);
                $table->unsignedBigInteger('total_comments')->default(0);
                $table->unsignedBigInteger('total_views')->default(0);
                $table->unsignedBigInteger('reach_count')->nullable();
                $table->unsignedBigInteger('impressions_count')->nullable();
                $table->unsignedBigInteger('profile_views')->nullable();
                $table->unsignedBigInteger('bio_link_clicks')->nullable();
                $table->unsignedBigInteger('saves_count')->nullable();
                $table->unsignedBigInteger('shares_count')->nullable();
                $table->unsignedInteger('unanswered_comments_count')->default(0);
                $table->string('best_hour_wib', 40)->nullable();
                $table->json('audience_payload')->nullable();
                $table->string('insights_error', 255)->nullable();
                $table->json('raw_meta')->nullable();
                $table->timestamps();

                $table->unique(['instagram_connection_id', 'snapshot_date'], 'ig_acc_snap_conn_date_uniq');
            });
        }

        if (! Schema::hasTable('ig_media_snapshots')) {
            Schema::create('ig_media_snapshots', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('instagram_connection_id')->constrained('instagram_connections')->cascadeOnDelete();
                $table->string('workspace_id', 120)->nullable()->index();
                $table->string('media_pk', 64);
                $table->string('media_id', 100)->nullable();
                $table->string('code', 64)->nullable();
                $table->unsignedTinyInteger('media_type')->default(1);
                $table->string('product_type', 32)->nullable();
                $table->text('caption')->nullable();
                $table->text('thumbnail_url')->nullable();
                $table->timestamp('taken_at')->nullable()->index();
                $table->unsignedInteger('like_count')->default(0);
                $table->unsignedInteger('comment_count')->default(0);
                $table->unsignedInteger('view_count')->default(0);
                $table->unsignedInteger('save_count')->nullable();
                $table->unsignedInteger('share_count')->nullable();
                $table->unsignedInteger('reach_count')->nullable();
                $table->unsignedInteger('impression_count')->nullable();
                $table->unsignedInteger('follow_count')->nullable();
                $table->unsignedInteger('profile_view_count')->nullable();
                $table->unsignedInteger('unanswered_comments')->default(0);
                $table->decimal('outlier_score', 7, 2)->default(1.00);
                $table->decimal('engagement_rate', 7, 2)->default(0.00);
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamps();

                $table->unique(['instagram_connection_id', 'media_pk'], 'ig_media_snap_conn_pk_uniq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ig_media_snapshots');
        Schema::dropIfExists('ig_account_snapshots');
    }
};
