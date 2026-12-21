<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DockerRegistry extends Model
{
    protected $fillable = ['user_id', 'name', 'registry_url', 'username', 'encrypted_token'];
    protected $hidden = ['encrypted_token'];
}
