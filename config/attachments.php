<?php

/* Files on an invoice (#89): kept on the private disk, emailed with the invoice, so the total stays small enough for any inbox. */
return [
    'extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'heic', 'docx', 'xlsx', 'csv'],
    'max_files' => 5,
    'max_total_kb' => 10240,
];
