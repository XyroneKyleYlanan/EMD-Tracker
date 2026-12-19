<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The "Forgot password" email.
 */
class PasswordLink extends Notification
{
    public function __construct(public string $token) {}

    public function via(User $user): array
    {
        return ['mail'];
    }

    public function toMail(User $user): MailMessage
    {
        return (new MailMessage)
            ->subject('Set a new password')
            ->greeting("Hello {$user->name},")
            ->line('Someone asked to set a new password for your EMD Tracker account.')
            ->action('Set a new password', $this->link($user))
            ->line('The link works once, for '.config('auth.passwords.users.expire').' minutes.')
            ->line('If it wasn\'t you, ignore this email. Your password stays the same.')
            ->salutation('EMD Tracker, New Era University');
    }

    // The part after # stays in the browser, so the token never reaches a server's log.
    public function link(User $user): string
    {
        return config('app.frontend_url').'/reset-password#'.http_build_query(['token' => $this->token, 'email' => $user->email]);
    }
}
