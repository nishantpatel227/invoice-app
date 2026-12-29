<?php

use App\Enums\Feature;

/*
| What each plan includes (decided 2026-12-08 and 2026-12-12, issue #38).
| Free: unlimited saved invoices, a few saved clients and products (`limits`), plus account basics.
| Paid: everything in App\Enums\Feature, for up to 3 people.
| A trial gives the paid plan's features and seats until trial_ends_at.
*/
return [
    'trial_days' => 30,

    // Paid plan prices in CAD, as shown on the pricing page. What's charged comes from the Stripe prices
    // in config/services.php (STRIPE_PRICE_MONTHLY / STRIPE_PRICE_YEARLY): keep the two in step.
    'currency' => 'CAD',
    'prices' => ['monthly' => 5.99, 'yearly' => 59],

    'plans' => [
        'free' => [
            'label' => 'Free',
            'seats' => 1,
            'features' => [],
            // How many can be saved without the feature (decided 2026-12-29). Not listed = none.
            'limits' => [Feature::Clients->value => 3, Feature::Products->value => 1],
        ],
        'paid' => [
            'label' => 'Paid',
            'seats' => 3,
            'features' => array_map(fn (Feature $f) => $f->value, Feature::cases()),
        ],
    ],
];
