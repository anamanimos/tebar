<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class IgDmTarget extends Model
{
    protected $fillable = [
        'campaign_id',
        'workspace_id',
        'sender_connection_id',
        'ig_user_id',
        'username',
        'full_name',
        'avatar_url',
        'biography',
        'follower_count',
        'is_private',
        'is_verified',
        'source_label',
        'is_selected',
        'status',
        'rendered_message',
        'variant_index',
        'error_message',
        'scheduled_at',
        'sent_at',
        'follow_status',
        'followed_at',
        'like_status',
        'liked_count',
        'liked_at',
    ];

    protected $casts = [
        'follower_count' => 'integer',
        'is_private' => 'boolean',
        'is_verified' => 'boolean',
        'is_selected' => 'boolean',
        'variant_index' => 'integer',
        'scheduled_at' => 'datetime',
        'sent_at' => 'datetime',
        'followed_at' => 'datetime',
        'liked_count' => 'integer',
        'liked_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('ig_dm_targets');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(IgDmCampaign::class, 'campaign_id');
    }

    public function senderConnection(): BelongsTo
    {
        return $this->belongsTo(InstagramConnection::class, 'sender_connection_id');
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
                if ($accessibleWsIds !== []) {
                    $q->whereIn('workspace_id', $accessibleWsIds);
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
        }

        return $query;
    }
}
