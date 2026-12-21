<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContainerEnvironment extends Model
{
    protected $table = 'container_environment';

    protected $fillable = ['container_id', 'name', 'value', 'is_secret'];

    protected $casts = ['is_secret' => 'boolean'];
}
