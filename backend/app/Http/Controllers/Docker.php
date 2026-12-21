<?php

namespace App\Http\Controllers;

use App\Models\ContainerEnvironment;
use App\Models\DockerContainer;
use App\Models\ServerAgent;
use App\Models\ServerSettings;
use App\Services\AgentWebSocketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Docker extends Controller
{
    public function __construct(protected AgentWebSocketService $webSocketService) {}

    public function getContainers(): JsonResponse
    {
        $agent = $this->mainAgent();
        if (!$agent) {
            return response()->json(['error' => 'Main agent is not configured'], 422);
        }

        return response()->json([
            'containers' => DockerContainer::with(['environment', 'agent:id,agent_id,name'])
                ->where('server_agent_id', $agent->id)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:63', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/'],
            'image' => ['required_without:compose_yaml', 'nullable', 'string', 'max:255'],
            'compose_yaml' => ['nullable', 'string', 'max:500000'],
            'project_path' => ['nullable', 'string', 'max:63', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/'],
            'ports' => ['nullable', 'array'], 'ports.*' => ['string', 'max:100'],
            'volumes' => ['nullable', 'array'], 'volumes.*' => ['string', 'max:255'],
            'restart_policy' => ['nullable', 'in:no,always,on-failure,unless-stopped'],
            'use_proxy' => ['nullable', 'boolean'],
            'environment' => ['nullable', 'array'],
            'environment.*.name' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z_][A-Za-z0-9_]*$/'],
            'environment.*.value' => ['nullable', 'string'],
            'environment.*.is_secret' => ['nullable', 'boolean'],
        ]);

        $agent = $this->mainAgent();
        if (!$agent) {
            return response()->json(['error' => 'Main agent is not configured'], 422);
        }

        $container = DB::transaction(function () use ($data, $agent) {
            $container = DockerContainer::create([
                'server_agent_id' => $agent->id, 'name' => $data['name'],
                // A Compose project is represented by its primary container in
                // the existing containers table. The agent starts the complete
                // project from compose_yaml.
                'image' => $data['image'] ?? 'compose-project',
                'compose_yaml' => $data['compose_yaml'] ?? null,
                'project_path' => $data['project_path'] ?? $data['name'],
                'ports' => $data['ports'] ?? [], 'volumes' => $data['volumes'] ?? [],
                'restart_policy' => $data['restart_policy'] ?? 'unless-stopped',
                'use_proxy' => $data['use_proxy'] ?? false, 'status' => 'provisioning',
            ]);
            foreach ($data['environment'] ?? [] as $variable) {
                $container->environment()->create([
                    'name' => $variable['name'], 'value' => $variable['value'] ?? null,
                    'is_secret' => $variable['is_secret'] ?? false,
                ]);
            }
            return $container->load('environment');
        });

        $this->queueContainerCommand($agent, 'create', $container);
        return response()->json($container, 202);
    }

    public function update(Request $request, DockerContainer $container): JsonResponse
    {
        $data = $request->validate([
            'use_proxy' => ['required', 'boolean'],
            'environment' => ['nullable', 'array'],
            'environment.*.name' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z_][A-Za-z0-9_]*$/'],
            'environment.*.value' => ['nullable', 'string'],
            'environment.*.is_secret' => ['nullable', 'boolean'],
        ]);

        $container->update(['use_proxy' => $data['use_proxy']]);
        if (array_key_exists('environment', $data)) {
            $container->environment()->delete();
            foreach ($data['environment'] ?? [] as $variable) {
                $container->environment()->create([
                    'name' => $variable['name'], 'value' => $variable['value'] ?? null,
                    'is_secret' => $variable['is_secret'] ?? false,
                ]);
            }
        }

        $agent = ServerAgent::find($container->server_agent_id);
        if (!$agent) return response()->json(['error' => 'Container agent not found'], 404);
        $container->update(['status' => 'reconfiguring']);
        $this->queueContainerCommand($agent, 'create', $container->fresh('environment'));
        return response()->json($container->fresh(['environment', 'agent']), 202);
    }

    public function start(DockerContainer $container): JsonResponse { return $this->queueAction($container, 'start'); }
    public function stop(DockerContainer $container): JsonResponse { return $this->queueAction($container, 'stop'); }
    public function restart(DockerContainer $container): JsonResponse { return $this->queueAction($container, 'restart'); }

    public function destroy(DockerContainer $container): JsonResponse
    {
        // Remove the database row immediately. The UI should not keep a
        // deleted container in the list while waiting for the agent.
        if ($container->docker_id) {
            $agent = ServerAgent::find($container->server_agent_id);
            if ($agent) {
                $this->queueContainerCommand($agent, 'remove', $container);
            }
        }

        $container->delete();

        return response()->json(['success' => true]);
    }

    private function queueAction(DockerContainer $container, string $action): JsonResponse
    {
        $agent = ServerAgent::find($container->server_agent_id);
        if (!$agent) return response()->json(['error' => 'Container agent not found'], 404);
        $this->queueContainerCommand($agent, $action, $container);
        $container->update(['status' => $action . '_queued']);
        return response()->json($container->fresh('environment'), 202);
    }

    private function queueContainerCommand(ServerAgent $agent, string $action, DockerContainer $container): void
    {
        $environment = $container->environment->mapWithKeys(
            fn (ContainerEnvironment $item) => [$item->name => $item->value]
        )->all();

        $this->webSocketService->queueToAgent($agent->agent_id, [
            'type' => 'docker:container:' . $action,
            'request_id' => (string) Str::uuid(),
            'payload' => [
                'container_id' => $container->id, 'name' => $container->name,
                'image' => $container->image, 'project_path' => $container->project_path,
                'compose_yaml' => $container->compose_yaml,
                'ports' => $container->ports ?? [], 'volumes' => $container->volumes ?? [],
                'restart_policy' => $container->restart_policy ?? 'unless-stopped',
                'environment' => $environment,
                'use_proxy' => (bool) $container->use_proxy,
                'proxy_url' => $container->use_proxy ? $this->dockerProxyUrl() : null,
            ],
        ]);
    }

    private function mainAgent(): ?ServerAgent
    {
        $id = ServerSettings::where('settings', 'Main_agent')->first()?->value[0] ?? null;
        return $id ? ServerAgent::find($id) : null;
    }

    private function dockerProxyUrl(): ?string
    {
        $value = ServerSettings::where('settings', 'Docker_Proxy_URL')->first()?->value;
        $value = is_array($value) ? ($value[0] ?? null) : $value;
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
