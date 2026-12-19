<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Venue;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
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
    public static function reserve(?int $venueId, Closure $save): mixed
    {
        return DB::transaction(function () use ($venueId, $save) {
            Venue::whereKey($venueId)->lockForUpdate()->first();

            return $save();
        });
    }

    /**
     * The bookings already holding this slot. Events that are over are history,
     * so they're never checked.
     */
    public static function conflicts(Event $slot, ?int $ignore = null): Collection
    {
        if (! $slot->event_date || Event::statusForDate($slot->event_date, $slot->end_date, $slot->end_time) === 'completed') {
            return collect();
        }

        return VenueClashes::for($slot, $ignore);
    }

    // Call inside reserve(), before saving.
    public static function refuseIfTaken(Event $slot): void
    {
        $conflicts = self::conflicts($slot);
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
