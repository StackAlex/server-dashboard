<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('docker_containers', function (Blueprint $table) {
            if (!Schema::hasColumn('docker_containers', 'server_agent_id')) {
                $table->unsignedBigInteger('server_agent_id')->nullable()->index();
            }
            if (!Schema::hasColumn('docker_containers', 'status')) {
                $table->string('status')->nullable();
            }
            if (!Schema::hasColumn('docker_containers', 'state')) {
                $table->string('state')->nullable();
            }
            if (!Schema::hasColumn('docker_containers', 'project_path')) {
                $table->string('project_path')->nullable();
            }
            if (!Schema::hasColumn('docker_containers', 'ports')) {
                $table->json('ports')->nullable();
            }
            if (!Schema::hasColumn('docker_containers', 'volumes')) {
                $table->json('volumes')->nullable();
            }
            if (!Schema::hasColumn('docker_containers', 'restart_policy')) {
                $table->string('restart_policy')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('docker_containers', function (Blueprint $table) {
            foreach ([
                'server_agent_id', 'status', 'state', 'project_path',
                'ports', 'volumes', 'restart_policy',
            ] as $column) {
                if (Schema::hasColumn('docker_containers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
