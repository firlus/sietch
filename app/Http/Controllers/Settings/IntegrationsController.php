<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passport\Token;

/**
 * MCP setup guide and the list of connected agent clients.
 */
class IntegrationsController extends Controller
{
    public function index(Request $request): Response
    {
        $connections = $request->user()->tokens()
            ->with('client:id,name')
            ->where('revoked', false)
            ->where('expires_at', '>', now()->subDays(180))
            ->latest()
            ->get()
            ->groupBy('client_id')
            ->map(fn ($tokens) => [
                'client_id' => (string) $tokens->first()->client_id,
                'name' => $tokens->first()->client?->name ?? 'MCP-Client',
                'connected_at' => $tokens->min('created_at')?->toIso8601String(),
                'last_used_at' => $tokens->max('updated_at')?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('settings/integrations', [
            'mcpUrl' => url('/mcp'),
            'connections' => $connections,
        ]);
    }

    /**
     * Disconnect a client: revoke all of its access and refresh tokens for this user.
     */
    public function destroy(Request $request, string $clientId): RedirectResponse
    {
        $request->user()->tokens()->where('client_id', $clientId)->get()->each(function (Token $token) {
            $token->revoke();
            $token->refreshToken?->revoke();
        });

        Inertia::flash('toast', ['title' => 'Verbindung getrennt', 'tone' => 'neutral']);

        return back();
    }
}
