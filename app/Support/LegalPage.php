<?php

namespace App\Support;

/** What the Privacy and Terms pages need to know about who runs the service. */
class LegalPage
{
    /** @return array<string, string> */
    public static function props(): array
    {
        return [
            'company' => (string) config('app.legal_name'),
            'contactEmail' => (string) config('app.contact_email'),
            'updated' => (string) config('app.legal_updated'),
        ];
    }
}
