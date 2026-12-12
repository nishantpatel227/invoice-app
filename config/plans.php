<?php

use App\Enums\Feature;

/*
| What each plan includes (decided 2026-12-08 and 2026-12-12, issue #38).
| Free: unlimited saved invoices with typed "Bill to", plus account basics.
| Paid: everything in App\Enums\Feature, for up to 3 people.
| A trial gives the paid plan's features and seats until trial_ends_at.
*/
return [
    'trial_days' => 30,

    // Paid plan prices in CAD; Paddle adds sales tax at checkout where it applies (#39)
    'currency' => 'CAD',
    'prices' => ['monthly' => 5.99, 'yearly' => 59],

    // Paddle checkout (#39). Until then the pricing page shows the plans without a checkout button.
    'checkout_enabled' => (bool) env('PLANS_CHECKOUT_ENABLED', false),

    'plans' => [
        'free' => [
            'label' => 'Free',
            'seats' => 1,
            'features' => [],
        ],
        'paid' => [
            'label' => 'Paid',
            'seats' => 3,
            'features' => array_map(fn (Feature $f) => $f->value, Feature::cases()),
        ],
    ],
];
