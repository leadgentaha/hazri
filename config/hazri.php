<?php

return [
    'backup' => [
        // Folder (inside private storage) that holds backup sets.
        'path' => env('BACKUP_PATH', storage_path('app/backups')),
        // How many backup sets to keep on the server; older ones are deleted.
        'keep' => (int) env('BACKUP_KEEP', 7),
        // Run `hazri:backup` from the scheduler once a day at this time.
        'schedule' => (bool) env('BACKUP_SCHEDULE', true),
        'time' => env('BACKUP_TIME', '02:00'),
    ],
];
