<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Sends emails once everything is really saved and the answer is on its way.
 * The pages already show the true status, so a failed email is logged and
 * never undoes anything.
 */
class Emails
{
    public static function later(Closure $send): void
    {
        DB::afterCommit(fn () => defer(function () use ($send) {
            try {
                $send();
            } catch (Throwable $e) {
                report($e);
            }
        })->always());
    }

    // Until an email account is set up, emails only go to the log file.
    public static function on(): bool
    {
        return config('mail.default') !== 'log';
    }
}
