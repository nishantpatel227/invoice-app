<?php

/*
| Expense categories (#36), close to the lines on the CRA's business expense form (T2125) so the totals
| are easy to hand to an accountant. The keys are stored; change a label freely, never a key.
*/
return [
    'categories' => [
        'advertising' => 'Advertising',
        'meals' => 'Meals and entertainment',
        'insurance' => 'Insurance',
        'bank_fees' => 'Interest and bank charges',
        'office' => 'Office expenses',
        'supplies' => 'Supplies',
        'professional_fees' => 'Legal, accounting and professional fees',
        'rent' => 'Rent',
        'software' => 'Software and subscriptions',
        'subcontractors' => 'Subcontractors',
        'phone_internet' => 'Phone and internet',
        'travel' => 'Travel',
        'vehicle' => 'Vehicle',
        'equipment' => 'Equipment',
        'other' => 'Other',
    ],

    // Receipts: photos or PDFs, kept on the private disk and only served to the team
    'receipt_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'heic', 'pdf'],
    'receipt_max_kb' => 10240,
];
