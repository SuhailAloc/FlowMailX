<?php

namespace App\Modules\Campaigns;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Modules\Reporting\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TemplateController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Workspace $workspace): View
    {
        return view('templates.index', [
            'workspace' => $workspace,
            'templates' => $workspace->templates()->latest()->paginate(25),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'subject' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'body' => ['required', 'string', 'max:20000'],
        ]);
        $template = $workspace->templates()->create($data + ['created_by' => $request->user()->id]);
        $this->audit->record($workspace, $request->user(), 'template_created', $template->name);

        return back()->with('status', 'Template saved to this workspace.');
    }
}
