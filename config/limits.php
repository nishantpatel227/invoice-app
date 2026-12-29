<?php

// Abuse limits. Generous for real use, tight enough that a stolen or throwaway account can't send spam.
return [
    // Emails a team can send per day: invoices, estimates, reminders and invitations (each address counts)
    'daily_emails' => (int) env('DAILY_EMAIL_LIMIT', 200),

    // Invoices (and reminders) a Free team can email per day; Pro and trials aren't capped beyond daily_emails (#158)
    'free_daily_invoice_emails' => (int) env('FREE_DAILY_INVOICE_EMAILS', 10),

    // Until the team owner confirms their email address
    'unverified_daily_emails' => (int) env('UNVERIFIED_DAILY_EMAIL_LIMIT', 10),

    // Sign-in tries per hour from one network, over all accounts (Fortify also stops 5 a minute on one account)
    'logins_per_hour' => (int) env('LOGINS_PER_HOUR', 60),

    // New accounts per hour from one IP address
    'signups_per_hour' => (int) env('SIGNUPS_PER_HOUR', 10),

    // Password reset emails per hour from one IP address
    'password_resets_per_hour' => (int) env('PASSWORD_RESETS_PER_HOUR', 10),
];
