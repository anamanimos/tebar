<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Setting extends Model
{
    protected $fillable = [
        'user_id',
        'key',
        'value',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function resolveUserId(?int $userId = null): ?int
    {
        if ($userId !== null) {
            return $userId > 0 ? $userId : null;
        }

        try {
            if (Auth::check()) {
                return (int) Auth::id();
            }
        } catch (Throwable) {
            // Console / early boot fallback
        }

        return null;
    }

    /**
     * Safely read one setting value by key scoped to a user (returns $default if table absent or empty).
     */
    public static function getValue(string $key, ?string $default = null, ?int $userId = null): ?string
    {
        try {
            if (! Schema::hasTable('settings')) {
                return $default;
            }

            $uid = static::resolveUserId($userId);
            $hasUserId = Schema::hasColumn('settings', 'user_id');

            $query = static::query()->where('key', $key);
            if ($hasUserId) {
                if ($uid !== null) {
                    $query->where('user_id', $uid);
                } else {
                    $query->whereNull('user_id');
                }
            }

            $row = $query->first();
            if ($row === null || $row->value === null || $row->value === '') {
                return $default;
            }

            return (string) $row->value;
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * Safely read multiple settings as [key => value] scoped to a user.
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

            $uid = static::resolveUserId($userId);
            $hasUserId = Schema::hasColumn('settings', 'user_id');

            $query = static::query()->whereIn('key', $keys);
            if ($hasUserId) {
                if ($uid !== null) {
                    $query->where('user_id', $uid);
                } else {
                    $query->whereNull('user_id');
                }
            }

            $rows = $query->get(['key', 'value']);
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
     * Upsert key-value setting pairs into the settings table scoped to a user.
     *
     * @param  array<string, string|null>  $pairs
     */
    public static function setMany(array $pairs, ?int $userId = null): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $uid = static::resolveUserId($userId);
        $hasUserId = Schema::hasColumn('settings', 'user_id');

        foreach ($pairs as $key => $value) {
            $k = trim((string) $key);
            if ($k === '') {
                continue;
            }
            $v = $value === null ? '' : trim((string) $value);
            $match = $hasUserId ? ['user_id' => $uid, 'key' => $k] : ['key' => $k];
            static::query()->updateOrCreate($match, ['value' => $v]);
        }
    }
}
