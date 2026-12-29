<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class IdeaColumn extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'name',
        'sort_order',
        'is_ready_column',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_ready_column' => 'boolean',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('idea_columns');
    }

    public function ideas(): HasMany
    {
        return $this->hasMany(Idea::class, 'column_id')->orderBy('sort_order')->orderBy('id');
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

            return $query->where(function (Builder $q) use ($user, $accessibleWsIds): void {
                $q->where('user_id', $user->id);
                if ($accessibleWsIds !== []) {
                    $q->orWhereIn('workspace_id', $accessibleWsIds);
                }
            });
        }

        return $query->whereNull('workspace_id');
    }

    /**
     * Ensure default Kanban columns (`Ide`, `Dikerjakan`, `Siap`) exist for the workspace/user.
     *
     * @return Collection<int, IdeaColumn>
     */
    public static function ensureDefaults(?User $user, ?string $workspaceId = null): Collection
    {
        if (! self::tableReady()) {
            return new Collection();
        }

        $ws = trim((string) $workspaceId);
        $query = self::query()->accessibleBy($user, $ws !== '' ? $ws : null);
        $cols = $query->orderBy('sort_order')->orderBy('id')->get();

        if ($cols->isNotEmpty()) {
            return $cols;
        }

        $defaults = [
            ['name' => 'Ide', 'sort_order' => 1, 'is_ready_column' => false],
            ['name' => 'Dikerjakan', 'sort_order' => 2, 'is_ready_column' => false],
            ['name' => 'Siap', 'sort_order' => 3, 'is_ready_column' => true],
        ];

        $created = new Collection();
        foreach ($defaults as $item) {
            $created->push(self::query()->create([
                'workspace_id' => $ws !== '' ? $ws : null,
                'user_id' => $user?->id,
                'name' => $item['name'],
                'sort_order' => $item['sort_order'],
                'is_ready_column' => $item['is_ready_column'],
            ]));
        }

        return $created;
    }
}
