<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('docker_containers', 'compose_yaml')) {
            Schema::table('docker_containers', function (Blueprint $table) {
                $table->text('compose_yaml')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('docker_containers', 'compose_yaml')) {
            Schema::table('docker_containers', function (Blueprint $table) {
                $table->dropColumn('compose_yaml');
            });
        }
    }
};
