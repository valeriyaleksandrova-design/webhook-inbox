<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Minimal HTTP basic auth for the dashboard. Off when DASHBOARD_PASSWORD is empty
 * (handy locally); always set it on a public deployment.
 */
class DashboardAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $password = config('inbox.dashboard_password');

        if (! $password) {
            return $next($request);
        }

        $userOk = hash_equals((string) config('inbox.dashboard_user'), (string) $request->getUser());
        $passOk = hash_equals((string) $password, (string) $request->getPassword());

        if (! ($userOk && $passOk)) {
            return response('Authentication required.', 401, ['WWW-Authenticate' => 'Basic realm="Webhook Inbox"']);
        }

        return $next($request);
    }
}
