<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CompanionMenu extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'description',
        'items',
        'is_public',
        'updated_by',
    ];

    protected $casts = [
        'items' => 'array',
        'is_public' => 'boolean',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('companion_menus');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Normalize & recursively sanitize menu tree items for companion applications.
     *
     * @param  array<int, mixed>  $items
     * @return array<int, array<string, mixed>>
     */
    public static function normalizeTree(array $items, int $depth = 0): array
    {
        if ($depth > 8) {
            return [];
        }

        $clean = [];
        foreach ($items as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }

            $label = trim((string) ($item['label'] ?? ($item['title'] ?? '')));
            if ($label === '') {
                continue;
            }

            $id = trim((string) ($item['id'] ?? ''));
            if ($id === '') {
                $id = 'item_'.Str::lower(Str::random(8)).'_'.($idx + 1);
            }

            $target = (string) ($item['target'] ?? '_self');
            if (! in_array($target, ['_self', '_blank'], true)) {
                $target = '_self';
            }

            $rawChildren = is_array($item['children'] ?? null) ? $item['children'] : [];
            $children = self::normalizeTree($rawChildren, $depth + 1);

            $entry = [
                'id' => $id,
                'label' => $label,
                'url' => trim((string) ($item['url'] ?? '')),
                'icon' => trim((string) ($item['icon'] ?? '')),
                'target' => $target,
                'badge' => trim((string) ($item['badge'] ?? '')),
                'classes' => trim((string) ($item['classes'] ?? '')),
                'children' => $children,
            ];

            if (isset($item['meta']) && is_array($item['meta']) && $item['meta'] !== []) {
                $entry['meta'] = $item['meta'];
            }

            $clean[] = $entry;
        }

        return $clean;
    }

    public function toPublicPayload(): array
    {
        return [
            'ok' => true,
            'slug' => (string) $this->slug,
            'name' => (string) $this->name,
            'description' => $this->description,
            'updated_at' => $this->updated_at?->setTimezone('Asia/Jakarta')->toIso8601String(),
            'items' => is_array($this->items) ? $this->items : [],
        ];
    }
}
