<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Contact extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'name',
        'phone',
        'email',
        'tags',
        'notes',
    ];

    protected $casts = [
        'tags' => 'array',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('contacts');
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

    /**
     * Normalize an Indonesian phone number to E.164-ish digits (62...).
     */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: '';

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '62')) {
            return $digits;
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }
}
