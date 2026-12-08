<?php

namespace App\Http\Middleware;

use App\Models\InstanceSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends every browser request to the first-run setup until the instance has
 * its super admin and the registration question has been answered.
 */
class EnsureInstanceIsSetUp
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('up', 'build/*', 'broadcasting/*', '.well-known/*', 'oauth/*', 'mcp', 'mcp/*')) {
            return $next($request);
        }

        if (InstanceSetting::needsSetup()) {
            return $request->routeIs('setup.account', 'setup.account.store')
                ? $next($request)
                : redirect()->route('setup.account');
        }

        $user = $request->user();
        $setupPending = ! InstanceSetting::current()->isSetupCompleted();

        if ($setupPending && $user?->isSuperAdmin() && ! $request->routeIs('setup.registration', 'setup.registration.store', 'logout')) {
            return redirect()->route('setup.registration');
        }

        return $next($request);
    }
}
