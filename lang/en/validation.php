<?php

// Plain wording for the messages people see. Laravel's own text fills in the rest.
return [
    'after' => ':Attribute must be after :date.',
    'after_or_equal' => ':Attribute can’t be before :date.',
    'alpha' => ':Attribute can only have letters.',
    'before_or_equal' => ':Attribute can’t be after :date.',
    'confirmed' => 'The two passwords don’t match.',
    'date' => 'Enter a valid date.',
    'email' => 'Enter a valid email, like name@example.com.',
    'exists' => 'Choose the :attribute from the list.',
    'gt' => ['numeric' => ':Attribute must be more than :value.'],
    'image' => 'Choose an image file.',
    'in' => 'Choose the :attribute from the list.',
    'integer' => ':Attribute must be a whole number.',
    'max' => [
        'array' => 'That’s too many: :max at most.',
        'file' => 'That file is too big (:max KB at most).',
        'numeric' => ':Attribute can’t be more than :max.',
        'string' => ':Attribute is too long (:max characters at most).',
    ],
    'mimes' => 'Choose one of these file types: :values.',
    'min' => [
        'array' => 'Add at least :min.',
        'numeric' => ':Attribute can’t be less than :min.',
        'string' => ':Attribute needs at least :min characters.',
    ],
    'numeric' => ':Attribute must be a number.',
    'password' => [
        'letters' => ':Attribute needs at least one letter.',
        'mixed' => ':Attribute needs a capital and a small letter.',
        'numbers' => ':Attribute needs at least one number.',
        'symbols' => ':Attribute needs at least one symbol.',
        'uncompromised' => 'This password has appeared in a data leak. Choose another one.',
    ],
    'regex' => ':Attribute doesn’t look right.',
    'required' => 'Enter the :attribute.',
    'required_if' => 'Enter the :attribute.',
    'required_with' => 'Enter the :attribute.',
    'required_without' => 'Enter the :attribute.',
    'size' => ['string' => ':Attribute must be :size characters.'],
    'unique' => 'That :attribute is already in use.',
    'url' => 'Enter a valid web address.',

    // Boxes whose label isn't their field name
    'attributes' => [
        'address_line1' => 'address', 'address_line2' => 'address', 'business_email' => 'email', 'cc' => 'Cc address',
        'client_id' => 'client', 'custom_tax_name' => 'tax name', 'custom_tax_rate' => 'rate', 'default_currency' => 'currency',
        'default_notes' => 'notes', 'default_tax_code' => 'tax', 'default_terms' => 'terms', 'default_terms_days' => 'number of days',
        'email_message' => 'message', 'email_subject' => 'subject', 'number_padding' => 'digits', 'next_run_on' => 'next date',
        'paid_at' => 'date received', 'tax_amount' => 'tax paid', 'tax_code' => 'tax', 'tax_number' => 'GST/HST number',
        'to' => 'email address', 'unit_price' => 'price',
    ],
];
