<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class IgDmTargetGroupItem extends Model
{
    protected $fillable = [
        'group_id',
        'workspace_id',
        'ig_user_id',
        'username',
        'full_name',
        'avatar_url',
        'biography',
        'follower_count',
        'is_private',
        'is_verified',
        'source_label',
        'is_selected',
        'ai_score',
        'ai_reason',
        'ai_relevant',
        'engagement_status',
        'engaged_at',
        'engaged_connection_id',
    ];

    protected $casts = [
        'follower_count' => 'integer',
        'is_private' => 'boolean',
        'is_verified' => 'boolean',
        'is_selected' => 'boolean',
        'ai_score' => 'integer',
        'ai_relevant' => 'boolean',
        'engaged_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('ig_dm_target_group_items');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(IgDmTargetGroup::class, 'group_id');
    }
}
