<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use App\Modules\Contacts\ContactImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ContactImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_reimport_does_not_resubscribe_a_previously_unsubscribed_contact(): void
    {
        $user = User::query()->create([
            'name' => 'Company admin',
            'email' => 'admin@example.test',
            'password' => 'a-strong-password-here',
        ]);
        $workspace = Workspace::query()->create([
            'name' => 'Northstar',
            'slug' => 'northstar',
            'status' => 'active',
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);
        $contact = $workspace->contacts()->create([
            'email' => 'member@example.test',
            'canonical_email' => 'member@example.test',
            'status' => 'unsubscribed',
            'tags' => [],
        ]);

        $csv = UploadedFile::fake()->createWithContent(
            'contacts.csv',
            "email,status,consent_source,consented_at\nmember@example.test,subscribed,new signup form,2026-12-01T10:00:00Z\n",
        );

        $result = app(ContactImportService::class)->import($workspace, $csv);

        $this->assertSame(1, $result['updated']);
        $this->assertSame('unsubscribed', $contact->fresh()->status);
        $this->assertDatabaseMissing('consent_events', [
            'contact_id' => $contact->id,
            'status' => 'granted',
        ]);
    }

    public function test_workspace_admin_can_upload_a_csv_import(): void
    {
        $user = User::query()->create([
            'name' => 'Company admin',
            'email' => 'admin@example.test',
            'password' => 'a-strong-password-here',
            'active' => true,
        ]);
        $workspace = Workspace::query()->create([
            'name' => 'Northstar',
            'slug' => 'northstar',
            'status' => 'active',
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);
        $csv = UploadedFile::fake()->createWithContent(
            'contacts.csv',
            "email,first_name,status\nsample@example.test,Sample,unknown\n",
        );

        $this->actingAs($user)
            ->post(route('workspace.contacts.import', $workspace), ['csv' => $csv])
            ->assertRedirect();

        $this->assertDatabaseHas('contacts', [
            'workspace_id' => $workspace->id,
            'canonical_email' => 'sample@example.test',
            'status' => 'unknown',
        ]);
    }

    public function test_workspace_admin_can_upload_an_excel_import(): void
    {
        $user = User::query()->create([
            'name' => 'Company admin',
            'email' => 'admin@example.test',
            'password' => 'a-strong-password-here',
            'active' => true,
        ]);
        $workspace = Workspace::query()->create([
            'name' => 'Northstar',
            'slug' => 'northstar',
            'status' => 'active',
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);
        $path = tempnam(sys_get_temp_dir(), 'flowmailx-xlsx-');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['email', 'first_name', 'status']));
        $writer->addRow(Row::fromValues(['sample@example.test', 'Sample', 'unknown']));
        $writer->close();

        try {
            $xlsx = UploadedFile::fake()->createWithContent('contacts.xlsx', file_get_contents($path));

            $this->actingAs($user)
                ->post(route('workspace.contacts.import', $workspace), ['csv' => $xlsx])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }

        $this->assertDatabaseHas('contacts', [
            'workspace_id' => $workspace->id,
            'canonical_email' => 'sample@example.test',
            'first_name' => 'Sample',
            'status' => 'unknown',
        ]);
    }

    public function test_contact_page_offers_valid_excel_and_csv_templates(): void
    {
        $user = User::query()->create([
            'name' => 'Company admin',
            'email' => 'admin@example.test',
            'password' => 'a-strong-password-here',
            'active' => true,
        ]);
        $workspace = Workspace::query()->create([
            'name' => 'Northstar',
            'slug' => 'northstar',
            'status' => 'active',
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);
        $samplePath = resource_path('templates/flowmailx-contact-import-template.xlsx');
        $this->assertFileExists($samplePath);

        $this->actingAs($user)
            ->get(route('workspace.contacts', $workspace))
            ->assertOk()
            ->assertSee(route('workspace.contacts.import-template', $workspace))
            ->assertSee(route('workspace.contacts.import-template.csv', $workspace))
            ->assertSee('type="file" name="csv" aria-label="Choose Excel or CSV file"', false)
            ->assertSee('download="FlowMailX-contacts-import-template.xlsx"', false);

        $this->actingAs($user)
            ->get(route('workspace.contacts.import-template', $workspace))
            ->assertOk()
            ->assertDownload('FlowMailX-contacts-import-template.xlsx')
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->assertFileExists($samplePath);
        $reader = new Reader;
        $reader->open($samplePath);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();

        $this->assertSame(['email', 'first_name', 'last_name', 'company', 'tags', 'status', 'consent_source', 'consented_at'], $rows[0]);
        $this->assertSame('unknown', $rows[1][5]);

        $csvSamplePath = resource_path('templates/flowmailx-contact-import-template.csv');
        $this->assertFileExists($csvSamplePath);
        $this->actingAs($user)
            ->get(route('workspace.contacts.import-template.csv', $workspace))
            ->assertOk()
            ->assertDownload('FlowMailX-contacts-import-template.csv')
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $csvStream = fopen($csvSamplePath, 'rb');
        $csvHeaders = fgetcsv($csvStream);
        $csvSampleRow = fgetcsv($csvStream);
        fclose($csvStream);
        $this->assertSame($rows[0], $csvHeaders);
        $this->assertSame('unknown', $csvSampleRow[5]);
    }
}
