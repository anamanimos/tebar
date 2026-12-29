<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class Idea extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'column_id',
        'content',
        'media_asset_ids',
        'sort_order',
        'converted_post_at',
    ];

    protected $casts = [
        'media_asset_ids' => 'array',
        'sort_order' => 'integer',
        'converted_post_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('ideas');
    }

    public function column(): BelongsTo
    {
        return $this->belongsTo(IdeaColumn::class, 'column_id');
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
