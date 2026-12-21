<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('docker_registries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('registry_url')->default('docker.io');
            $table->string('username');
            $table->text('encrypted_token');
            $table->timestamps();
            $table->unique(['user_id', 'registry_url', 'username']);
        });

        Schema::create('docker_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_agent_id')->constrained('server_agents')->cascadeOnDelete();
            $table->foreignId('registry_id')->nullable()->constrained('docker_registries')->nullOnDelete();
            $table->string('repository');
            $table->string('tag')->default('latest');
            $table->string('image_id')->nullable();
            $table->string('digest')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->unique(['server_agent_id', 'repository', 'tag']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('docker_images');
        Schema::dropIfExists('docker_registries');
    }
};
