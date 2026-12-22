<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Two bookings can never hold the same venue and time. VenueClashes says what
 * counts as an overlap; this refuses to save one.
 */
class VenueSlots
{
    /**
     * Runs the check and the save together while the venue is locked, so two
     * people saving at the same moment can't both get the slot.
     */
    public static function reserve(int|array|null $venues, Closure $save): mixed
    {
        return DB::transaction(function () use ($venues, $save) {
            $ids = array_unique(array_filter((array) $venues));
            // Always in the same order, so two people moving events both ways never wait for each other.
            $locked = Venue::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            abort_if($locked->count() < count($ids), 422, 'That venue was just merged or deleted. Refresh the page and choose another.');

            return $save();
        });
    }

    /**
     * What already holds this slot: events, and pencil bookings waiting for the
     * EMD. Events that are over are history, so they're never checked.
     */
    public static function conflicts(Event $slot, ?int $ignore = null, ?int $ignoreBooking = null): Collection
    {
        if (! $slot->event_date || Event::statusForDate($slot->event_date, $slot->end_date, $slot->end_time) === 'completed') {
            return collect();
        }

        $ignore ??= $slot->id;
        $ignoreBooking ??= $slot->getAttribute('booking_id');

        return VenueClashes::for($slot, $ignore)->concat(
            Booking::with(['department', 'venue:id,name'])
                ->status('pencil')
                ->where('venue_id', $slot->venue_id)
                ->when($ignoreBooking, fn ($q) => $q->whereKeyNot($ignoreBooking))
                // An event isn't in the way of the move its own department asked for.
                ->when($ignore, fn ($q) => $q->where(fn ($other) => $other->whereNull('changes_event_id')->orWhere('changes_event_id', '!=', $ignore)))
                ->tap(fn ($q) => VenueClashes::sameDays($q, $slot))
                ->orderBy('event_date')->orderBy('event_time')
                ->when(DB::transactionLevel() > 0, fn ($q) => $q->lockForUpdate())
                ->get()
                ->map->asEvent()
                ->filter(fn (Event $pencil) => $slot->status !== 'cancelled' && VenueClashes::between($slot, $pencil)),
        )->values();
    }

    /**
     * Every event and pencil booking on the calendar between two dates, as
     * events: at one venue, at several, or at all of them.
     */
    public static function held(Carbon $from, Carbon $to, int|array|null $venues = null): Collection
    {
        $range = new Event(['event_date' => $from, 'end_date' => $to]);
        $between = fn ($query) => $query->when($venues, fn ($q) => $q->whereIn('venue_id', (array) $venues))->tap(fn ($q) => VenueClashes::sameDays($q, $range));

        return $between(Event::with('venue'))->where('status', '!=', 'cancelled')->get()
            ->concat($between(Booking::with(['department', 'venue']))->status('pencil')->get()->map->asEvent());
    }

    /**
     * What else is on in the same building at that time. It never blocks: rooms
     * are typed by hand, so the EMD looks before approving. $ignore is the
     * event a booking asks to move.
     */
    public static function nearby(Event $slot, ?int $ignore = null): Collection
    {
        $building = $slot->venue?->building_id;

        return self::held($slot->event_date, $slot->end_date ?? $slot->event_date, $building ? Venue::where('building_id', $building)->pluck('id')->all() : [$slot->venue_id])
            ->filter(fn (Event $other) => VenueClashes::sameTime($slot, $other)
                && ($other->exists ? $other->id !== $ignore : $other->booking_id !== $slot->booking_id))
            ->sortBy(fn (Event $other) => "{$other->event_date->toDateString()} {$other->event_time}")
            ->values();
    }

    // Departments see who pencil booked a time, but not what for, unless it's their own.
    public static function nameFor(User $user, Event $slot): ?string
    {
        return match (true) {
            $slot->exists => $slot->name,
            ! $user->isDepartment(), $user->department_id === $slot->booked_for => $slot->title,
            default => null,
        };
    }

    // Call inside reserve(), before saving.
    public static function refuseIfTaken(Event $slot, ?int $ignore = null, ?int $ignoreBooking = null): void
    {
        $conflicts = self::conflicts($slot, $ignore, $ignoreBooking);
        if ($conflicts->isEmpty()) {
            return;
        }

        $message = "{$conflicts[0]->venue->name} is already booked at that time: {$conflicts->pluck('name')->join(', ')}.";
        throw new HttpResponseException(response()->json([
            'message' => $message,
            'errors' => ['venue_id' => [$message]],
            'conflicts' => $conflicts->map(fn (Event $other) => VenueClashes::summary($other)),
        ], 422));
    }

    /**
     * What an event holds, to tell whether an edit changes it. "09:00" and
     * "09:00:00" are the same time, and a cancelled event holds nothing.
     */
    public static function of(Event $event): ?array
    {
        return $event->status === 'cancelled' ? null : [
            (int) $event->venue_id,
            VenueClashes::room($event->venue_details),
            $event->event_date->toDateString(),
            ($event->end_date ?? $event->event_date)->toDateString(),
            substr((string) $event->event_time, 0, 5),
            substr((string) $event->end_time, 0, 5),
        ];
    }
}
