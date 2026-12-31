<?php

namespace App\Modules\Contacts;

use App\Models\ConsentEvent;
use App\Models\Contact;
use App\Models\Workspace;
use Generator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Reader\Exception\ReaderException;
use OpenSpout\Reader\XLSX\Reader;

class ContactImportService
{
    public function import(Workspace $workspace, UploadedFile $file): array
    {
        $rows = $this->rows($file);
        $rawHeaders = $rows->current();
        if (! $rawHeaders) {
            throw ValidationException::withMessages(['csv' => 'The Excel or CSV file is empty.']);
        }

        $headers = array_map(fn ($header) => $this->normalizeHeader($this->cellString($header)), $rawHeaders);
        if (! in_array('email', $headers, true)) {
            throw ValidationException::withMessages(['csv' => 'The Excel or CSV file must include an email column.']);
        }

        $rows->next();
        $result = ['created' => 0, 'updated' => 0, 'invalid' => 0, 'suppressed' => 0];
        $rowCount = 0;
        DB::transaction(function () use ($rows, $headers, $workspace, &$result, &$rowCount): void {
            foreach ($this->remainingRows($rows) as $cells) {
                if (++$rowCount > 20000) {
                    throw ValidationException::withMessages(['csv' => 'This release supports up to 20,000 rows per import.']);
                }
                $row = [];
                foreach ($headers as $index => $header) {
                    $row[$header] = $this->cellString($cells[$index] ?? null);
                }
                $email = trim($row['email'] ?? '');
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $result['invalid']++;

                    continue;
                }
                $canonicalEmail = $this->canonicalEmail($email);

                $contact = $workspace->contacts()->where('canonical_email', $canonicalEmail)->first();
                $status = mb_strtolower($row['status'] ?? $row['subscription_status'] ?? '');
                $source = trim($row['consent_source'] ?? $row['source'] ?? '');
                $consentDate = $this->parseConsentDate($row['consented_at'] ?? $row['consent_time'] ?? '');
                $hasNewConsentEvidence = $status === 'subscribed' && $source !== '' && $consentDate !== null;
                $hasWithdrawal = in_array($status, ['unsubscribed', 'blocked'], true);
                $tags = collect(explode(',', $row['tags'] ?? ''))
                    ->map(fn ($tag) => trim($tag))
                    ->filter()
                    ->unique(fn ($tag) => mb_strtolower($tag))
                    ->values()
                    ->all();

                if ($contact) {
                    $wasSuppressed = in_array($contact->status, ['unsubscribed', 'blocked'], true);
                    $contact->fill([
                        'email' => $email,
                        'first_name' => $row['first_name'] ?? $row['firstname'] ?? $contact->first_name,
                        'last_name' => $row['last_name'] ?? $row['lastname'] ?? $contact->last_name,
                        'company' => $row['company'] ?? $contact->company,
                        'tags' => $tags,
                    ]);
                    if (! $wasSuppressed && $hasWithdrawal) {
                        $contact->status = $status;
                    } elseif (! $wasSuppressed && $hasNewConsentEvidence) {
                        $contact->status = 'subscribed';
                    }
                    $contact->save();
                    $result['updated']++;
                    if ($wasSuppressed || $hasWithdrawal) {
                        $result['suppressed']++;
                        if (! $wasSuppressed) {
                            if ($status === 'unsubscribed') {
                                $this->recordConsent($workspace, $contact, 'withdrawn', 'csv_import', now()->toDateTimeString());
                            }
                            $this->suppressAddress($workspace, $contact, $status === 'blocked' ? 'administrative_block' : 'unsubscribe');
                        }
                    } elseif ($hasNewConsentEvidence) {
                        $this->recordConsent($workspace, $contact, 'granted', $source, $consentDate);
                    }

                    continue;
                }

                $contact = $workspace->contacts()->create([
                    'email' => $email,
                    'canonical_email' => $canonicalEmail,
                    'first_name' => $row['first_name'] ?? $row['firstname'] ?? '',
                    'last_name' => $row['last_name'] ?? $row['lastname'] ?? '',
                    'company' => $row['company'] ?? '',
                    'tags' => $tags,
                    'status' => $hasNewConsentEvidence ? 'subscribed' : (in_array($status, ['unsubscribed', 'blocked'], true) ? $status : 'unknown'),
                ]);
                $result['created']++;
                if ($hasNewConsentEvidence) {
                    $this->recordConsent($workspace, $contact, 'granted', $source, $consentDate);
                } elseif ($hasWithdrawal) {
                    if ($status === 'unsubscribed') {
                        $this->recordConsent($workspace, $contact, 'withdrawn', 'csv_import', now()->toDateTimeString());
                    }
                    $this->suppressAddress($workspace, $contact, $status === 'blocked' ? 'administrative_block' : 'unsubscribe');
                }
            }
        });

        return $result;
    }

    private function remainingRows(Generator $rows): Generator
    {
        while ($rows->valid()) {
            yield $rows->current();
            $rows->next();
        }
    }

    private function rows(UploadedFile $file): Generator
    {
        if (strtolower($file->getClientOriginalExtension()) === 'xlsx') {
            $reader = new Reader;
            try {
                $reader->open($file->getRealPath());
                foreach ($reader->getSheetIterator() as $sheet) {
                    foreach ($sheet->getRowIterator() as $row) {
                        yield $row->toArray();
                    }

                    break;
                }
            } catch (IOException|ReaderException) {
                throw ValidationException::withMessages(['csv' => 'The Excel workbook could not be read. Upload a valid .xlsx file.']);
            } finally {
                $reader->close();
            }

            return;
        }

        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages(['csv' => 'The uploaded CSV could not be opened.']);
        }

        try {
            while (($cells = fgetcsv($stream)) !== false) {
                yield $cells;
            }
        } finally {
            fclose($stream);
        }
    }

    private function cellString(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::ATOM);
        }

        if ($value === null) {
            return '';
        }

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function normalizeHeader(string $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', trim($header)) ?? trim($header);

        return str_replace([' ', '-'], '_', mb_strtolower($header));
    }

    private function canonicalEmail(string $email): string
    {
        [$local, $domain] = explode('@', trim($email), 2);

        return $local.'@'.mb_strtolower($domain);
    }

    private function parseConsentDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        try {
            return now()->parse($value)->utc()->toDateTimeString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function recordConsent(Workspace $workspace, Contact $contact, string $status, string $source, string $occurredAt): void
    {
        ConsentEvent::query()->create([
            'workspace_id' => $workspace->id,
            'contact_id' => $contact->id,
            'purpose' => 'marketing',
            'status' => $status,
            'source' => mb_substr($source, 0, 255),
            'occurred_at' => $occurredAt,
        ]);
    }

    private function suppressAddress(Workspace $workspace, Contact $contact, string $reason): void
    {
        DB::table('suppression_entries')->updateOrInsert(
            ['workspace_id' => $workspace->id, 'canonical_email' => $contact->canonical_email],
            ['reason' => $reason, 'effective_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        );
    }
}
