<?php

namespace App\Modules\Reporting;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\Workspace;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function history(Workspace $workspace): View
    {
        return view('reports.history', [
            'workspace' => $workspace,
            'deliveries' => Delivery::query()
                ->where('workspace_id', $workspace->id)
                ->with('campaign')
                ->latest()
                ->paginate(50),
            'auditLogs' => auth()->user()->platform_admin
                ? $workspace->auditLogs()->with('actor')->latest()->limit(100)->get()
                : collect(),
        ]);
    }
}
