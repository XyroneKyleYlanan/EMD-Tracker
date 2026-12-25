<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use App\Notifications\BookingNotice;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Everything that happens to a booking: sending, answering, backing out, and
 * moving the waitlist. Each step that takes or frees a slot runs while the
 * venue is locked, so nobody can slip in between.
 */
class Bookings
{
    // How many unanswered bookings, and how many places in line, a department can have.
    public const LIMIT = 5;

    public const MESSAGES = [
        'venue_id.required' => 'Choose a venue.',
        'event_date.required' => 'Choose a date.',
        'end_date.after_or_equal' => 'The end date can\'t be before the start date.',
        'event_time.required' => 'Enter the start time.',
        'end_time.required' => 'Enter the end time.',
        'end_time.after' => 'The end time must be after the start time. If it ends the next day, tick "Runs for several days".',
    ];

    // Checked before dates and times are compared: PHP's own date tools fail on anything stranger.
    public const SHAPES = [
        'event_date' => ['bail', 'nullable', 'string', 'regex:/^\d{4}-\d\d-\d\d$/D', 'date_format:Y-m-d'],
        'end_date' => ['bail', 'nullable', 'string', 'regex:/^\d{4}-\d\d-\d\d$/D', 'date_format:Y-m-d'],
        'event_time' => ['bail', 'nullable', 'string', 'regex:/^\d\d:\d\d$/D', 'date_format:H:i'],
        'end_time' => ['bail', 'nullable', 'string', 'regex:/^\d\d:\d\d$/D', 'date_format:H:i'],
    ];

