<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class IgDmOptout extends Model
{
    protected $fillable = [
        'workspace_id',
        'ig_user_id',
        'username',
        'reason',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('ig_dm_optouts');
    }
}
