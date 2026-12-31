<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class IgAccountSnapshot extends Model
{
    protected $fillable = [
        'instagram_connection_id',
        'workspace_id',
        'snapshot_date',
        'captured_at',
        'follower_count',
        'following_count',
        'media_count',
        'is_business',
        'total_likes',
        'total_comments',
        'total_views',
        'reach_count',
        'impressions_count',
        'profile_views',
        'bio_link_clicks',
        'saves_count',
        'shares_count',
        'unanswered_comments_count',
        'best_hour_wib',
        'audience_payload',
        'insights_error',
        'raw_meta',
    ];

    protected $casts = [
        'captured_at' => 'datetime',
        'follower_count' => 'integer',
        'following_count' => 'integer',
        'media_count' => 'integer',
        'is_business' => 'boolean',
        'total_likes' => 'integer',
        'total_comments' => 'integer',
        'total_views' => 'integer',
        'reach_count' => 'integer',
        'impressions_count' => 'integer',
        'profile_views' => 'integer',
        'bio_link_clicks' => 'integer',
        'saves_count' => 'integer',
        'shares_count' => 'integer',
        'unanswered_comments_count' => 'integer',
        'audience_payload' => 'array',
        'raw_meta' => 'array',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('ig_account_snapshots');
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(InstagramConnection::class, 'instagram_connection_id');
    }
}
