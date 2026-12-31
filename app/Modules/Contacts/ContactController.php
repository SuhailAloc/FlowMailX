<?php

namespace App\Modules\Contacts;

use App\Http\Controllers\Controller;
use App\Models\ConsentEvent;
use App\Models\Contact;
use App\Models\Workspace;
use App\Modules\Reporting\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ContactController extends Controller
{
    public function __construct(
        private readonly ContactImportService $imports,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Workspace $workspace): View
    {
        return view('contacts.index', [
            'workspace' => $workspace,
            'contacts' => $workspace->contacts()->with('latestConsent')->latest()->paginate(30),
        ]);
    }

    public function downloadTemplate(Workspace $workspace): BinaryFileResponse
    {
        return response()->download(
            resource_path('templates/flowmailx-contact-import-template.xlsx'),
            'FlowMailX-contacts-import-template.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function downloadCsvTemplate(Workspace $workspace): BinaryFileResponse
    {
        return response()->download(
            resource_path('templates/flowmailx-contact-import-template.csv'),
            'FlowMailX-contacts-import-template.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'company' => ['nullable', 'string', 'max:160'],
            'tags' => ['nullable', 'string', 'max:1000'],
            'permission_confirmed' => ['nullable', 'boolean'],
            'consent_source' => ['nullable', 'string', 'max:255'],
        ]);
        $canonical = $this->canonicalEmail($data['email']);
        if ($workspace->contacts()->where('canonical_email', $canonical)->exists()) {
            throw ValidationException::withMessages(['email' => 'This address is already in this company workspace.']);
        }
        $consented = $request->boolean('permission_confirmed');
        if ($consented && trim($data['consent_source'] ?? '') === '') {
            throw ValidationException::withMessages(['consent_source' => 'Record the permission source before marking this person subscribed.']);
        }

        DB::transaction(function () use ($workspace, $data, $canonical, $consented): void {
            $contact = $workspace->contacts()->create([
                'email' => trim($data['email']),
                'canonical_email' => $canonical,
                'first_name' => $data['first_name'] ?? '',
                'last_name' => $data['last_name'] ?? '',
                'company' => $data['company'] ?? '',
                'tags' => $this->tags($data['tags'] ?? ''),
                'status' => $consented ? 'subscribed' : 'unknown',
            ]);

            if ($consented) {
                $contact->consentEvents()->create([
                    'workspace_id' => $workspace->id,
                    'purpose' => 'marketing',
                    'status' => 'granted',
                    'source' => trim($data['consent_source']),
                    'occurred_at' => now(),
                ]);
            }
        });

        $this->audit->record($workspace, $request->user(), 'contact_created', $canonical);

        return back()->with('status', 'Contact saved.');
    }

    public function import(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'csv' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:5120'],
        ]);

        $result = $this->imports->import($workspace, $data['csv']);
        $this->audit->record(
            $workspace,
            $request->user(),
            'contacts_imported',
            'Added '.$result['created'].'; updated '.$result['updated'].'; invalid '.$result['invalid'].'; preserved suppressions '.$result['suppressed'],
        );

        return back()->with('status', "Import finished: {$result['created']} added, {$result['updated']} updated, {$result['invalid']} invalid, {$result['suppressed']} existing suppressions preserved.");
    }

    public function suppress(Request $request, Workspace $workspace, Contact $contact): RedirectResponse
    {
        $contact = $workspace->contacts()->whereKey($contact->id)->firstOrFail();

        DB::transaction(function () use ($workspace, $contact): void {
            $contact->update(['status' => 'unsubscribed']);
            ConsentEvent::query()->create([
                'workspace_id' => $workspace->id,
                'contact_id' => $contact->id,
                'purpose' => 'marketing',
                'status' => 'withdrawn',
                'source' => 'workspace_admin',
                'occurred_at' => now(),
            ]);
            DB::table('suppression_entries')->updateOrInsert(
                ['workspace_id' => $workspace->id, 'canonical_email' => $contact->canonical_email],
                ['reason' => 'unsubscribe', 'effective_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            );
        });

        $this->audit->record($workspace, $request->user(), 'contact_suppressed', $contact->canonical_email);

        return back()->with('status', 'Contact suppressed from future marketing campaigns.');
    }

    private function tags(string $raw): array
    {
        return collect(explode(',', $raw))
            ->map(fn ($tag) => trim($tag))
            ->filter()
            ->unique(fn ($tag) => mb_strtolower($tag))
            ->values()
            ->all();
    }

    private function canonicalEmail(string $email): string
    {
        [$local, $domain] = explode('@', trim($email), 2);

        return $local.'@'.mb_strtolower($domain);
    }
}
