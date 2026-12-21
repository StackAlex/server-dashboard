<?php

namespace App\Http\Controllers;

use App\Models\DockerImage;
use App\Models\DockerRegistry;
use App\Models\ServerAgent;
use App\Models\ServerSettings;
use App\Services\AgentWebSocketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class DockerRegistryController extends Controller
{
    public function __construct(private AgentWebSocketService $service) {}

    public function index(Request $request)
    {
        return response()->json(DockerRegistry::where('user_id', $request->user()->id)->get([
            'id', 'name', 'registry_url', 'username', 'created_at',
        ]));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'registry_url' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255'],
            'token' => ['required', 'string', 'max:1000'],
        ]);

        $registry = DockerRegistry::updateOrCreate(
            ['user_id' => $request->user()->id, 'registry_url' => $data['registry_url'], 'username' => $data['username']],
            ['name' => $data['name'], 'encrypted_token' => Crypt::encryptString($data['token'])]
        );

        $agent = $this->mainAgent();
        if (!$agent) return response()->json(['error' => 'Main agent is not configured'], 422);

        $this->service->queueToAgent($agent->agent_id, [
            'type' => 'docker:registry:login', 'request_id' => (string) Str::uuid(),
            'payload' => [
                'registry_id' => $registry->id, 'registry' => $data['registry_url'],
                'username' => $data['username'], 'token' => $data['token'],
            ],
        ]);

        return response()->json(['id' => $registry->id, 'connected' => 'pending'], 202);
    }

    public function destroy(Request $request, DockerRegistry $registry)
    {
        abort_unless($registry->user_id === $request->user()->id, 404);
        $registry->delete();
        return response()->json(['success' => true]);
    }

    public function images(Request $request)
    {
        $agent = $this->mainAgent();
        return response()->json($agent ? DockerImage::where('server_agent_id', $agent->id)->latest()->get() : []);
    }

    public function pull(Request $request)
    {
        $data = $request->validate([
            'registry_id' => ['nullable', 'integer'],
            'image' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._\/-]+(?::[a-zA-Z0-9._-]+)?$/'],
        ]);
        $agent = $this->mainAgent();
        if (!$agent) return response()->json(['error' => 'Main agent is not configured'], 422);

        [$repository, $tag] = array_pad(explode(':', $data['image'], 2), 2, 'latest');
        $registry = !empty($data['registry_id']) ? DockerRegistry::find($data['registry_id']) : null;
        if ($registry && $registry->user_id !== $request->user()->id) abort(404);
        $fullImage = $data['image'];
        $record = DockerImage::updateOrCreate(
            ['server_agent_id' => $agent->id, 'repository' => $repository, 'tag' => $tag],
            ['registry_id' => $registry?->id, 'status' => 'pulling']
        );

        $this->service->queueToAgent($agent->agent_id, [
            'type' => 'docker:image:pull', 'request_id' => (string) Str::uuid(),
            'payload' => ['image_id' => $record->id, 'image' => $fullImage],
        ]);

        return response()->json($record, 202);
    }

    private function mainAgent(): ?ServerAgent
    {
        $id = ServerSettings::where('settings', 'Main_agent')->first()?->value[0] ?? null;
        return $id ? ServerAgent::find($id) : null;
    }
}
