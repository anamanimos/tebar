<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Workspace extends Model
{
    use HasUuids;

    protected $fillable = [
        'id',
        'owner_id',
        'name',
        'external_id',
        'is_default',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')
            ->withPivot(['role', 'added_by'])
            ->withTimestamps();
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner_id !== null && (int) $this->owner_id === (int) $user->id;
    }

    public function canBeManagedBy(User $user): bool
    {
        return $user->isAdmin() || $this->isOwnedBy($user);
    }

    public function canBeAccessedBy(User $user): bool
    {
        if ($this->canBeManagedBy($user)) {
            return true;
        }

        return $this->members()->where('users.id', $user->id)->exists();
    }
}
