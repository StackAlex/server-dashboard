<?php

namespace App\Services;

use App\Models\AgentMetric;
use App\Models\ServerAgent;
use App\Models\AgentCommand;
use App\Models\DockerContainer;
use App\Models\DockerImage;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AgentWebSocketService
{
    /**
     * @var AgentSocketConnection[]
     */
    protected array $connections = [];

    /**
     * session_id => terminal connection id
     *
     * @var array<string, string>
     */
    protected array $terminalSessions = [];

    public function registerConnection(AgentSocketConnection $connection): void
    {
        $this->connections[$connection->id] = $connection;

        Log::info('Agent connected', [
            'connection' => $connection->id,
            'type' => $connection->type,
        ]);
    }

    public function disconnect(
        AgentSocketConnection $connection
    ): void {
        if ($connection->terminalSessionId) {
            unset(
                $this->terminalSessions[
                    $connection->terminalSessionId
                ]
            );
        }

        foreach ($this->terminalSessions as $sessionId => $connectionId) {
            if ($connectionId === $connection->id) {
                unset($this->terminalSessions[$sessionId]);
            }
        }

        foreach ($this->terminalRequests as $requestId => $connectionId) {
            if ($connectionId === $connection->id) {
                unset($this->terminalRequests[$requestId]);
            }
        }

        unset($this->connections[$connection->id]);

        Log::info('Agent disconnected', [
            'connection' => $connection->id,
            'type' => $connection->type,
        ]);

        $connection->close();
    }

    public function handleMessage(
        AgentSocketConnection $connection,
        string $payload
    ): void {
        $message = json_decode($payload, true);

        Log::info(
            "[{$connection->type}] Payload: " . $payload
        );

        if (!is_array($message)) {
            return;
        }

        switch ($message['type'] ?? '') {

            case 'auth':
                $this->handleAuth(
                    $connection,
                    $message['payload'] ?? []
                );
                break;

            case 'stats':
                $this->handleStats($connection, $message);
                break;

            case 'docker:containers:result':
                $this->handleDockerContainersResult(
                    $connection,
                    $message
                );
                break;

            case 'docker:containers:error':
                $this->handleDockerContainersError(
                    $connection,
                    $message
                );
                break;

            case 'docker:container:result':
                $this->handleDockerContainerResult($connection, $message);
                break;

            case 'docker:container:error':
                $this->handleDockerContainerError($connection, $message);
                break;

            case 'docker:registry:login:result':
                break;

            case 'docker:image:pull:result':
                $this->handleDockerImagePullResult($connection, $message);
                break;

            case 'docker:image:pull:error':
                $this->handleDockerImagePullError($connection, $message);
                break;

            case 'heartbeat':
                break;

            /*
             * Browser -> Agent
             */
            case 'terminal:open':
                $this->handleTerminalOpen($connection, $message);
                break;

            case 'terminal:input':
                $this->handleTerminalInput($connection, $message);
                break;

            case 'terminal:resize':
                $this->handleTerminalResize($connection, $message);
                break;

            case 'terminal:close':
                $this->handleTerminalClose($connection, $message);
                break;

            /*
             * Agent -> Browser
             */
            case 'terminal:opened':
                $this->handleTerminalOpened($connection, $message);
                break;

            case 'terminal:output':
                $this->handleTerminalOutput($connection, $message);
                break;

            case 'terminal:exit':
                $this->handleTerminalExit($connection, $message);
                break;

            default:
                Log::warning(
                    'Unknown message',
                    $message
                );
        }
    }

    protected function handleAuth(
        AgentSocketConnection $connection,
        array $payload
    ): void {
        $agentUuid = $payload['agent_id'] ?? null;
        $token = $payload['token'] ?? null;

        if (!$agentUuid || !$token) {
            $connection->send([
                'type' => 'auth:error',
                'payload' => [
                    'message' => 'Missing agent credentials',
                ],
            ]);

            $connection->close();

            return;
        }

        $agent = ServerAgent::where('agent_id', $agentUuid)->first();

        if (!$agent) {
            $connection->send([
                'type' => 'auth:error',
                'payload' => [
                    'message' => 'Agent not found',
                ],
            ]);

            $connection->close();

            return;
        }

        if (!Hash::check($token, $agent->token)) {
            $connection->send([
                'type' => 'auth:error',
                'payload' => [
                    'message' => 'Invalid token',
                ],
            ]);

            $connection->close();

            return;
        }

        $connection->authenticated = true;
        $connection->agentUuid = $agentUuid;

        $this->replaceAgentConnection(
            $agentUuid,
            $connection
        );

        $connection->send([
            'type' => 'auth:success',
            'payload' => [
                'agent_id' => $agentUuid,
            ],
        ]);

        Log::info('[Agent] Authenticated', [
            'agent_id' => $agentUuid,
            'connection' => $connection->id,
        ]);
    }
    public function replaceAgentConnection(
        string $agentUuid,
        AgentSocketConnection $newConnection
    ): void {
        foreach ($this->connections as $connection) {
            if (
                $connection->agentUuid === $agentUuid
                && $connection !== $newConnection
            ) {
                Log::info('[Agent] Replacing old connection', [
                    'agent_uuid' => $agentUuid,
                    'old_connection' => $connection->id,
                    'new_connection' => $newConnection->id,
                ]);

                $connection->send([
                    'type' => 'connection:replaced',
                    'payload' => [
                        'message' => 'Connection replaced by a new connection',
                    ],
                ]);

                $connection->close();

                unset($this->connections[$connection->id]);
            }
        }

        $this->registerConnection($newConnection);
    }
    protected function handleStats(
        AgentSocketConnection $connection,
        array $message
    ): void {
        if (!$connection->authenticated) {
            Log::warning(
                'Ignoring stats from unauthenticated agent'
            );

            return;
        }

        $payload = $message['payload'] ?? [];

        $stats = $payload['stats'] ?? null;

        $agentId =
            $payload['agent_id'] ??
            $connection->agentUuid;

        if (
            !is_array($stats) ||
            !$agentId
        ) {
            return;
        }

        AgentMetric::updateOrCreate(
            ['agent_id' => $agentId],
            ['metrics' => $stats]
        );
    }

    /*
     * ============================================================
     * Browser -> Agent
     * ============================================================
     */

    protected function handleTerminalOpen(
        AgentSocketConnection $terminal,
        array $message
    ): void {
        if ($terminal->type !== 'terminal') {
            Log::warning(
                'terminal:open received from non-terminal connection'
            );

            return;
        }

        $payload = $message['payload'] ?? [];

        $agentId = $payload['agent_id'] ?? null;

        if (!$agentId) {
            Log::warning(
                'terminal:open missing agent_id'
            );

            return;
        }

        $agent = $this->findAgentConnection(
            $agentId
        );
        Log::info('[Terminal] Agent lookup', [
            'agent_id' => $agentId,
            'found' => $agent !== null,
            'connection_id' => $agent?->id,
            'authenticated' => $agent?->authenticated,
            'agent_uuid' => $agent?->agentUuid,
        ]);
        if (!$agent) {
            Log::warning(
                'Terminal target agent not connected',
                [
                    'agent_id' => $agentId,
                ]
            );

            $terminal->send([
                'type' => 'terminal:error',
                'payload' => [
                    'message' =>
                        'Agent is not connected',
                ],
            ]);

            return;
        }

       $terminal->targetAgentUuid = $agentId;

        $requestId = $message['request_id'] ?? null;

        if (!$requestId) {
            Log::warning('terminal:open missing request_id');

            return;
        }

        $this->terminalRequests[$requestId] = $terminal->id;

        $agent->send([
            'type' => 'terminal:open',
            'request_id' => $requestId,
            'payload' => [
                'cols' => (int) ($payload['cols'] ?? 80),
                'rows' => (int) ($payload['rows'] ?? 24),
                'container_name' => $payload['container_name'] ?? null,
                'mode' => ($payload['mode'] ?? '') === 'logs' ? 'logs' : 'shell',
            ],
        ]);

        Log::info(
            'Terminal open forwarded to agent',
            [
                'agent_id' => $agentId,
                'terminal_connection' =>
                    $terminal->id,
                'agent_connection' =>
                    $agent->id,
            ]
        );
    }

    protected function handleTerminalInput(
        AgentSocketConnection $terminal,
        array $message
    ): void {
        $agent = $this->getAgentForTerminal(
            $terminal,
            $message
        );

        if (!$agent) {
            return;
        }

        $payload = $message['payload'] ?? [];

        $agent->send([
            'type' => 'terminal:input',
            'request_id' =>
                $message['request_id'] ?? null,
            'payload' => [
                'session_id' =>
                    $payload['session_id'] ?? null,

                'data' =>
                    $payload['data'] ?? '',
            ],
        ]);
    }

    protected function handleTerminalResize(
        AgentSocketConnection $terminal,
        array $message
    ): void {
        $agent = $this->getAgentForTerminal(
            $terminal,
            $message
        );

        if (!$agent) {
            return;
        }

        $payload = $message['payload'] ?? [];

        $agent->send([
            'type' => 'terminal:resize',
            'request_id' =>
                $message['request_id'] ?? null,
            'payload' => [
                'session_id' =>
                    $payload['session_id'] ?? null,

                'cols' =>
                    (int) ($payload['cols'] ?? 80),

                'rows' =>
                    (int) ($payload['rows'] ?? 24),
            ],
        ]);
    }

    protected function handleTerminalClose(
        AgentSocketConnection $terminal,
        array $message
    ): void {
        $agent = $this->getAgentForTerminal(
            $terminal,
            $message
        );

        if (!$agent) {
            return;
        }

        $payload = $message['payload'] ?? [];

        $agent->send([
            'type' => 'terminal:close',
            'request_id' =>
                $message['request_id'] ?? null,
            'payload' => [
                'session_id' =>
                    $payload['session_id'] ?? null,

                'reason' =>
                    $payload['reason'] ?? '',
            ],
        ]);
    }

    /*
     * ============================================================
     * Agent -> Browser
     * ============================================================
     */

    protected function handleTerminalOpened(
        AgentSocketConnection $agent,
        array $message
    ): void {
        if ($agent->type !== 'agent') {
            return;
        }

        if (!$agent->authenticated) {
            return;
        }

        $payload = $message['payload'] ?? [];

        $sessionId =
            $payload['session_id'] ?? null;

        if (!$sessionId) {
            Log::warning(
                'terminal:opened missing session_id'
            );

            return;
        }

        $requestId = $message['request_id'] ?? null;

        if (!$requestId) {
            Log::warning('terminal:opened missing request_id');

            return;
        }

        $connectionId = $this->terminalRequests[$requestId] ?? null;

        if (!$connectionId) {
            Log::warning(
                'Terminal request connection not found',
                [
                    'request_id' => $requestId,
                    'session_id' => $sessionId,
                ]
            );

            return;
        }

        $terminal = $this->connections[$connectionId] ?? null;

        if (
            !$terminal ||
            $terminal->type !== 'terminal' ||
            !$terminal->isOpen()
        ) {
            Log::warning(
                'Terminal connection is unavailable',
                [
                    'connection_id' => $connectionId,
                    'request_id' => $requestId,
                    'session_id' => $sessionId,
                ]
            );

            return;
        }

        if (!$terminal) {
            Log::warning(
                'No terminal connection for agent',
                [
                    'agent_id' =>
                        $agent->agentUuid,
                    'session_id' =>
                        $sessionId,
                ]
            );

            return;
        }

        $terminal->terminalSessionId =
            $sessionId;

        $this->terminalSessions[$sessionId] =
            $terminal->id;

        $terminal->send([
            'type' => 'terminal:opened',
            'request_id' =>
                $message['request_id'] ?? null,
            'payload' => [
                'session_id' => $sessionId,
            ],
        ]);

        Log::info(
            'Terminal session opened',
            [
                'session_id' => $sessionId,
                'agent_id' =>
                    $agent->agentUuid,
                'terminal_connection' =>
                    $terminal->id,
            ]
        );
    }

    protected function handleTerminalOutput(
        AgentSocketConnection $agent,
        array $message
    ): void {
        $payload = $message['payload'] ?? [];

        $sessionId = $payload['session_id'] ?? null;
        $data = $payload['data'] ?? '';

        $terminal = $this->findTerminalBySession($message);

        if (!$terminal) {
            Log::warning(
                '[terminal] Browser connection not found',
                [
                    'session_id' => $sessionId,
                ]
            );

            return;
        }

        Log::info(
            '[terminal] Sending output to browser',
            [
                'connection' => $terminal->id,
                'session_id' => $sessionId,
                'data_length' => strlen($data),
                'data' => $data,
            ]
        );

        $result = $terminal->send([
            'type' => 'terminal:output',
            'payload' => $payload,
        ]);

        Log::info(
            '[terminal] Browser send result',
            [
                'connection' => $terminal->id,
                'result' => $result,
            ]
        );
    }

    protected function handleTerminalExit(
        AgentSocketConnection $agent,
        array $message
    ): void {
        $payload = $message['payload'] ?? [];

        $sessionId =
            $payload['session_id'] ?? null;

        $terminal =
            $this->findTerminalBySession(
                $message
            );

        if (!$terminal) {
            return;
        }

        $terminal->send([
            'type' => 'terminal:exit',
            'payload' => $payload,
        ]);

        if ($sessionId) {
            unset(
                $this->terminalSessions[$sessionId]
            );

            if (
                $terminal->terminalSessionId ===
                $sessionId
            ) {
                $terminal->terminalSessionId = null;
            }
        }
    }

    /*
     * ============================================================
     * Helpers
     * ============================================================
     */

    public function sendToAgent(
        string $agentUuid,
        array $message
    ): bool {
        $timeout = 3;
        $startedAt = microtime(true);

        while (
            microtime(true) - $startedAt < $timeout
        ) {
            $connection = $this->findAgentConnection($agentUuid);

            if ($connection) {
                $connection->send($message);

                return true;
            }

            usleep(100_000);
        }

        Log::warning('[agent] Connection unavailable', [
            'agent_uuid' => $agentUuid,
        ]);

        return false;
    }

    /**
     * Queue a command for the long-running WebSocket process.
     * HTTP requests and agent:ws do not share this service instance.
     */
    public function queueToAgent(
        string $agentUuid,
        array $message
    ): bool {
        AgentCommand::create([
            'agent_id' => $agentUuid,
            'request_id' => $message['request_id'] ?? null,
            'message' => $message,
            'expires_at' => now()->addSeconds(30),
        ]);

        return true;
    }

    /**
     * Called by agent:ws. It runs in the process that owns WebSocket sockets.
     */
    public function dispatchQueuedCommands(): void
    {
        foreach (AgentCommand::query()
            ->whereNull('processed_at')
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->orderBy('id')
            ->limit(100)
            ->get() as $command) {
            $connection = $this->findAgentConnection($command->agent_id);

            if (!$connection) {
                continue;
            }

            if ($connection->send($command->message)) {
                $command->update(['processed_at' => now()]);
            }
        }

        AgentCommand::whereNotNull('processed_at')
            ->orWhere('expires_at', '<', now())
            ->delete();
    }

    protected function handleDockerContainerResult(
        AgentSocketConnection $connection,
        array $message
    ): void {
        if (!$connection->authenticated) {
            return;
        }

        $payload = $message['payload'] ?? [];
        $container = DockerContainer::find($payload['container_id'] ?? null);

        if ($container) {
            if (($message['type'] ?? '') === 'docker:container:result'
                && ($payload['action'] ?? '') === 'remove') {
                $container->delete();
                return;
            }

            $container->update([
                'docker_id' => $payload['docker_id'] ?? $container->docker_id,
                'status' => $payload['status'] ?? 'created',
                'state' => $payload['state'] ?? null,
            ]);
        }
    }

    protected function handleDockerContainerError(
        AgentSocketConnection $connection,
        array $message
    ): void {
        if (!$connection->authenticated) {
            return;
        }

        $payload = $message['payload'] ?? [];
        $container = DockerContainer::find($payload['container_id'] ?? null);

        if ($container) {
            $container->update([
                'status' => 'error: ' . ($payload['error'] ?? 'agent error'),
            ]);
        }
    }

    protected function handleDockerImagePullResult(
        AgentSocketConnection $connection,
        array $message
    ): void {
        if (!$connection->authenticated) return;
        $payload = $message['payload'] ?? [];
        $image = DockerImage::find($payload['image_id'] ?? null);
        if (!$image) return;
        $image->update([
            'status' => 'downloaded',
            'image_id' => $payload['docker_id'] ?? null,
            'digest' => $payload['digest'] ?? null,
            'size' => $payload['size'] ?? null,
        ]);
    }

    protected function handleDockerImagePullError(
        AgentSocketConnection $connection,
        array $message
    ): void {
        if (!$connection->authenticated) return;
        $payload = $message['payload'] ?? [];
        $image = DockerImage::find($payload['image_id'] ?? null);
        if ($image) $image->update(['status' => 'error: ' . ($payload['error'] ?? 'pull failed')]);
    }


    protected function findAgentConnection(
    string $agentId
): ?AgentSocketConnection {

    Log::info('[agent-search] Searching connection', [
        'requested_agent_id' => $agentId,
        'connections_count' => count($this->connections),
    ]);

    foreach ($this->connections as $key => $connection) {

        $typeMatch = $connection->type === 'agent';
        $authMatch = $connection->authenticated === true;
        $uuidMatch = $connection->agentUuid === $agentId;
        $openMatch = $connection->isOpen();

        Log::info('[agent-search] Checking connection', [
            'key' => $key,
            'connection_id' => $connection->id,

            'type' => $connection->type,
            'authenticated' => $connection->authenticated,
            'agent_uuid' => $connection->agentUuid,
            'is_open' => $openMatch,

            'type_match' => $typeMatch,
            'auth_match' => $authMatch,
            'uuid_match' => $uuidMatch,
            'open_match' => $openMatch,
        ]);

        if (
            $typeMatch &&
            $authMatch &&
            $uuidMatch &&
            $openMatch
        ) {
            Log::info('[agent-search] MATCH', [
                'connection_id' => $connection->id,
                'agent_uuid' => $connection->agentUuid,
            ]);

            return $connection;
        }
    }

    Log::warning('[agent-search] NO MATCH', [
        'requested_agent_id' => $agentId,
    ]);

    return null;
}

    /**
     * request_id => terminal connection id
     *
     * @var array<string, string>
     */
    protected array $terminalRequests = [];

    protected function findTerminalBySession(
        array $message
    ): ?AgentSocketConnection {
        $payload = $message['payload'] ?? [];

        $sessionId =
            $payload['session_id'] ?? null;

        if (!$sessionId) {
            return null;
        }

        $connectionId =
            $this->terminalSessions[$sessionId]
            ?? null;

        if (!$connectionId) {
            Log::warning(
                'Unknown terminal session',
                [
                    'session_id' =>
                        $sessionId,
                ]
            );

            return null;
        }

        $terminal =
            $this->connections[$connectionId]
            ?? null;

        if (
            !$terminal ||
            $terminal->type !== 'terminal'
        ) {
            return null;
        }

        return $terminal;
    }

    protected function handleDockerContainersResult(
        AgentSocketConnection $connection,
        array $message
    ): void {
        if (!$connection->authenticated) {
            Log::warning(
                'Ignoring docker containers result from unauthenticated agent'
            );

            return;
        }

        $requestId = $message['request_id'] ?? null;

        if (!$requestId) {
            Log::warning(
                'docker:containers:result missing request_id'
            );

            return;
        }

        $payload = $message['payload'] ?? [];

        \Illuminate\Support\Facades\Cache::put(
            "docker:containers:{$requestId}",
            [
                'status' => 'success',
                'payload' => $payload,
            ],
            now()->addSeconds(30)
        );

        Log::info(
            'Docker containers result received',
            [
                'request_id' => $requestId,
                'agent_id' => $connection->agentUuid,
            ]
        );
    }
    
    protected function handleDockerContainersError(
        AgentSocketConnection $connection,
        array $message
    ): void {
        if (!$connection->authenticated) {
            return;
        }

        $requestId = $message['request_id'] ?? null;

        if (!$requestId) {
            return;
        }

        $payload = $message['payload'] ?? [];

        \Illuminate\Support\Facades\Cache::put(
            "docker:containers:{$requestId}",
            [
                'status' => 'error',
                'payload' => $payload,
            ],
            now()->addSeconds(30)
        );

        Log::error(
            'Docker containers request failed',
            [
                'request_id' => $requestId,
                'agent_id' => $connection->agentUuid,
                'error' => $payload['error'] ?? 'Unknown error',
            ]
        );
    }
}
