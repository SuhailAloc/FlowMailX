<?php

namespace App\Http\Middleware;

use App\Models\Workspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $request->route('workspace');
        abort_unless($workspace instanceof Workspace, 404);
        abort_unless($workspace->status === 'active', 403, 'This company workspace is suspended.');

        $user = $request->user();
        abort_unless($user?->active, 403);
        $membership = $user?->workspaces()->whereKey($workspace->id)->first();
        $agencyParent = null;
        $agencyMembership = null;

        if ($user && !$user->platform_admin && !$membership && $workspace->parent_id) {
            $agencyParent = $workspace->parent;
            $agencyMembership = $agencyParent?->isAgency() && $agencyParent->status === 'active'
                ? $user->workspaces()->whereKey($agencyParent->id)->first()
                : null;
        }

        $agencyAccess = $agencyMembership?->pivot?->role === 'admin';
        abort_unless($user && ($user->platform_admin || $membership || $agencyAccess), 403);

        $request->attributes->set('workspace', $workspace);
        $request->attributes->set('workspace_role', $user->platform_admin
            ? 'admin'
            : ($membership?->pivot?->role ?? 'agency_admin'));
        $request->attributes->set('agency_parent_workspace', $agencyAccess ? $agencyParent : null);

        return $next($request);
    }
}
