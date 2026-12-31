<?php

namespace App\Modules\Contacts;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use Illuminate\View\View;

class GroupController extends Controller
{
    public function index(Workspace $workspace): View
    {
        $contacts = $workspace->contacts()->with('latestConsent')->get();
        $groups = [];

        foreach ($contacts as $contact) {
            foreach ($contact->tags ?? [] as $tag) {
                $key = mb_strtolower($tag);
                $groups[$key] ??= ['name' => $tag, 'contacts' => 0, 'eligible' => 0];
                $groups[$key]['contacts']++;
                if ($contact->isMarketingEligible()) {
                    $groups[$key]['eligible']++;
                }
            }
        }

        return view('groups.index', [
            'workspace' => $workspace,
            'groups' => collect($groups)->sortBy('name')->values(),
        ]);
    }
}
