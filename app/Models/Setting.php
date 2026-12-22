<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Setting extends Model
{
    protected $fillable = [
        'user_id',
        'key',
        'value',
    ];

    /**
     * Safely read one setting value by key (returns $default if table absent or empty).
     */
    public static function getValue(string $key, ?string $default = null, ?int $userId = null): ?string
    {
        $many = static::getMany([$key], $userId);

        return array_key_exists($key, $many) && $many[$key] !== '' ? $many[$key] : $default;
    }

    /**
     * Safely read multiple settings as [key => value].
     *
     * @param  array<int, string>  $keys
     * @return array<string, string>
     */
    public static function getMany(array $keys, ?int $userId = null): array
    {
        try {
            if ($keys === [] || ! Schema::hasTable('settings')) {
                return [];
            }

            $hasUserId = Schema::hasColumn('settings', 'user_id');
            if (! $hasUserId) {
                $rows = static::query()->whereIn('key', $keys)->get(['key', 'value']);
                $out = [];
                foreach ($rows as $row) {
                    if ($row->value !== null && $row->value !== '') {
                        $out[(string) $row->key] = (string) $row->value;
                    }
                }

                return $out;
            }

            $targetUid = $userId === 0 ? null : ($userId ?? auth()->id());
            $rows = static::query()
                ->whereIn('key', $keys)
                ->where(function ($q) use ($targetUid): void {
                    $q->whereNull('user_id')->orWhere('user_id', 0);
                    if ($targetUid !== null) {
                        $q->orWhere('user_id', $targetUid);
                    }
                })
                ->orderByRaw('CASE WHEN user_id IS NULL OR user_id = 0 THEN 0 ELSE 1 END ASC')
                ->orderBy('id')
                ->get(['user_id', 'key', 'value']);

            $out = [];
            foreach ($rows as $row) {
                if ($row->value !== null && $row->value !== '') {
                    $out[(string) $row->key] = (string) $row->value;
                }
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Upsert key-value setting pairs into the settings table.
     *
     * @param  array<string, string|null>  $pairs
     */
    public static function setMany(array $pairs, ?int $userId = null): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $hasUserId = Schema::hasColumn('settings', 'user_id');
        $effectiveUserId = $userId === 0 ? null : ($userId ?? auth()->id());

        foreach ($pairs as $key => $value) {
            $k = trim((string) $key);
            if ($k === '') {
                continue;
            }
            $v = $value === null ? '' : trim((string) $value);

            if ($hasUserId) {
                static::query()->updateOrCreate(
                    ['key' => $k, 'user_id' => $effectiveUserId],
                    ['value' => $v]
                );
            } else {
                static::query()->updateOrCreate(
                    ['key' => $k],
                    ['value' => $v]
                );
            }
        }
    }
}
