<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class WhatsappConnection extends Model
{
    protected $fillable = [
        'user_id',
        'workspace_id',
        'device_id',
        'display_name',
        'phone',
        'status',
        'qr_link',
        'last_error',
        'connected_at',
    ];

    protected $casts = [
        'connected_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('whatsapp_connections');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function syntheticAccountId(): string
    {
        return 'wa:'.$this->id;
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
