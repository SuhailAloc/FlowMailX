<?php

namespace App\Modules\Campaigns;

use App\Models\Workspace;

class EmailDeliveryStatus
{
    public function isReady(?Workspace $workspace = null): bool
    {
        if (!config('mail.live_delivery_enabled')
            || config('mail.default') !== 'smtp'
            || config('queue.default') !== 'database') {
            return false;
        }

        $databaseConnection = config('database.default');
        $queueDatabaseConnection = config('queue.connections.database.connection') ?: $databaseConnection;
        $smtp = config('mail.mailers.smtp');
        $host = trim((string) ($smtp['host'] ?? ''));
        $fromAddress = trim((string) ($workspace?->sender_email ?: config('mail.from.address')));

        if ($queueDatabaseConnection !== $databaseConnection
            || $host === ''
            || (int) ($smtp['port'] ?? 0) < 1
            || (int) ($smtp['port'] ?? 0) > 65535
            || !filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $domain = mb_strtolower(substr(strrchr($fromAddress, '@') ?: '', 1));

        return !in_array($domain, ['example.com', 'example.net', 'example.org', 'example.test', 'test', 'invalid', 'localhost'], true)
            && !str_ends_with($domain, '.test')
            && !str_ends_with($domain, '.invalid');
    }

    public function unavailableMessage(): string
    {
        return 'Live sending is disabled. Configure an SMTP mailer, a valid sender address, FLOWMAILX_LIVE_EMAIL=true, and the database queue before sending.';
    }
}
