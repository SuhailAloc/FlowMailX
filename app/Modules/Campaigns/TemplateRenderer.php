<?php

namespace App\Modules\Campaigns;

use App\Models\Contact;

class TemplateRenderer
{
    public function render(string $text, Contact $contact): string
    {
        return preg_replace_callback('/\{\{\s*([^{}]+?)\s*\}\}/', function (array $matches) use ($contact): string {
            if (!preg_match('/^(first_name|last_name|company|email)(?:\|([^}]*))?$/', trim($matches[1]), $token)) {
                return '';
            }

            $value = trim((string) $contact->getAttribute($token[1]));

            return $value !== '' ? $value : trim($token[2] ?? '');
        }, $text) ?? '';
    }
}
