<?php

namespace App\Ai\Tools;

use App\Models\Booking;
use App\Models\Event;
use App\Services\Bookings;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

class ListBookings extends Lookup
{
    private const ANSWERED = 20;

    public function description(): string
    {
        return $this->user->isDepartment()
            ? 'Lists this department\'s own bookings and their status: waiting, on the waitlist, approved, declined, cancelled or expired. It has no reasons: those are on their Home page.'
            : 'Lists every booking that waits for the EMD\'s approval, and everyone on a waitlist.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): string
    {
        $bookings = fn () => Booking::with(['department', 'venue', 'event.venue'])
            ->when($this->user->isDepartment(), fn ($q) => $q->where('department_id', $this->user->department_id));
        $open = $bookings()->status(...Booking::OPEN)->oldestFirst()->get();
        $answered = $this->user->isDepartment()
            ? $bookings()->whereNotIn('status', Booking::OPEN)->latest()->limit(self::ANSWERED)->get()
            : collect();
        if ($open->concat($answered)->isEmpty()) {
            return $this->user->isDepartment() ? 'This department has no bookings yet.' : 'No bookings are waiting.';
        }
        $waitlist = Bookings::waitlist();

        return $open->concat($answered)->map(function (Booking $booking) use ($waitlist) {
            $slot = $booking->asEvent();
            // An approved booking is where its event is now, in case the EMD moved it.
            $slot->fill($booking->event?->only(['venue_id', 'venue_details', 'event_date', 'end_date', 'event_time', 'end_time']) ?? []);
            $slot->setRelation('venue', $booking->event ? $booking->event->venue : $booking->venue);

            return $this->line($slot, match ($booking->status) {
                'pencil' => ($booking->changes_event_id ? 'asks to move an approved event here, ' : '').'waiting for the EMD\'s approval',
                'waitlisted' => 'on the waitlist, number '.(Bookings::waitingFor($booking->asEvent(), $waitlist)->search(fn (array $other) => $other['id'] === $booking->id) + 1).' in line'.($this->user->isDepartment() ? '. Its button is "Leave"' : ''),
                'approved' => 'approved'.($booking->event?->status === 'completed' ? ', already over' : ''),
                'expired' => 'expired, not answered in time',
                default => $booking->status,
            });
        })->join("\n");
    }
}
