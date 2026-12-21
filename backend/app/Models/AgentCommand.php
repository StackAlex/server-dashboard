<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgentCommand extends Model
{
    protected $fillable = [
        'agent_id',
        'request_id',
        'message',
        'processed_at',
        'expires_at',
    ];

    protected $casts = [
        'message' => 'array',
        'processed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];
}
