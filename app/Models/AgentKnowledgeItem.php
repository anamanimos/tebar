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
            return $query->where('workspace_id', $workspaceId);
        }

        if ($user !== null && ! $user->isAdmin()) {
            return $query->where('user_id', $user->id);
        }

        return $query;
    }
}
