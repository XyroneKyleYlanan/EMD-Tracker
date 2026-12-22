<?php

namespace App\Console\Commands;

use App\Ai\Assistant;
use App\Models\User;
use App\Services\Emails;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

/**
 * Run before every online update, with the online settings:
 * php artisan app:check-online --env=online
 */
class CheckOnline extends Command
{
    // It's in the README, so anyone in the world knows it.
    private const DEMO_PASSWORD = 'password123';

    protected $signature = 'app:check-online';

    protected $description = 'Check that the online version is safe and fully set up';

    public function handle(): int
    {
        $ready = true;
        foreach ([
            'Error pages hide the code' => fn () => config('app.debug') ? 'Set APP_DEBUG=false.' : null,
            'The app has its own key' => fn () => config('app.key') ? null : 'Set APP_KEY (php artisan key:generate --show).',
            'The address is a secure one' => fn () => str_starts_with(config('app.frontend_url'), 'https://') ? null : 'Set APP_URL to the https:// address, and leave out FRONTEND_URL.',
            'The database answers, over a secure line' => $this->database(...),
            'No account uses the demo password' => fn () => $this->accounts('These still use the demo password', fn (User $user) => Hash::check(self::DEMO_PASSWORD, $user->password)),
            'Every account has a real email' => fn () => $this->accounts('These can\'t receive a "Forgot password" link', fn (User $user) => ! $user->routeNotificationForMail()),
            'There is an Administrator' => fn () => $this->admins() ? null : 'Add an Administrator account.',
            'Files are saved, and kept private' => $this->files(...),
            'Backups are kept online' => fn () => config('backup.disk') ? null : 'Set BACKUP_DISK=s3.',
            'The nightly run has a secret' => fn () => strlen((string) config('backup.secret')) >= 16 ? null : 'Set CRON_SECRET to at least 16 random characters.',
            'Emails can be sent' => $this->emails(...),
            'The assistant has a working key' => $this->assistant(...),
        ] as $check => $problem) {
            try {
                $problem = $problem();
            } catch (Throwable $e) {
                $problem = $e->getMessage();
            }
            $problem ? $this->error("✗ {$check}: {$problem}") : $this->line("✓ {$check}");
            $ready = $ready && ! $problem;
        }

        if (! $ready) {
            $this->newLine();
            $this->error('Not ready. Fix the lines marked ✗ first.');

            return 1;
        }
        if ($this->admins() === 1) {
            $this->warn('Tip: add a second Administrator, so nobody gets locked out.');
        }
        $this->info('Ready to go online.');

        return 0;
    }

    private function database(): ?string
    {
        DB::select('select 1');
        if (DB::getDriverName() !== 'mysql') {
            return null;
        }

        return (DB::selectOne("SHOW STATUS LIKE 'Ssl_cipher'")->Value ?? '') === '' ? 'The connection isn\'t encrypted. Set MYSQL_ATTR_SSL_CA.' : null;
    }

    // Deactivated accounts can't log in, so they don't count.
    private function accounts(string $problem, callable $isWrong): ?string
    {
        $wrong = User::where('is_active', true)->get()->filter($isWrong);

        return $wrong->isEmpty() ? null : "{$problem}: {$wrong->pluck('email')->join(', ')}.";
    }

    private function admins(): int
    {
        return User::where(['role' => 'admin', 'is_active' => true])->count();
    }

    // Saves a small file, opens it with a link, then tries without one.
    private function files(): ?string
    {
        if (config('filesystems.default') !== 's3') {
            return 'Set FILESYSTEM_DISK=s3.';
        }
        $file = 'check/'.bin2hex(random_bytes(8)).'.txt';
        if (! Storage::put($file, 'ok')) {
            return 'The storage refused a file. Check the AWS_ settings.';
        }

        try {
            $link = Storage::temporaryUrl($file, now()->addMinute());

            return match (true) {
                ! Http::get($link)->successful() => 'A saved file can\'t be opened.',
                Http::get(strtok($link, '?'))->successful() => 'Anyone can open the files. Make the bucket private.',
                default => null,
            };
        } finally {
            Storage::delete($file);
        }
    }

    // Asks Google about the model, which doesn't use up a question.
    private function assistant(): ?string
    {
        $service = config('ai.providers.'.Assistant::services()[0]);
        if (! $service['key']) {
            return $service['driver'] === 'gemini' ? 'Set GEMINI_API_KEY.' : 'Set the key of the AI service.';
        }
        if ($service['driver'] !== 'gemini') {
            return null;
        }
        $answer = Http::withHeader('x-goog-api-key', $service['key'])
            ->get("https://generativelanguage.googleapis.com/v1beta/models/{$service['models']['text']['default']}");

        return $answer->successful() ? null : 'Google refused it: '.($answer->json('error.message') ?? "error {$answer->status()}");
    }

    private function emails(): ?string
    {
        if (! Emails::on()) {
            return 'Set the MAIL_ settings.';
        }
        $transport = Mail::mailer()->getSymfonyTransport();
        if ($transport instanceof SmtpTransport) {
            if (! config('mail.mailers.smtp.username') || ! config('mail.mailers.smtp.password')) {
                return 'Set MAIL_USERNAME and MAIL_PASSWORD.';
            }
            // Logs in to the email account without sending anything.
            $transport->start();
        }

        return null;
    }
}
