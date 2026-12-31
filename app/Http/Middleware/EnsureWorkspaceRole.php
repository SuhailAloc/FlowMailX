<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if ($request->user()?->platform_admin) {
            return $next($request);
        }

        $role = $request->attributes->get('workspace_role');
        $allowed = in_array($role, $roles, true)
            || ($role === 'agency_admin' && in_array('admin', $roles, true));

        abort_unless($allowed, 403);

        return $next($request);
    }
}
