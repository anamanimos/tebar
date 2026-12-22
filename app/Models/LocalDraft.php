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
        'user_id',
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

    public function scopeAccessibleBy(Builder $query, ?User $user, string $profileId = ''): Builder
    {
        if (! $user || $user->isAdmin()) {
            return $this->scopeForWorkspace($query, $profileId);
        }

        if ($profileId !== '' && $user->canAccessWorkspaceId($profileId)) {
            return $query->where(function (Builder $sub) use ($user, $profileId) {
                $sub->where('profile_id', $profileId)
                    ->orWhere(function (Builder $personal) use ($user) {
                        $personal->where('user_id', $user->id)
                            ->where(fn (Builder $emptyWs) => $emptyWs->whereNull('profile_id')->orWhere('profile_id', ''));
                    });
            });
        }

        return $query->where('user_id', $user->id);
    }

    public function belongsToWorkspace(?string $activeProfileId): bool
    {
        $active = trim((string) ($activeProfileId ?? ''));
        $draftWs = trim((string) ($this->profile_id ?? ''));
        if ($active === '' || $draftWs === '') {
            return true;
        }

        return $draftWs === $active;
    }

    public function canBeAccessedBy(?User $user, ?string $activeProfileId = null): bool
    {
        if ($activeProfileId !== null && ! $this->belongsToWorkspace($activeProfileId)) {
            return false;
        }
        if (! $user || $user->isAdmin()) {
            return true;
        }
        if ((int) $this->user_id === (int) $user->id) {
            return true;
        }
        if ($this->profile_id !== null && $this->profile_id !== '' && $user->canAccessWorkspaceId((string) $this->profile_id)) {
            return true;
        }

        return false;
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
