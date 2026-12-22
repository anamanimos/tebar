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

#[Fillable(['name', 'email', 'password', 'role', 'sso_provider', 'sso_id', 'is_active', 'email_verified_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_USER = 'user';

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
        return $this->role === self::ROLE_ADMIN;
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

    public function accessibleWorkspacesQuery(): Builder
    {
        if ($this->isAdmin()) {
            return Workspace::query();
        }

        return Workspace::query()->where(function (Builder $q) {
            $q->where('owner_id', $this->id)
                ->orWhereHas('members', function (Builder $m) {
                    $m->where('users.id', $this->id);
                });
        });
    }

    public function canAccessWorkspaceId(?string $workspaceId): bool
    {
        if ($workspaceId === null || $workspaceId === '') {
            return true;
        }

        if ($this->isAdmin()) {
            return Workspace::query()->where('id', $workspaceId)->exists();
        }

        return $this->accessibleWorkspacesQuery()->where('workspaces.id', $workspaceId)->exists();
    }
}
