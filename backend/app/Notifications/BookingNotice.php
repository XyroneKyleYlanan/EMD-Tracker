<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\Event;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The emails about a booking, to the department or to the EMD. $what says
 * which one.
 */
class BookingNotice extends Notification
{
    public function __construct(public Booking $booking, public string $what) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $department = $this->booking->department->name;
        $name = $this->booking->name;
        $change = (bool) $this->booking->changes_event_id;
        [$subject, $line] = match ($this->what) {
            'approved' => $change
                ? ["Change approved: {$name}", 'The EMD approved your change. The event is now on:']
                : ["Approved: {$name}", 'The EMD approved your booking. It is now on the schedule:'],
            'declined' => $change
                ? ["Change declined: {$name}", 'The EMD declined your change, so the event keeps its old schedule. You asked for:']
                : ["Declined: {$name}", 'The EMD declined this booking:'],
            'moved-up' => ["Your turn: {$name}", 'A slot you were waiting for is now pencil booked for you. The EMD still has to approve it:'],
            'cancelled-by-emd' => ["Cancelled: {$name}", 'The EMD cancelled this event:'],
            'moved-by-emd' => ["Moved: {$name}", 'The EMD changed the schedule of this event. It is now on:'],
            'sent' => ["New booking from {$department}", "{$department} sent a booking that needs your approval:"],
            'change' => ["{$department} asks to move {$name}", "{$department} asks to move this approved event to:"],
            'backed-out' => ["{$department} backed out: {$name}", "{$department} cancelled this approved event:"],
        };

        $mail = (new MailMessage)->subject($subject)->greeting("Hello {$notifiable->name},")->line($line)->line("**{$name}**")->line($this->slot());
        if ($this->booking->reason && in_array($this->what, ['declined', 'backed-out'], true)) {
            $mail->line("Reason: {$this->booking->reason}");
        }

        return $mail->action('Open EMD Tracker', config('app.frontend_url'))->salutation('EMD Tracker, New Era University');
    }

    // "Wednesday, January 20, 2027, 8:00 AM to 5:00 PM, University Hall"
    private function slot(): string
    {
        $slot = $this->booking->event ?? $this->booking;
        $start = Event::startsAt($slot->event_date, $slot->event_time);
        $days = $start->format('l, F j, Y').($slot->end_date && ! $slot->end_date->isSameDay($start) ? ' to '.$slot->end_date->format('l, F j, Y') : '');
        $hours = $slot->event_time ? $start->format('g:i A').($slot->end_time ? ' to '.Event::startsAt($start, $slot->end_time)->format('g:i A') : '') : null;

        return implode(', ', array_filter([$days, $hours, $slot->location]));
    }
}
