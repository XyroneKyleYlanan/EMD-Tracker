<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/**
 * Sends emails once everything is really saved, and on a computer also after the
 * answer is sent.
 * The pages already show the true status, so a failed email is logged and
 * never undoes anything.
 */
class Emails
{
    public static function later(Closure $send): void
    {
        $safely = fn () => rescue($send);
        DB::afterCommit(fn () => config('mail.before_response') ? $safely() : defer($safely)->always());
    }

    // Until an email account is set up, emails only go to the log file.
    public static function on(): bool
    {
        return config('mail.default') !== 'log';
    }
}
