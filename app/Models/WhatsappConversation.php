<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class WhatsappConversation extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_NEEDS_HUMAN = 'needs_human';

    public const STATUS_RESOLVED = 'resolved';

    protected $fillable = [
        'workspace_id',
        'whatsapp_connection_id',
        'contact_jid',
        'contact_phone',
        'contact_name',
        'avatar_url',
        'status',
        'unread_count',
        'last_message_preview',
        'last_message_at',
    ];

    protected $casts = [
        'unread_count' => 'integer',
        'last_message_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('whatsapp_conversations');
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(WhatsappConnection::class, 'whatsapp_connection_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class, 'whatsapp_conversation_id');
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

            if ($accessibleWsIds === []) {
                return $query->whereRaw('1 = 0');
            }

            return $query->whereIn('workspace_id', $accessibleWsIds);
        }

        return $query;
    }
}
