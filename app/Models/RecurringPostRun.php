<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class RecurringPostRun extends Model
{
    protected $fillable = [
        'schedule_id',
        'workspace_id',
        'status',
        'summary',
        'error_message',
        'results',
        'executed_at',
    ];

    protected $casts = [
        'results' => 'array',
        'executed_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('recurring_post_runs');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(RecurringPostSchedule::class, 'schedule_id');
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

            if ($accessibleWsIds !== []) {
                return $query->whereIn('workspace_id', $accessibleWsIds);
            }

            return $query->whereRaw('1 = 0');
        }

        return $query;
    }
}
