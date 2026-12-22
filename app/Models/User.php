<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'sso_provider', 'sso_id'])]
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
        return strtolower((string) $this->role) === 'admin';
    }

    public function accessibleWorkspacesQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $query = Workspace::query();
        if ($this->isAdmin() || ! \Illuminate\Support\Facades\Schema::hasColumn('workspaces', 'owner_id')) {
            return $query;
        }

        return $query->where(function ($q): void {
            $q->where('owner_id', $this->id)->orWhere('is_default', true);
        });
    }

    public function canAccessWorkspaceId(string $workspaceId): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        $clean = trim($workspaceId);
        if ($clean === '' || ! \Illuminate\Support\Facades\Schema::hasTable('workspaces')) {
            return true;
        }

        return $this->accessibleWorkspacesQuery()->where('id', $clean)->exists();
    }
}
