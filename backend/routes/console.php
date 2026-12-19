<?php

use App\Models\User;
use App\Notifications\PasswordLink;
use App\Services\Backup;
use App\Services\ScheduleImport;
use App\Services\ScheduleTidy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;

Artisan::command('backup:run {--name= : Save a named snapshot that is never deleted automatically}', function () {
    $path = Backup::create($this->option('name'));
    $this->info(($this->option('name') ? 'Snapshot' : 'Backup').' saved: '.$path);
})->purpose('Back up the database and uploaded documents');

Artisan::command('backup:list', function () {
    $files = Backup::all();
    if (! $files) {
        return $this->warn('No backups yet. Folder: '.config('backup.path'));
    }
    $this->table(['Backup', 'Database', 'Size'], array_map(
        fn ($f) => [basename($f), Backup::databaseOf($f) ?? '?', round(filesize($f) / 1024).' KB'],
        $files,
    ));
})->purpose('List saved backups, newest first');

Artisan::command('backup:download {file? : Backup file name (default: the newest one)}', function () {
    $disk = Storage::disk(config('backup.disk'));
    $file = $this->argument('file')
        ? Backup::ONLINE.'/'.basename($this->argument('file'))
        : collect($disk->files(Backup::ONLINE))->sortByDesc(fn ($file) => $disk->lastModified($file))->first();
    if (! $file || ! $disk->exists($file)) {
        $this->error('Backup not found in the online storage.');

        return 1;
    }

    File::ensureDirectoryExists(config('backup.path'));
    $path = config('backup.path').DIRECTORY_SEPARATOR.basename($file);
    file_put_contents($path, $disk->readStream($file));
    $this->info("Saved: {$path}");
})->purpose('Bring a backup from the online storage to this computer');

Artisan::command('backup:restore {file? : Backup file name, snapshot name, or path (default: the newest backup of this database)} {--force : Skip the confirmation}', function () {
    $file = $this->argument('file');
    $snapshot = $file ? collect(Backup::all())->first(fn ($f) => str_starts_with(basename($f), 'emd-snapshot-') && str_ends_with(basename($f), "-{$file}.zip")) : null;
    $path = $file
        ? (is_file($file) ? $file : ($snapshot ?? config('backup.path').DIRECTORY_SEPARATOR.$file))
        : (Backup::mine()[0] ?? null);

    if (! $path || ! is_file($path)) {
        return $this->error('Backup not found. Run "php artisan backup:list" to see your backups.');
    }

    $this->warn('This replaces ALL current data and documents with: '.basename($path));
    $from = Backup::databaseOf($path);
    if ($from && $from !== DB::getDatabaseName()) {
        $this->warn("Careful: this backup is from the \"{$from}\" database, but you're restoring into \"".DB::getDatabaseName().'".');
    }
    if (! $this->option('force') && ! $this->confirm('Restore it?')) {
        return $this->info('Cancelled. Nothing was changed.');
    }

    // The current data is saved first, so a wrong restore can be undone. A new
    // computer's empty database has nothing to save.
    try {
        Backup::isEmpty() || $this->info('Current data saved first: '.basename(Backup::create('before-restore-'.now()->format('Y-m-d_His_v'))));
    } catch (Throwable $e) {
        $this->warn("Couldn't save the current data first: {$e->getMessage()}");
        // Nobody is there to ask (the office setup uses --force), so nothing is replaced.
        if ($this->option('force')) {
            $this->error('Stopped. Nothing was changed.');

            return 1;
        }
        if (! $this->confirm('Restore anyway? The current data cannot be brought back.')) {
            return $this->info('Cancelled. Nothing was changed.');
        }
    }

    Backup::restore($path);
    // A backup from an older version of the system is brought up to date.
    $this->callSilently('migrate', ['--force' => true]);
    $this->info('Restored. Everyone will need to log in again.');
})->purpose('Restore a backup (replaces all current data)');

// Run by start.command and start.bat each time the app starts, so a computer
// that just got a new version of the code gets the matching database changes.
Artisan::command('app:update-database', function () {
    $migrator = app('migrator');
    try {
        $existing = $migrator->repositoryExists();
    } catch (QueryException) {
        $existing = false; // No database yet: migrating creates it.
    }

    if ($existing) {
        $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);
        if (! array_diff(array_keys($files), $migrator->getRepository()->getRan())) {
            return $this->info('The database is up to date.');
        }

        // An update can change or remove data, so there's a way back first.
        try {
            $this->info('Backup saved before updating: '.basename(Backup::create('before-update-'.now()->format('Y-m-d_His'))));
        } catch (Throwable $e) {
            $this->error("Couldn't save a backup, so the database wasn't updated: {$e->getMessage()}");

            return 1;
        }
    }

    return $this->call('migrate', ['--force' => true]);
})->purpose('Apply new database changes, saving a backup first');

