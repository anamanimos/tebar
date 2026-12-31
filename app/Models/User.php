<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;

#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'sso_provider', 'sso_id', 'email_verified_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    public const ROLE_ADMIN = 'admin';

    public const ROLE_USER = 'user';

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return strtolower((string) $this->role) === self::ROLE_ADMIN;
    }

    public function ownedWorkspaces(): HasMany
    {
        return $this->hasMany(Workspace::class, 'owner_id');
    }

    public function memberWorkspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_user')
            ->withPivot(['role', 'added_by'])
            ->withTimestamps();
    }

    public function settings(): HasMany
    {
        return $this->hasMany(Setting::class, 'user_id');
    }

    public function apiKeys(): HasMany
    {
        return $this->hasMany(UserApiKey::class);
    }

    public function accessibleWorkspacesQuery(): Builder
    {
        $query = Workspace::query();
        if ($this->isAdmin() || ! Schema::hasColumn('workspaces', 'owner_id')) {
            return $query;
        }

        return $query->where(function (Builder $q): void {
            $q->where('owner_id', $this->id);
            if (Schema::hasTable('workspace_user')) {
                $q->orWhereHas('members', function (Builder $m): void {
                    $m->where('users.id', $this->id);
                });
            }
        });
    }

    public function canAccessWorkspaceId(?string $workspaceId): bool
    {
        $clean = trim((string) $workspaceId);
        if ($clean === '') {
            return $this->isAdmin();
        }

        if ($this->isAdmin()) {
            return true;
        }

        if (! Schema::hasTable('workspaces')) {
            return false;
        }

        return $this->accessibleWorkspacesQuery()->where('workspaces.id', $clean)->exists();
    }
}
