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