// The last resort when nobody can open the email account or log in as an admin.
Artisan::command('app:reset-password {email : The account\'s email}', function () {
    $user = User::where('email', $this->argument('email'))->first();
    if (! $user?->is_active) {
        $this->error($user ? 'That account is deactivated. Reactivate it on the Accounts page first.' : 'No account has that email.');

        return 1;
    }

    $this->info("Open this link to set a new password for {$user->name}. It works once, for ".config('auth.passwords.users.expire').' minutes:');
    $this->line((new PasswordLink(Password::createToken($user)))->link($user));
})->purpose('Make a link that sets a new password for an account');

Artisan::command('schedule:import {file : The schedule spreadsheet (.xlsx)} {--dry-run : Check the file without saving anything}', function () {
    $file = $this->argument('file');
    if (! is_file($file)) {
        return $this->error("File not found: {$file}");
    }

    $dryRun = (bool) $this->option('dry-run');
    $this->info(($dryRun ? 'Checking' : 'Importing').' '.basename($file).'…');
    ['summary' => $summary, 'review' => $review] = ScheduleImport::run($file, $dryRun);

    foreach ($summary['tabs'] as $tab) {
        $this->line('  Tab '.$tab);
    }
    $this->newLine();
    $this->line("  Rows read:            {$summary['read']}");
    $this->line('  '.($dryRun ? 'Would be imported:    ' : 'Imported:             ').$summary['imported']);
    $this->line("  Already in system:    {$summary['duplicates']}");
    if ($summary['rescheduled']) {
        $this->line("  Rescheduled events:   {$summary['rescheduled']} (each old-date row merged into its new date)");
    }
    $this->line("  Not imported:         {$summary['skipped']}");
    $this->line('  New venues to sort:   '.count($summary['new_venues']).($summary['new_venues'] ? ' ('.implode(', ', $summary['new_venues']).')' : ''));

    if ($review) {
        // Saved in the project's private storage (never committed); it holds real names.
        $out = fopen('php://temp', 'w+');
        fputcsv($out, ['Tab', 'Row', 'Date', 'Event', 'What to check']);
        foreach ($review as $item) {
            fputcsv($out, array_values($item));
        }
        rewind($out);
        $csv = 'imports/import-review-'.now()->format('Y-m-d_His').'.csv';
        Storage::disk('local')->put($csv, stream_get_contents($out));
        fclose($out);
        $this->newLine();
        $this->warn('  '.count($review).' rows need a quick check. List saved to:');
        $this->line('  '.Storage::disk('local')->path($csv));
    }

    if ($dryRun) {
        $this->newLine();
        $this->comment('  Nothing was saved. Run again without --dry-run to import.');
    }
})->purpose("Import the office's schedule spreadsheet");

Artisan::command('schedule:tidy {--dry-run : Show the changes without saving them}', function () {
    $dryRun = (bool) $this->option('dry-run');
    $changes = ScheduleTidy::run($dryRun);

    if (! $changes) {
        return $this->info('Everything is already tidy. Nothing to change.');
    }

    $out = fopen('php://temp', 'w+');
    fputcsv($out, ['What', 'ID', 'Event date / venue', 'Field', 'Before', 'After']);
    foreach ($changes as $change) {
        fputcsv($out, $change);
    }
    rewind($out);
    $csv = 'imports/tidy-changes-'.now()->format('Y-m-d_His').'.csv';
    Storage::disk('local')->put($csv, stream_get_contents($out));
    fclose($out);

    $byField = collect($changes)->countBy(fn ($c) => strtolower($c[0]).' '.$c[3]);
    $this->info(($dryRun ? 'Would change' : 'Changed').' '.count($changes).' values:');
    foreach ($byField as $field => $count) {
        $this->line("  {$field}: {$count}");
    }
    $this->newLine();
    foreach (collect($changes)->where(3, 'name')->take(12) as $c) {
        $this->line("  {$c[4]}  →  {$c[5]}");
    }
    $this->newLine();
    $this->line('  Every change, before and after: '.Storage::disk('local')->path($csv));
    if ($dryRun) {
        $this->comment('  Nothing was saved. Run again without --dry-run to apply.');
    }
})->purpose('Make schedule text consistent: capitalization, typos, rooms and remarks');
