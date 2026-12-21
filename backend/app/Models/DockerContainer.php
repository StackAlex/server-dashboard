<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DockerContainer extends Model
{
    protected $fillable = [
        'server_agent_id', 'docker_id', 'name', 'image', 'status', 'state',
        'use_proxy', 'project_path', 'ports', 'volumes', 'restart_policy',
        'compose_yaml',
    ];

    protected $casts = [
        'use_proxy' => 'boolean',
        'ports' => 'array',
        'volumes' => 'array',
    ];

    public function environment()
    {
        return $this->hasMany(ContainerEnvironment::class, 'container_id');
    }

    public function agent()
    {
        return $this->belongsTo(ServerAgent::class, 'server_agent_id');
    }
}
