<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class Agent extends Model
{
    public const DEFAULT_HANDOFF_KEYWORDS = [
        'admin',
        'cs',
        'manusia',
        'orang',
        'stop',
        'berhenti',
    ];

    protected $fillable = [
        'workspace_id',
        'user_id',
        'name',
        'is_active',
        'instructions',
        'model',
        'handoff_keywords',
        'handoff_on_angry',
        'handoff_on_missing_knowledge',
        'ai_notice_enabled',
        'max_steps',
        'wa_connection_ids',
        'knowledge_item_ids',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'handoff_keywords' => 'array',
        'handoff_on_angry' => 'boolean',
        'handoff_on_missing_knowledge' => 'boolean',
        'ai_notice_enabled' => 'boolean',
        'max_steps' => 'integer',
        'wa_connection_ids' => 'array',
        'knowledge_item_ids' => 'array',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('agents');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AgentRun::class);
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
