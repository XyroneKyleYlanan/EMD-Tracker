<?php

return [

    /*
    | Where backups are saved. Point this at a USB drive or another disk
    | (e.g. BACKUP_PATH=E:\emd-backups or /Volumes/USB/emd-backups) so a
    | broken laptop doesn't take the backups with it.
    */
    'path' => env('BACKUP_PATH', storage_path('app/private/backups')),

    // How many backups to keep; older ones are deleted automatically.
    'keep' => (int) env('BACKUP_KEEP', 14),

    /*
    | Online, the folder above is emptied all the time, so each backup is also
    | kept in this private storage (BACKUP_DISK=s3). Vercel starts one every
    | night at /api/nightly, and only a call with the secret is accepted.
    */
    'disk' => env('BACKUP_DISK'),
    'secret' => env('CRON_SECRET'),

    // Make one backup a day, the first time the app is used that day.
    'daily' => (bool) env('BACKUP_DAILY', true),

];
