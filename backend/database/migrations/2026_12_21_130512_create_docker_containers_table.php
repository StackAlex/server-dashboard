
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('docker_containers', function (Blueprint $table) {
            $table->id();

            $table->string('docker_id')->nullable();
            $table->string('name');
            $table->string('image')->nullable();

            $table->boolean('use_proxy')->default(false);

            $table->timestamps();

            $table->unique(
                ['server_agent_id', 'docker_id']
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('docker_containers');
    }
};
