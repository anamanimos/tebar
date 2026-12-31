<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('workspace_business_profiles')) {
            Schema::create('workspace_business_profiles', function (Blueprint $table): void {
                $table->id();
                $table->string('workspace_id', 120)->unique();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('business_name', 180)->nullable();
                $table->string('industry', 120)->nullable();
                $table->text('business_description')->nullable();
                $table->text('ideal_audience')->nullable();
                $table->text('avoid_audience')->nullable();
                $table->string('target_locations', 255)->nullable();
                $table->string('brand_tone', 120)->nullable();
                $table->json('suggested_keywords')->nullable();
                $table->text('ai_strategy_summary')->nullable();
                $table->timestamp('ai_analyzed_at')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('ig_automation_rules')) {
            Schema::table('ig_automation_rules', function (Blueprint $table): void {
                if (! Schema::hasColumn('ig_automation_rules', 'growth_actions')) {
                    $table->json('growth_actions')->nullable();
                }
                if (! Schema::hasColumn('ig_automation_rules', 'discovery_sources')) {
                    $table->json('discovery_sources')->nullable();
                }
                if (! Schema::hasColumn('ig_automation_rules', 'target_group_id')) {
                    $table->foreignId('target_group_id')->nullable()->constrained('ig_dm_target_groups')->nullOnDelete();
                }
                if (! Schema::hasColumn('ig_automation_rules', 'auto_create_group')) {
                    $table->boolean('auto_create_group')->default(true);
                }
                if (! Schema::hasColumn('ig_automation_rules', 'ai_filter_enabled')) {
                    $table->boolean('ai_filter_enabled')->default(true);
                }
                if (! Schema::hasColumn('ig_automation_rules', 'ai_filter_prompt')) {
                    $table->text('ai_filter_prompt')->nullable();
                }
                if (! Schema::hasColumn('ig_automation_rules', 'ai_min_score')) {
                    $table->unsignedTinyInteger('ai_min_score')->default(70);
                }
                if (! Schema::hasColumn('ig_automation_rules', 'blacklist_keywords')) {
                    $table->json('blacklist_keywords')->nullable();
                }
                if (! Schema::hasColumn('ig_automation_rules', 'min_followers')) {
                    $table->unsignedInteger('min_followers')->nullable();
                }
                if (! Schema::hasColumn('ig_automation_rules', 'max_followers')) {
                    $table->unsignedInteger('max_followers')->nullable();
                }
                if (! Schema::hasColumn('ig_automation_rules', 'skip_private_accounts')) {
                    $table->boolean('skip_private_accounts')->default(true);
                }
                if (! Schema::hasColumn('ig_automation_rules', 'max_follows_per_hour')) {
                    $table->unsignedSmallInteger('max_follows_per_hour')->default(5);
                }
                if (! Schema::hasColumn('ig_automation_rules', 'max_follows_per_day')) {
                    $table->unsignedSmallInteger('max_follows_per_day')->default(25);
                }
                if (! Schema::hasColumn('ig_automation_rules', 'likes_per_target')) {
                    $table->unsignedTinyInteger('likes_per_target')->default(2);
                }
                if (! Schema::hasColumn('ig_automation_rules', 'discovery_cursor_index')) {
                    $table->unsignedSmallInteger('discovery_cursor_index')->default(0);
                }
            });
        }

        if (Schema::hasTable('ig_dm_target_group_items')) {
            Schema::table('ig_dm_target_group_items', function (Blueprint $table): void {
                if (! Schema::hasColumn('ig_dm_target_group_items', 'ai_score')) {
                    $table->unsignedTinyInteger('ai_score')->nullable();
                }
                if (! Schema::hasColumn('ig_dm_target_group_items', 'ai_reason')) {
                    $table->string('ai_reason', 255)->nullable();
                }
                if (! Schema::hasColumn('ig_dm_target_group_items', 'ai_relevant')) {
                    $table->boolean('ai_relevant')->nullable();
                }
                if (! Schema::hasColumn('ig_dm_target_group_items', 'engagement_status')) {
                    $table->string('engagement_status', 32)->nullable();
                }
                if (! Schema::hasColumn('ig_dm_target_group_items', 'engaged_at')) {
                    $table->timestamp('engaged_at')->nullable();
                }
                if (! Schema::hasColumn('ig_dm_target_group_items', 'engaged_connection_id')) {
                    $table->foreignId('engaged_connection_id')->nullable()->constrained('instagram_connections')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ig_dm_target_group_items')) {
            Schema::table('ig_dm_target_group_items', function (Blueprint $table): void {
                if (Schema::hasColumn('ig_dm_target_group_items', 'engaged_connection_id')) {
                    $table->dropConstrainedForeignId('engaged_connection_id');
                }
                foreach (['engaged_at', 'engagement_status', 'ai_relevant', 'ai_reason', 'ai_score'] as $col) {
                    if (Schema::hasColumn('ig_dm_target_group_items', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('ig_automation_rules')) {
            Schema::table('ig_automation_rules', function (Blueprint $table): void {
                if (Schema::hasColumn('ig_automation_rules', 'target_group_id')) {
                    $table->dropConstrainedForeignId('target_group_id');
                }
                foreach ([
                    'growth_actions',
                    'discovery_sources',
                    'auto_create_group',
                    'ai_filter_enabled',
                    'ai_filter_prompt',
                    'ai_min_score',
                    'blacklist_keywords',
                    'min_followers',
                    'max_followers',
                    'skip_private_accounts',
                    'max_follows_per_hour',
                    'max_follows_per_day',
                    'likes_per_target',
                    'discovery_cursor_index',
                ] as $col) {
                    if (Schema::hasColumn('ig_automation_rules', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('workspace_business_profiles');
    }
};
