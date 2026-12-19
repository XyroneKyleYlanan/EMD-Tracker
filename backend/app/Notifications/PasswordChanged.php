<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the owner their password was changed, in case it wasn't them.
 */
class PasswordChanged extends Notification
{
    public function via(User $user): array
    {
        return ['mail'];
    }

    public function toMail(User $user): MailMessage
    {
        return (new MailMessage)
            ->subject('Your password was changed')
            ->greeting("Hello {$user->name},")
            ->line('The password of your EMD Tracker account was changed, and all your devices were signed out.')
            ->line('If it wasn\'t you, set a new password now and tell the EMD.')
            ->action('Set a new password', config('app.frontend_url').'/forgot-password')
            ->salutation('EMD Tracker, New Era University');
    }
}
