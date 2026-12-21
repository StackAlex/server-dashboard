
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('container_environment', function (Blueprint $table) {
            $table->id();

            $table->foreignId('container_id')
                ->constrained('docker_containers')
                ->cascadeOnDelete();

            $table->string('name');
            $table->text('value')->nullable();
            $table->boolean('is_secret')->default(false);

            $table->timestamps();

            $table->unique(['container_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('container_environment');
    }
};
