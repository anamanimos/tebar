<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

class LocalDraft extends Model
{
    protected $fillable = [
        'kind',
        'profile_id',
        'title',
        'items_count',
        'payload',
    ];

    protected $casts = [
        'items_count' => 'integer',
        'payload' => 'array',
    ];

    public static function tableReady(): bool
    {
        try {
            return Schema::hasTable('local_drafts');
        } catch (Throwable) {
            return false;
        }
    }

    public function scopeForWorkspace(Builder $query, string $profileId): Builder
    {
        if ($profileId === '') {
            return $query;
        }

        return $query->where(function (Builder $sub) use ($profileId) {
            $sub->where('profile_id', $profileId)
                ->orWhere('profile_id', '')
                ->orWhereNull('profile_id');
        });
    }

    public function toSummaryArray(bool $includePayload = false): array
    {
        $updatedFormatted = '';
        if ($this->updated_at !== null) {
            $updatedFormatted = Carbon::parse($this->updated_at)
                ->setTimezone('Asia/Jakarta')
                ->format('d M Y · H:i').' WIB';
        }

        $data = [
            'id' => $this->id,
            'kind' => $this->kind,
            'profile_id' => $this->profile_id,
            'title' => $this->title,
            'items_count' => $this->items_count,
            'updated_at_formatted' => $updatedFormatted,
            'resume_url' => $this->kind === 'bulk'
                ? route('posts.bulk', ['draft' => $this->id])
                : route('posts.create', ['draft' => $this->id]),
        ];

        if ($includePayload) {
            $data['payload'] = is_array($this->payload) ? $this->payload : [];
        }

        return $data;
    }
}
