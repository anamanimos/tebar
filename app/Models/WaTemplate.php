<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class WaTemplate extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'name',
        'variants',
        'last_index',
        'is_active',
    ];

    protected $casts = [
        'variants' => 'array',
        'last_index' => 'integer',
        'is_active' => 'boolean',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('wa_templates');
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
     * Pick the next variant using round-robin rolling (index rotates per use).
     *
     * @return array{index: int, text: string}|null
     */
    public function rollNext(): ?array
    {
        $variants = array_values(array_filter(
            is_array($this->variants) ? $this->variants : [],
            fn ($v) => is_string($v) && trim($v) !== ''
        ));

        if ($variants === []) {
            return null;
        }

        $index = ((int) $this->last_index + 1) % count($variants);

        $this->update(['last_index' => $index]);

        return ['index' => $index, 'text' => $variants[$index]];
    }

    /**
     * Replace {{variable}} placeholders with values.
     *
     * @param  array<string, string>  $data
     */
    public static function renderText(string $text, array $data = []): string
    {
        return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', function ($m) use ($data) {
            $key = strtolower($m[1]);

            return $data[$key] ?? ($data[$m[1]] ?? $m[0]);
        }, $text);
    }

    /**
     * Extract all {{variable}} placeholders used in the template texts.
     *
     * @param  array<int, string>  $texts
     * @return array<int, string>
     */
    public static function extractVariables(array $texts): array
    {
        $vars = [];

        foreach ($texts as $text) {
            if (preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', (string) $text, $m)) {
                foreach ($m[1] as $name) {
                    $vars[strtolower($name)] = true;
                }
            }
        }

        return array_keys($vars);
    }
}
