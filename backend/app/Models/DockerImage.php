<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DockerImage extends Model
{
    protected $fillable = [
        'server_agent_id', 'registry_id', 'repository', 'tag',
        'image_id', 'digest', 'size', 'status',
    ];
}
