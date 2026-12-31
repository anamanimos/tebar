<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class WorkspaceBusinessProfile extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'business_name',
        'industry',
        'business_description',
        'ideal_audience',
        'avoid_audience',
        'target_locations',
        'brand_tone',
        'suggested_keywords',
        'ai_strategy_summary',
        'ai_analyzed_at',
    ];

    protected $casts = [
        'suggested_keywords' => 'array',
        'ai_analyzed_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('workspace_business_profiles');
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Build a compact natural-language criteria prompt from this workspace profile.
     */
    public function buildDefaultRelevancePrompt(): string
    {
        $parts = [];
        if (trim((string) $this->business_name) !== '') {
            $parts[] = 'Bisnis kami: '.$this->business_name.($this->industry ? ' ('.$this->industry.')' : '');
        }
        if (trim((string) $this->business_description) !== '') {
            $parts[] = 'Produk/Jasa: '.$this->business_description;
        }
        if (trim((string) $this->ideal_audience) !== '') {
            $parts[] = 'Target audiens relevan yang dicari: '.$this->ideal_audience;
        }
        if (trim((string) $this->avoid_audience) !== '') {
            $parts[] = 'Akun yang harus ditolak/dihindari: '.$this->avoid_audience;
        }
        if (trim((string) $this->target_locations) !== '') {
            $parts[] = 'Prioritas lokasi: '.$this->target_locations;
        }

        return implode("\n", $parts);
    }
}
