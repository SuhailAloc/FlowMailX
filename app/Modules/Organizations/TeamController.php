<?php

namespace App\Modules\Organizations;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Reporting\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Workspace $workspace): View
    {
        return view('team.index', [
            'workspace' => $workspace,
            'members' => $workspace->users()->orderBy('name')->paginate(25),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(['editor', 'viewer'])],
            'password' => ['required', 'string', 'min:12'],
        ]);

        $user = DB::transaction(function () use ($workspace, $data): User {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
                'must_change_password' => true,
                'active' => true,
            ]);
            $workspace->users()->attach($user->id, ['role' => $data['role']]);

            return $user;
        });

        $this->audit->record($workspace, $request->user(), 'workspace_member_added', $user->email . ' (' . $data['role'] . ')');

        return back()->with('status', 'User created. Share the temporary password securely; they must change it at first sign-in.');
    }
}
