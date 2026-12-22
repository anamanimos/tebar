<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentRun extends Model
{
    protected $fillable = [
        'agent_id',
        'workspace_id',
        'whatsapp_conversation_id',
        'source',
        'customer_name',
        'user_message',
        'agent_reply',
        'status',
        'handoff_reason',
        'model_used',
        'steps_used',
    ];

    protected $casts = [
        'steps_used' => 'integer',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
