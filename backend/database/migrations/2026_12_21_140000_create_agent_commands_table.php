<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_commands', function (Blueprint $table) {
            $table->id();
            $table->string('agent_id');
            $table->string('request_id')->nullable()->index();
            $table->json('message');
            $table->timestamp('processed_at')->nullable()->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->index(['agent_id', 'processed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_commands');
    }
};
