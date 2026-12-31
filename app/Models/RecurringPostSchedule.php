<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class RecurringPostSchedule extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAUSED = 'paused';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELED = 'canceled';

    protected $fillable = [
        'workspace_id',
        'user_id',
        'title',
        'content',
        'targets',
        'media_ids',
        'media_asset_ids',
        'media_urls',
        'interval_minutes',
        'start_at',
        'end_at',
        'max_runs',
        'runs_count',
        'status',
        'next_run_at',
        'last_run_at',
        'last_status',
        'last_error',
    ];

    protected $casts = [
        'targets' => 'array',
        'media_ids' => 'array',
        'media_asset_ids' => 'array',
        'media_urls' => 'array',
        'interval_minutes' => 'integer',
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'max_runs' => 'integer',
        'runs_count' => 'integer',
        'next_run_at' => 'datetime',
        'last_run_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('recurring_post_schedules');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(RecurringPostRun::class, 'schedule_id');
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

            return $query->where(function (Builder $q) use ($user, $accessibleWsIds): void {
                $q->where('user_id', $user->id);
                if ($accessibleWsIds !== []) {
                    $q->orWhereIn('workspace_id', $accessibleWsIds);
                }
            });
        }

        return $query;
    }

    public function intervalHumanLabel(): string
    {
        $mins = (int) $this->interval_minutes;
        if ($mins <= 0 && (int) ($this->max_runs ?? 0) === 1) {
            return 'Jadwal 1x (Sekali Terbit)';
        }

        $mins = max(1, $mins);
        if ($mins % (7 * 1440) === 0) {
            return 'Setiap '.($mins / (7 * 1440)).' Minggu';
        }
        if ($mins % 1440 === 0) {
            return 'Setiap '.($mins / 1440).' Hari';
        }
        if ($mins % 60 === 0) {
            return 'Setiap '.($mins / 60).' Jam';
        }

        return "Setiap {$mins} Menit";
    }
}
