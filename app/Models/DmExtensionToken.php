<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class DmExtensionToken extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'token_hash',
        'token_prefix',
        'last_used_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('dm_extension_tokens');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function authenticatePlainToken(?string $plainToken): ?self
    {
        $raw = trim((string) $plainToken);
        if ($raw === '' || ! self::tableReady()) {
            return null;
        }

        $hash = hash('sha256', $raw);
        $record = self::query()->with('user')->where('token_hash', $hash)->first();
        if (! $record || ! $record->user || ! $record->user->is_active) {
            return null;
        }

        $record->forceFill(['last_used_at' => now()])->save();

        return $record;
    }
}
