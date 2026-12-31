<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class IgMediaSnapshot extends Model
{
    protected $fillable = [
        'instagram_connection_id',
        'workspace_id',
        'media_pk',
        'media_id',
        'code',
        'media_type',
        'product_type',
        'caption',
        'thumbnail_url',
        'taken_at',
        'like_count',
        'comment_count',
        'view_count',
        'save_count',
        'share_count',
        'reach_count',
        'impression_count',
        'follow_count',
        'profile_view_count',
        'unanswered_comments',
        'outlier_score',
        'engagement_rate',
        'last_synced_at',
    ];

    protected $casts = [
        'taken_at' => 'datetime',
        'last_synced_at' => 'datetime',
        'media_type' => 'integer',
        'like_count' => 'integer',
        'comment_count' => 'integer',
        'view_count' => 'integer',
        'save_count' => 'integer',
        'share_count' => 'integer',
        'reach_count' => 'integer',
        'impression_count' => 'integer',
        'follow_count' => 'integer',
        'profile_view_count' => 'integer',
        'unanswered_comments' => 'integer',
        'outlier_score' => 'float',
        'engagement_rate' => 'float',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('ig_media_snapshots');
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(InstagramConnection::class, 'instagram_connection_id');
    }

    public function totalInteractions(): int
    {
        return $this->like_count
            + $this->comment_count
            + (int) ($this->save_count ?? 0)
            + (int) ($this->share_count ?? 0);
    }

    public function permalink(): ?string
    {
        $code = trim((string) $this->code);
        if ($code === '') {
            return null;
        }

        if ($this->product_type === 'clips') {
            return 'https://www.instagram.com/reel/'.$code.'/';
        }

        return 'https://www.instagram.com/p/'.$code.'/';
    }
}
