<?php

return [
    // Accounts that can open /admin, separated by commas. Each also needs a confirmed email and two-factor sign-in.
    'emails' => array_values(array_filter(array_map(fn ($e) => strtolower(trim($e)), explode(',', (string) env('ADMIN_EMAILS', ''))))),
];
