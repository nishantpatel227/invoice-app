<?php

// Nightly database backups (#162): php artisan db:backup, scheduled in routes/console.php
return [
    'path' => env('BACKUP_PATH', storage_path('app/backups')),
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
];
