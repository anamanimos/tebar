<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class IgAutomationRule extends Model
{
    public const TYPE_NEW_FOLLOWER = 'new_follower';

    public const TYPE_AUTO_REPLY_DM = 'auto_reply_dm';

    public const TYPE_SCROLL_LIKE = 'scroll_like';

    public const TYPE_AUTO_GROWTH = 'auto_growth';

    protected $fillable = [
        'workspace_id',
        'user_id',
        'instagram_connection_id',
        'type',
        'is_enabled',
        'webhook_secret',
        'reply_mode',
        'agent_id',
        'wa_template_id',
        'message_variants',
        'last_variant_index',
        'keyword_filters',
        'interval_minutes',
        'fetch_amount',
        'seed_existing',
        'ignore_self',
        'skip_already_dmed',
        'cooldown_minutes',
        'scroll_source',
        'scroll_hashtag',
        'min_likes_per_hour',
        'max_likes_per_hour',
        'min_likes_per_day',
        'max_likes_per_day',
        'daily_rate_state',
        'delay_min_seconds',
        'delay_max_seconds',
        'active_hours_enabled',
        'active_start_time',
        'active_end_time',
        'next_run_at',
        'scroll_cursor',
        'growth_actions',
        'discovery_sources',
        'target_group_id',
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
        'last_triggered_at',
        'last_error',
    ];

    protected $hidden = [
        'webhook_secret',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'message_variants' => 'array',
        'last_variant_index' => 'integer',
        'keyword_filters' => 'array',
        'interval_minutes' => 'integer',
        'fetch_amount' => 'integer',
        'seed_existing' => 'boolean',
        'ignore_self' => 'boolean',
        'skip_already_dmed' => 'boolean',
        'cooldown_minutes' => 'integer',
        'min_likes_per_hour' => 'integer',
        'max_likes_per_hour' => 'integer',
        'min_likes_per_day' => 'integer',
        'max_likes_per_day' => 'integer',
        'daily_rate_state' => 'array',
        'delay_min_seconds' => 'integer',
        'delay_max_seconds' => 'integer',
        'active_hours_enabled' => 'boolean',
        'growth_actions' => 'array',
        'discovery_sources' => 'array',
        'auto_create_group' => 'boolean',
        'ai_filter_enabled' => 'boolean',
        'ai_min_score' => 'integer',
        'blacklist_keywords' => 'array',
        'min_followers' => 'integer',
        'max_followers' => 'integer',
        'skip_private_accounts' => 'boolean',
        'max_follows_per_hour' => 'integer',
        'max_follows_per_day' => 'integer',
        'likes_per_target' => 'integer',
        'discovery_cursor_index' => 'integer',
        'next_run_at' => 'datetime',
        'last_triggered_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('ig_automation_rules');
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(InstagramConnection::class, 'instagram_connection_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WaTemplate::class, 'wa_template_id');
    }

    public function targetGroup(): BelongsTo
    {
        return $this->belongsTo(IgDmTargetGroup::class, 'target_group_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(IgAutomationLog::class, 'rule_id');
    }

    public function scopeAccessibleBy(Builder $query, ?User $user, ?string $workspaceId = null): Builder
    {
        $ws = trim((string) $workspaceId);
        if ($ws !== '') {
            if ($user && ! $user->isAdmin() && ! $user->canAccessWorkspaceId($ws)) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where('workspace_id', $ws);
        }

        if ($user && ! $user->isAdmin()) {
            $accessibleWsIds = Schema::hasTable('workspaces')
                ? $user->accessibleWorkspacesQuery()->pluck('workspaces.id')->map(fn ($id) => (string) $id)->all()
                : [];

            return $query->where(function (Builder $q) use ($user, $accessibleWsIds): void {
                $q->where('user_id', $user->id);
                if ($accessibleWsIds !== []) {
                    $q->orWhereIn('workspace_id', $accessibleWsIds);
                }
            });
        }

        return $query;
    }
}
