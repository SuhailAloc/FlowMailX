<?php

namespace App\Modules\PlatformAdmin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Reporting\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlatformAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('platform.index', [
            'workspace' => auth()->user()->workspaces()->firstOrFail(),
            'workspaces' => Workspace::query()->withCount(['users', 'contacts'])->latest()->paginate(25),
        ]);
    }

    public function storeWorkspace(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company' => ['required', 'string', 'max:160'],
            'workspace_type' => ['required', Rule::in(['company', 'agency'])],
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(['admin', 'editor', 'viewer'])],
            'password' => ['required', 'string', 'min:12'],
        ]);

        $workspace = DB::transaction(function () use ($data): Workspace {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
                'must_change_password' => true,
                'active' => true,
            ]);
            $slug = Str::slug($data['company']) . '-' . Str::lower(Str::random(6));
            $workspace = Workspace::query()->create([
                'name' => $data['company'],
                'slug' => $slug,
                'status' => 'active',
                'type' => $data['workspace_type'],
            ]);
            $workspace->users()->attach($user->id, ['role' => $data['role']]);

            return $workspace;
        });

        $this->audit->record($workspace, $request->user(), 'workspace_created', $workspace->name);

        return back()->with('status', ucfirst($data['workspace_type']) . ' workspace and first account created. Share the temporary password securely.');
    }

    public function updateStatus(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended'])],
        ]);
        $workspace->update(['status' => $data['status']]);
        $this->audit->record($workspace, $request->user(), 'workspace_status_changed', $data['status']);

        return back()->with('status', 'Company status updated.');
    }
}
