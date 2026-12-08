<?php

namespace App\Mcp\Tools\Account;

use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('whoami')]
#[Description('The signed-in Sietch user, the connected client, the server time and the time zone. Call this first to resolve relative dates like "tomorrow".')]
#[IsReadOnly]
class WhoAmI extends SietchTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request);
        $actor = $this->actor($request);

        return $this->json([
            'user' => ['name' => $user->name, 'email' => $user->email],
            'client' => $actor->name,
            'instance' => config('app.url'),
            'now' => now()->toIso8601String(),
            'today' => now()->toDateString(),
            'timezone' => config('app.timezone'),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
