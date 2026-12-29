<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class IgDmCampaign extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'target_group_id',
        'name',
        'keyword',
        'search_source',
        'search_connection_id',
        'sender_connection_id',
        'wa_template_id',
        'message_variants',
        'last_variant_index',
        'hourly_limit',
        'daily_limit',
        'delay_min_seconds',
        'delay_max_seconds',
        'active_hours_start',
        'active_hours_end',
        'skip_already_dmed',
        'follow_before_dm',
        'follow_delay_seconds',
        'like_before_dm',
        'like_posts_min',
        'like_posts_max',
        'like_recent_pool',
        'status',
        'pause_reason',
        'next_run_at',
        'last_sent_at',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'message_variants' => 'array',
        'last_variant_index' => 'integer',
        'hourly_limit' => 'integer',
        'daily_limit' => 'integer',
        'delay_min_seconds' => 'integer',
        'delay_max_seconds' => 'integer',
        'skip_already_dmed' => 'boolean',
        'follow_before_dm' => 'boolean',
        'follow_delay_seconds' => 'integer',
        'like_before_dm' => 'boolean',
        'like_posts_min' => 'integer',
        'like_posts_max' => 'integer',
        'like_recent_pool' => 'integer',
        'next_run_at' => 'datetime',
        'last_sent_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('ig_dm_campaigns');
    }

    public function targetGroup(): BelongsTo
    {
        return $this->belongsTo(IgDmTargetGroup::class, 'target_group_id');
    }

    public function senderConnection(): BelongsTo
    {
        return $this->belongsTo(InstagramConnection::class, 'sender_connection_id');
    }

    public function searchConnection(): BelongsTo
    {
        return $this->belongsTo(InstagramConnection::class, 'search_connection_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WaTemplate::class, 'wa_template_id');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(IgDmTarget::class, 'campaign_id');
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
