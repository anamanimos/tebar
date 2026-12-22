<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class WhatsappNewsletter extends Model
{
    protected $fillable = [
        'workspace_id',
        'whatsapp_connection_id',
        'newsletter_jid',
        'name',
        'avatar_url',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('whatsapp_newsletters');
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(WhatsappConnection::class, 'whatsapp_connection_id');
    }

    public function scopeAccessibleBy(Builder $query, ?User $user, ?string $workspaceId = null): Builder
    {
        if ($workspaceId !== null && $workspaceId !== '') {
            return $query->where('workspace_id', $workspaceId);
        }

        if ($user !== null && ! $user->isAdmin()) {
            return $query->whereHas('connection', fn (Builder $q) => $q->where('user_id', $user->id));
        }

        return $query;
    }
}
