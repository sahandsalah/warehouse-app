<?php

/*
| Daily backup (spec section 10). See BACKUP.md for restore steps.
| Put BACKUP_PATH on a different disk than the app if you can, and copy it off the server regularly.
*/

return [
    // Where backups are written. Default: storage/app/backups (inside the app folder, not public).
    'path' => env('BACKUP_PATH') ?: storage_path('app/backups'),

    // How many daily database dumps to keep.
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 30),

    // mysqldump program (full path on Windows/XAMPP, e.g. C:\xampp\mysql\bin\mysqldump.exe).
    'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),
];
