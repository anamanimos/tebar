<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * Safely read one setting value by key (returns $default if table absent or empty).
     */
    public static function getValue(string $key, ?string $default = null): ?string
    {
        try {
            if (! Schema::hasTable('settings')) {
                return $default;
            }
            $row = static::query()->where('key', $key)->first();
            if ($row === null || $row->value === null || $row->value === '') {
                return $default;
            }

            return (string) $row->value;
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * Safely read multiple settings as [key => value].
     *
     * @param  array<int, string>  $keys
     * @return array<string, string>
     */
    public static function getMany(array $keys): array
    {
        try {
            if ($keys === [] || ! Schema::hasTable('settings')) {
                return [];
            }

            $rows = static::query()->whereIn('key', $keys)->get(['key', 'value']);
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
    public static function setMany(array $pairs): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        foreach ($pairs as $key => $value) {
            $k = trim((string) $key);
            if ($k === '') {
                continue;
            }
            $v = $value === null ? '' : trim((string) $value);
            static::query()->updateOrCreate(
                ['key' => $k],
                ['value' => $v]
            );
        }
    }
}