    // What a booking's place, dates and times have to be.
    public static function slotRules(array $slot): array
    {
        $oneDay = blank($slot['end_date'] ?? null) || $slot['end_date'] === ($slot['event_date'] ?? null);

        return [
            'venue_id' => ['required', 'integer', 'exists:venues,id'],
            'venue_details' => ['nullable', 'string', 'max:255'],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:event_date'],
            'event_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', Rule::when($oneDay, 'after:event_time')],
        ];
    }

    public static function refusePast(array $slot): void
    {
        if (Event::startsAt($slot['event_date'], $slot['event_time'])->isPast()) {
            throw ValidationException::withMessages(['event_date' => 'Choose a date and time that hasn\'t passed.']);
        }
    }

    /**
     * Saves a pencil booking. When the slot is taken it's refused with who has
     * it, or joins the waitlist if that was asked for.
     */
    public static function send(User $user, array $slot, bool $waitlist): Booking
    {
        $booking = self::draft($user, $slot);

        return VenueSlots::reserve($booking->venue_id, function () use ($booking, $waitlist) {
            $taken = self::check($booking, $waitlist);
            if (! $waitlist) {
                self::stopIfTaken($taken);
            }
            $booking->save();

            if ($booking->status === 'pencil') {
                self::tellEmd($booking, 'sent');
            }

            return $booking;
        });
    }

    /**
     * What holds the slot now, without saving anything. Stops for the same
     * reasons sending would.
     */
    public static function tryOut(User $user, array $slot): Collection
    {
        return self::check(self::draft($user, $slot), true);
    }

    private static function draft(User $user, array $slot): Booking
    {
        return new Booking([...$slot, 'user_id' => $user->id, 'department_id' => $user->department_id, 'status' => 'pencil']);
    }

    // A taken slot makes it a place in line, and each has its own limit.
    private static function check(Booking $booking, bool $waitlist): Collection
    {
        self::refuseIfOwn($booking);
        $taken = VenueSlots::conflicts($booking->asEvent());
        if ($taken->isEmpty() || $waitlist) {
            $booking->status = $taken->isEmpty() ? 'pencil' : 'waitlisted';
            self::refuseIfTooMany($booking);
        }

        return $taken;
    }

    /**
     * A booking nobody answered yet simply changes. An approved one asks the EMD
     * to move its event, which keeps its old slot until they agree.
     */
    public static function change(Booking $original, User $user, array $slot): Booking
    {
        if ($original->status !== 'approved') {
            return self::edit($original, $slot);
        }
        $event = $original->event;
        $change = new Booking([
            ...$slot,
            'name' => $event?->name ?? $original->name,
            'description' => null,
            'user_id' => $user->id, 'department_id' => $original->department_id, 'status' => 'pencil', 'changes_event_id' => $event?->id,
        ]);

        return VenueSlots::reserve($change->venue_id, function () use ($original, $event, $change) {
            self::refuseUnlessAhead($original->fresh('event'));
            if (Booking::status(...Booking::OPEN)->where('changes_event_id', $event->id)->exists()) {
                self::stop(422, 'You already asked for a change to this booking. Wait for an answer, or cancel it first.');
            }
            $taken = VenueSlots::conflicts($change->asEvent(), $event->id);
            self::stopIfTaken($taken);
            $change->save();
            self::tellEmd($change, 'change');

            return $change;
        });
    }

    private static function edit(Booking $booking, array $slot): Booking
    {
        return VenueSlots::reserve([$booking->venue_id, $slot['venue_id']], function () use ($booking, $slot) {
            $booking = self::unanswered($booking);
            if ($booking->changes_event_id) {
                self::stop(422, 'You already asked for a change to this booking. Wait for an answer, or cancel it first.');
            }
            $oldVenue = $booking->venue_id;
            $booking->fill($slot);
            self::stopIfTaken(VenueSlots::conflicts($booking->asEvent()));
            $booking->save();
            self::advance($oldVenue);

            return $booking;
        });
    }

    public static function approve(Booking $booking, User $by): Booking
    {
        $moving = $booking->changes;

        return VenueSlots::reserve([$booking->venue_id, $moving?->venue_id], function () use ($booking, $by) {
            $booking = self::unanswered($booking);
            VenueSlots::refuseIfTaken($booking->asEvent(), $booking->changes_event_id, $booking->id);

            $event = $booking->changes_event_id ? self::move($booking) : self::createEvent($booking, $by);
            $booking->update([
                'status' => 'approved', 'answered_by' => $by->id, 'answered_at' => now(),
                'event_id' => $booking->changes_event_id ? null : $event->id,
            ]);
            self::tellDepartment($booking, 'approved');

            return $booking;
        });
    }

    public static function decline(Booking $booking, User $by, string $reason): Booking
    {
        return VenueSlots::reserve($booking->venue_id, function () use ($booking, $by, $reason) {
            $booking = self::unanswered($booking, Booking::OPEN);
            $booking->update(['status' => 'declined', 'reason' => $reason, 'answered_by' => $by->id, 'answered_at' => now()]);
            self::tellDepartment($booking, 'declined');
            self::advance($booking->venue_id);

            return $booking;
        });
    }

    /**
     * The department takes back a booking, leaves the line, or backs out of an
     * approved event that hasn't started.
     */
    public static function cancel(Booking $booking, ?string $reason): Booking
    {
        return VenueSlots::reserve([$booking->venue_id, ...self::venuesOf($booking->event)], function () use ($booking, $reason) {
            $booking = Booking::lockForUpdate()->with('event')->findOrFail($booking->id);
            if ($booking->status === 'approved') {
                self::refuseUnlessAhead($booking);
                $booking->event->update(['status' => 'cancelled']);
                self::dropChange($booking->event);
                self::tellEmd($booking, 'backed-out');
            } elseif (! in_array($booking->status, Booking::OPEN, true)) {
                self::stop(409, 'This booking was already answered.');
            }
            $booking->update(['status' => 'cancelled', 'reason' => $reason]);

            self::advance($booking->venue_id);
            if ($booking->event && $booking->event->venue_id && $booking->event->venue_id !== $booking->venue_id) {
                self::advance($booking->event->venue_id);
            }

            return $booking;
        });
    }

    /**
     * Gives the slot to someone else in line. Whoever had it goes back to their
     * place, which is first if they were there first.
     */
    public static function choose(Booking $booking): Booking
    {
        return VenueSlots::reserve($booking->venue_id, function () use ($booking) {
            $booking = self::unanswered($booking, ['waitlisted']);
            $taken = VenueSlots::conflicts($booking->asEvent());
            if ($event = $taken->first(fn (Event $other) => $other->exists)) {
                self::stop(409, "{$event->name} is already approved at that time. Cancel or move it first.");
            }
            Booking::whereIn('id', $taken->pluck('booking_id'))->update(['status' => 'waitlisted']);
            $booking->update(['status' => 'pencil']);
            self::tellDepartment($booking, 'moved-up');
            self::advance($booking->venue_id);

            return $booking;
        });
    }

    /**
     * Moves the line after a slot is freed: everyone waiting whose slot is now
     * open gets a pencil booking, in the order they joined. Call it inside the
     * step that freed the slot.
     */
    public static function advance(?int $venueId): void
    {
        foreach (Booking::status('waitlisted')->where('venue_id', $venueId)->oldestFirst()->get() as $waiting) {
            if (! $waiting->hasStarted() && VenueSlots::conflicts($waiting->asEvent())->isEmpty()) {
                $waiting->update(['status' => 'pencil']);
                self::tellDepartment($waiting, 'moved-up');
                self::tellEmd($waiting, 'sent');
            }
        }
    }

    // Everyone waiting for any slot, first to join first.
    public static function waitlist(): Collection
    {
        return Booking::with(['department', 'venue'])->status('waitlisted')->oldestFirst()->get();
    }

    /**
     * Who is in line for one slot. A page with many slots passes the waitlist,
     * so it's read once.
     *
     * @return Collection<int, array{id: int, department: string, name: string}>
     */
    public static function waitingFor(Event $slot, ?Collection $waitlist = null): Collection
    {
        return ($waitlist ?? self::waitlist())
            ->filter(fn (Booking $waiting) => VenueClashes::between($slot, $waiting->asEvent()))
            ->map(fn (Booking $waiting) => ['id' => $waiting->id, 'department' => $waiting->department->label(), 'name' => $waiting->name])
            ->values();
    }

    /**
     * Bookings nobody answered before they were due to start. Runs with every
     * request, like completing past events, and usually finds nothing.
     */
    public static function expire(): void
    {
        $due = Booking::status(...Booking::OPEN)
            ->where(fn ($q) => $q->whereDate('event_date', '<', today())
                ->orWhere(fn ($today) => $today->whereDate('event_date', today())->whereTime('event_time', '<=', now()->format('H:i:s')))
                // Nothing left to move once the event itself is over.
                ->orWhereHas('changes', fn ($event) => $event->where('status', 'completed')))
            ->get(['id', 'venue_id']);

        foreach ($due->groupBy('venue_id') as $venueId => $bookings) {
            VenueSlots::reserve($venueId, function () use ($venueId, $bookings) {
                Booking::status(...Booking::OPEN)->whereKey($bookings->modelKeys())->update(['status' => 'expired']);
                self::advance($venueId);
            });
        }
    }

    /**
     * Keeps a booking in step when the EMD cancels, restores, moves or deletes
     * the event it became, and tells the department.
     */
    public static function follow(Event $event, bool $moved = false, bool $deleted = false): void
    {
        $booking = $event->booking;
        if (! $booking || $event->status === 'completed') {
            return;
        }
        $off = $deleted || $event->status === 'cancelled';
        if ($off) {
            self::dropChange($event);
        }
        if ($off && $booking->status === 'approved') {
            $booking->update(['status' => 'cancelled', 'reason' => 'Cancelled by the EMD.']);
            self::tellDepartment($booking, 'cancelled-by-emd');
        } elseif (! $off && $booking->status === 'cancelled') {
            $booking->update(['status' => 'approved', 'reason' => null]);
            self::tellDepartment($booking, 'approved');
        } elseif (! $off && $moved) {
            self::tellDepartment($booking, 'moved-by-emd');
        }
    }

    /**
     * Every venue an event holds something at, to lock before changing it: its
     * own, and the one its department asked to move it to.
     *
     * @return int[]
     */
    public static function venuesOf(?Event $event): array
    {
        return $event ? [$event->getOriginal('venue_id'), $event->venue_id, ...Booking::status(...Booking::OPEN)->where('changes_event_id', $event->id)->pluck('venue_id')] : [];
    }

    // An event that's off the schedule has nothing left to move.
    private static function dropChange(Event $event): void
    {
        foreach (Booking::status(...Booking::OPEN)->where('changes_event_id', $event->id)->get() as $change) {
            $change->update(['status' => 'cancelled']);
            self::advance($change->venue_id);
        }
    }

    private static function createEvent(Booking $booking, User $by): Event
    {
        return Event::create([
            ...$booking->only(['name', 'description', 'department_id', 'venue_id', 'venue_details', 'event_date', 'end_date', 'event_time', 'end_time']),
            'department' => $booking->department->label(),
            'event_type' => 'internal',
            'needs_preparation' => false,
            'status' => 'upcoming',
            'created_by' => $by->id,
        ]);
    }

    // The same event moves, so its tasks and files stay with it, and it remembers its first date.
    private static function move(Booking $booking): Event
    {
        $event = $booking->changes;
        if ($event->status !== 'upcoming') {
            self::stop(409, 'This event was cancelled or is already over.');
        }
        $oldVenue = $event->venue_id;

        $event->fill($booking->only(['venue_id', 'venue_details', 'event_date', 'end_date', 'event_time', 'end_time']));
        $event->keepFirstDate();
        $event->save();

        // Its own booking no longer holds the new slot, the event does, so the old one can go to the line.
        $booking->update(['status' => 'approved']);
        self::advance($oldVenue);

        return $event;
    }

    // The booking as it is now, if nobody has answered it yet.
    private static function unanswered(Booking $booking, array $status = ['pencil']): Booking
    {
        $booking = Booking::lockForUpdate()->findOrFail($booking->id);
        if (! in_array($booking->status, $status, true)) {
            self::stop(409, 'This booking was already answered.');
        }

        return $booking;
    }

    private static function refuseUnlessAhead(Booking $booking): void
    {
        $event = $booking->event;
        if ($booking->status !== 'approved' || ! $event || $event->status !== 'upcoming' || Event::startsAt($event->event_date, $event->event_time)->isPast()) {
            self::stop(409, 'This event has already started, or is no longer on the schedule.');
        }
    }

    // A department that already has the slot doesn't need a place in line behind itself.
    private static function refuseIfOwn(Booking $booking): void
    {
        $slot = $booking->asEvent();
        $own = Booking::with(['department', 'venue'])->status(...Booking::OPEN)
            ->where(['department_id' => $booking->department_id, 'venue_id' => $booking->venue_id])
            ->get()->map->asEvent()
            ->concat(Event::where(['department_id' => $booking->department_id, 'venue_id' => $booking->venue_id, 'status' => 'upcoming'])->get());

        if ($own->contains(fn (Event $other) => VenueClashes::between($slot, $other))) {
            self::stop(422, 'Your department already has, or is waiting for, this venue at that time.');
        }
    }

    private static function refuseIfTooMany(Booking $booking): void
    {
        $count = Booking::status($booking->status)->where('department_id', $booking->department_id)->count();
        if ($count >= self::LIMIT) {
            self::stop(422, $booking->status === 'pencil'
                ? 'Your department already has '.self::LIMIT.' bookings waiting for the EMD. Wait for an answer, or cancel one.'
                : 'Your department is already on '.self::LIMIT.' waitlists. Leave one first.');
        }
    }

    private static function stopIfTaken(Collection $taken): void
    {
        if ($taken->isNotEmpty()) {
            self::stop(409, 'This venue is already booked at that time.', ['conflicts' => $taken->map(VenueClashes::summary(...))]);
        }
    }

    private static function stop(int $status, string $message, array $more = []): never
    {
        throw new HttpResponseException(response()->json(['message' => $message, ...$more], $status));
    }

    private static function tellDepartment(Booking $booking, string $what): void
    {
        self::tell(fn () => collect([$booking->user])->filter(fn (?User $user) => $user?->is_active), $booking, $what);
    }

    private static function tellEmd(Booking $booking, string $what): void
    {
        self::tell(fn () => User::whereIn('role', ['admin', 'officer'])->where('is_active', true)->get(), $booking, $what);
    }

    /**
     * @param  callable(): Collection<int, User>  $people
     */
    private static function tell(callable $people, Booking $booking, string $what): void
    {
        Emails::later(function () use ($people, $booking, $what) {
            $notice = new BookingNotice($booking->fresh(['department', 'venue', 'event.venue', 'changes']), $what);
            // One by one, so one bad address doesn't stop the others.
            $people()->each(fn (User $person) => rescue(fn () => Notification::send($person, $notice)));
        });
    }
}
