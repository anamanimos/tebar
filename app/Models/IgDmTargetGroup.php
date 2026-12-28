<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class IgDmTargetGroup extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'name',
        'keyword',
        'search_source',
        'search_connection_id',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('ig_dm_target_groups');
    }

    public function items(): HasMany
    {
        return $this->hasMany(IgDmTargetGroupItem::class, 'group_id');
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(IgDmCampaign::class, 'target_group_id');
    }

    public function searchConnection(): BelongsTo
    {
        return $this->belongsTo(InstagramConnection::class, 'search_connection_id');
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
