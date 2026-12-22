<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class AgentKnowledgeItem extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'type',
        'title',
        'source_url',
        'original_filename',
        'content',
        'char_count',
    ];

    protected $casts = [
        'char_count' => 'integer',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('agent_knowledge_items');
    }

    public function scopeAccessibleBy(Builder $query, ?User $user, ?string $workspaceId = null): Builder
    {
        if ($workspaceId !== null && $workspaceId !== '') {
            if ($user !== null && ! $user->isAdmin() && ! $user->canAccessWorkspaceId($workspaceId)) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where('workspace_id', $workspaceId);
        }

        if ($user !== null && ! $user->isAdmin()) {
            $accessibleWsIds = \Illuminate\Support\Facades\Schema::hasTable('workspaces')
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
