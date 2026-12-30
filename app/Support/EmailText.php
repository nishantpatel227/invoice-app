<?php

namespace App\Support;

/** Text people typed (names, messages), shown in our emails as typed: Markdown would turn it into links or formatting. */
class EmailText
{
    public static function plain(?string $text): string
    {
        return preg_replace('/([\\\\`*_\[\]~|#])/', '\\\\$1', (string) $text);
    }

    /** The plain-text version of an email: no Markdown is read there, so take plain()'s backslashes out again. */
    public static function unescape(string $text): string
    {
        return preg_replace('/\\\\([\\\\`*_\[\]~|#])/', '$1', $text);
    }
}
