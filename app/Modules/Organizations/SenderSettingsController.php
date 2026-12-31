<?php

namespace App\Modules\Organizations;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Modules\Reporting\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SenderSettingsController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function edit(Workspace $workspace): View
    {
        return view('settings.sender', ['workspace' => $workspace]);
    }

    public function update(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'sender_name' => ['nullable', 'string', 'max:160', 'not_regex:/[\r\n]/', 'required_with:sender_email'],
            'sender_email' => ['nullable', 'email', 'max:255', 'required_with:sender_name'],
        ]);
        $workspace->update([
            'sender_name' => trim($data['sender_name'] ?? '') ?: null,
            'sender_email' => mb_strtolower(trim($data['sender_email'] ?? '')) ?: null,
        ]);

        $this->audit->record(
            $workspace,
            $request->user(),
            'workspace_sender_updated',
            $workspace->sender_email ? 'Sender: ' . $workspace->sender_email : 'Using platform sender defaults',
        );

        return back()->with('status', 'Sender identity updated. Confirm this address with your SMTP provider before sending.');
    }
}
