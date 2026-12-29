<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class IgAutomationLog extends Model
{
    protected $fillable = [
        'rule_id',
        'instagram_connection_id',
        'workspace_id',
        'event_type',
        'external_item_id',
        'actor_ig_user_id',
        'actor_username',
        'thread_id',
        'incoming_text',
        'reply_text',
        'status',
        'error_message',
        'executed_at',
    ];

    protected $casts = [
        'executed_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('ig_automation_logs');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(IgAutomationRule::class, 'rule_id');
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(InstagramConnection::class, 'instagram_connection_id');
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

            return $query->where(function (Builder $q) use ($accessibleWsIds): void {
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
