<?php

namespace App\Modules\Organizations;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Reporting\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ClientWorkspaceController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Workspace $workspace): View
    {
        abort_unless($workspace->isAgency(), 404);

        return view('clients.index', [
            'workspace' => $workspace,
            'clients' => $workspace->childWorkspaces()->withCount(['users', 'contacts'])->latest()->paginate(25),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        abort_unless($workspace->isAgency(), 404);

        $data = $request->validate([
            'company' => ['required', 'string', 'max:160'],
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12'],
        ]);

        $client = DB::transaction(function () use ($workspace, $data): Workspace {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
                'must_change_password' => true,
                'active' => true,
            ]);
            $client = Workspace::query()->create([
                'name' => $data['company'],
                'slug' => Str::slug($data['company']) . '-' . Str::lower(Str::random(6)),
                'status' => 'active',
                'type' => 'company',
                'parent_id' => $workspace->id,
            ]);
            $client->users()->attach($user->id, ['role' => 'admin']);

            return $client;
        });

        $this->audit->record($workspace, $request->user(), 'client_workspace_created', $client->name);

        return back()->with('status', 'Client workspace created with its own company admin. The vendor team can open it, and its admin must change the temporary password at first sign-in.');
    }
}
