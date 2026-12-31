<?php

namespace App\Modules\Contacts;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ConsentEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UnsubscribeController extends Controller
{
    public function confirm(Contact $contact): View
    {
        return view('unsubscribe.confirm', ['contact' => $contact]);
    }

    public function process(Contact $contact): View
    {
        DB::transaction(function () use ($contact): void {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);

            if ($contact->status !== 'unsubscribed') {
                $contact->update(['status' => 'unsubscribed']);
                ConsentEvent::query()->create([
                    'workspace_id' => $contact->workspace_id,
                    'contact_id' => $contact->id,
                    'purpose' => 'marketing',
                    'status' => 'withdrawn',
                    'source' => 'email_unsubscribe',
                    'occurred_at' => now(),
                ]);
            }

            DB::table('suppression_entries')->updateOrInsert(
                ['workspace_id' => $contact->workspace_id, 'canonical_email' => $contact->canonical_email],
                ['reason' => 'unsubscribe', 'effective_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            );
        });

        return view('unsubscribe.done');
    }
}
