<?php

namespace App\Modules\Organizations;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Delivery;
use App\Models\Workspace;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Workspace $workspace): View
    {
        $eligible = Contact::query()
            ->where('workspace_id', $workspace->id)
            ->where('status', 'subscribed')
            ->whereHas('latestConsent', fn ($query) => $query->where('purpose', 'marketing')->where('status', 'granted'))
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('suppression_entries')
                ->whereColumn('suppression_entries.workspace_id', 'contacts.workspace_id')
                ->whereColumn('suppression_entries.canonical_email', 'contacts.canonical_email'));

        return view('dashboard', [
            'workspace' => $workspace,
            'contactCount' => $workspace->contacts()->count(),
            'eligibleCount' => (clone $eligible)->count(),
            'campaignCount' => $workspace->campaigns()->count(),
            'sentCount' => Delivery::query()->where('workspace_id', $workspace->id)->where('status', 'sent')->count(),
            'queuedCount' => Delivery::query()->where('workspace_id', $workspace->id)->whereIn('status', ['queued', 'sending'])->count(),
            'simulationCount' => Delivery::query()->where('workspace_id', $workspace->id)->where('status', 'simulated')->count(),
            'recentCampaigns' => $workspace->campaigns()->withCount('deliveries')->latest()->limit(6)->get(),
            'clientWorkspaces' => $workspace->isAgency()
                ? $workspace->childWorkspaces()->withCount(['users', 'contacts'])->latest()->limit(6)->get()
                : collect(),
        ]);
    }
}
