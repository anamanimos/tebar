<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class InstagramConnection extends Model
{
    protected $fillable = [
        'user_id',
        'workspace_id',
        'tebar_account_id',
        'session_name',
        'ig_user_id',
        'username',
        'display_name',
        'avatar_url',
        'login_method',
        'proxy',
        'session_settings',
        'status',
        'last_error',
        'suspended_reason',
        'cooldown_until',
        'connected_at',
    ];

    protected $casts = [
        'session_settings' => 'array',
        'cooldown_until' => 'datetime',
        'connected_at' => 'datetime',
    ];

    protected $hidden = [
        'session_settings',
        'proxy',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('instagram_connections');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function syntheticAccountId(): string
    {
        return 'ig_priv:'.$this->id;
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

            return $query->where(function ($q) use ($user, $accessibleWsIds) {
                $q->where('user_id', $user->id);
                if ($accessibleWsIds !== []) {
                    $q->orWhereIn('workspace_id', $accessibleWsIds);
                }
            });
        }

        return $query;
    }
}
