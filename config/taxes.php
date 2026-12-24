<?php

/*
 * Canadian sales taxes, chosen per invoice line. Each code is one or more parts
 * shown as separate lines on the invoice (GST and PST are reported separately).
 * Rates as of 2025: Nova Scotia's HST went from 15% to 14% on April 1, 2025.
 */
return [
    'codes' => [
        'none' => ['label' => 'No tax', 'parts' => []],
        'gst' => ['label' => 'GST 5%', 'parts' => [['GST', 5]]],
        'hst13' => ['label' => 'HST 13% (ON)', 'parts' => [['HST', 13]]],
        'hst14' => ['label' => 'HST 14% (NS)', 'parts' => [['HST', 14]]],
        'hst15' => ['label' => 'HST 15% (NB, NL, PE)', 'parts' => [['HST', 15]]],
        'gst_qst' => ['label' => 'GST 5% + QST 9.975% (QC)', 'parts' => [['GST', 5], ['QST', 9.975]]],
        'gst_pst_bc' => ['label' => 'GST 5% + PST 7% (BC)', 'parts' => [['GST', 5], ['PST', 7]]],
        'gst_pst_sk' => ['label' => 'GST 5% + PST 6% (SK)', 'parts' => [['GST', 5], ['PST', 6]]],
        'gst_rst_mb' => ['label' => 'GST 5% + RST 7% (MB)', 'parts' => [['GST', 5], ['RST', 7]]],
        // Outside Canada (VAT, US sales tax…): the rate and name are set on each invoice
        'custom' => ['label' => 'Custom rate', 'parts' => []],
    ],

    // A sensible default from the client's province (services are usually taxed where the client is).
    // PST/RST/QST on services varies, so only Quebec's QST is assumed; change per line when needed.
    'by_province' => [
        'ON' => 'hst13', 'NS' => 'hst14', 'NB' => 'hst15', 'NL' => 'hst15', 'PE' => 'hst15',
        'QC' => 'gst_qst', 'BC' => 'gst', 'AB' => 'gst', 'SK' => 'gst', 'MB' => 'gst',
        'YT' => 'gst', 'NT' => 'gst', 'NU' => 'gst',
    ],

    'provinces' => [
        'AB' => 'Alberta', 'BC' => 'British Columbia', 'MB' => 'Manitoba', 'NB' => 'New Brunswick',
        'NL' => 'Newfoundland and Labrador', 'NS' => 'Nova Scotia', 'NT' => 'Northwest Territories',
        'NU' => 'Nunavut', 'ON' => 'Ontario', 'PE' => 'Prince Edward Island', 'QC' => 'Quebec',
        'SK' => 'Saskatchewan', 'YT' => 'Yukon',
    ],

    // Where "today" is for a business that hasn't picked a time zone
    'timezones' => [
        'AB' => 'America/Edmonton', 'BC' => 'America/Vancouver', 'MB' => 'America/Winnipeg', 'NB' => 'America/Moncton',
        'NL' => 'America/St_Johns', 'NS' => 'America/Halifax', 'NT' => 'America/Edmonton', 'NU' => 'America/Iqaluit',
        'ON' => 'America/Toronto', 'PE' => 'America/Halifax', 'QC' => 'America/Toronto', 'SK' => 'America/Regina',
        'YT' => 'America/Whitehorse',
    ],
];
