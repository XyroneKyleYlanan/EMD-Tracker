<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use App\Services\Bookings;
use App\Services\VenueClashes;
use App\Services\VenueSlots;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Departments book venues here, and the EMD answers. The rules are in the
 * Bookings service.
 */
class BookingController extends Controller
{
    private const SHOWN = ['department', 'user:id,name', 'answerer:id,name', 'venue', 'event.venue', 'changes.venue'];

    // A department's own bookings; everyone's for the EMD. Newest first, and
    // whatever is still open is never left out. The answered ones only grow,
    // so the page asks for as many as it shows.
    public function index(Request $request): JsonResponse
    {
        $limit = $request->validate(['answered' => ['sometimes', 'integer', 'min:1']])['answered'] ?? 200;
        $user = $request->user();
        $waitlist = Bookings::waitlist();
        $bookings = fn () => Booking::with(self::SHOWN)
            ->when($user->isDepartment(), fn ($q) => $q->where('department_id', $user->department_id));
        $answered = $bookings()->whereNotIn('status', Booking::OPEN);

        return response()->json([
            'answered_total' => $answered->count(),
            'bookings' => $bookings()->status(...Booking::OPEN)->latest()->latest('id')->get()
                // By the date each row shows: when it was answered, or sent if nobody did.
                ->concat($answered->orderByRaw('coalesce(answered_at, created_at) desc')->latest('id')->limit((int) $limit)->get())
                ->map(fn (Booking $b) => $this->row($b, $user, $waitlist)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(Bookings::SHAPES);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'waitlist' => ['sometimes', 'boolean'],
            ...Bookings::slotRules($request->all()),
        ], Bookings::MESSAGES);
        Bookings::refusePast($data);

        $booking = Bookings::send($request->user(), collect($data)->except('waitlist')->all(), $request->boolean('waitlist'));

        return $this->answer($booking, $request, 201);
    }

    public function change(Request $request, Booking $booking): JsonResponse
    {
        $this->own($booking, $request);
        $request->validate(Bookings::SHAPES);
        // The name and description can change until the EMD answers; after that they're the event's.
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            ...Bookings::slotRules($request->all()),
        ], Bookings::MESSAGES);
        Bookings::refusePast($data);

        return $this->answer(Bookings::change($booking, $request->user(), $data), $request, 201);
    }

    public function cancel(Request $request, Booking $booking): JsonResponse
    {
        $this->own($booking, $request);
        // Backing out of an approved event tells the EMD why.
        $data = $request->validate([
            'reason' => [Rule::requiredIf($booking->status === 'approved'), 'nullable', 'string', 'max:255'],
        ], ['reason.required' => 'Tell the EMD why you are backing out.']);

        return $this->answer(Bookings::cancel($booking, $data['reason'] ?? null), $request);
    }

    public function approve(Request $request, Booking $booking): JsonResponse
    {
        return $this->answer(Bookings::approve($booking, $request->user()), $request);
    }

    public function decline(Request $request, Booking $booking): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Tell the department why.']);

        return $this->answer(Bookings::decline($booking, $request->user(), $data['reason']), $request);
    }

    public function choose(Request $request, Booking $booking): JsonResponse
    {
        return $this->answer(Bookings::choose($booking), $request);
    }

    /**
     * A venue's taken hours for every day of a month, so a free time can be
     * picked before sending anything.
     */
    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'venue_id' => ['required', 'integer', 'exists:venues,id'],
            'month' => ['required', 'date_format:Y-m'],
        ]);
        $from = Carbon::createFromFormat('!Y-m', $data['month']);
        $to = $from->copy()->endOfMonth();

        $days = [];
        foreach (VenueSlots::held($from, $to, $data['venue_id'])->sortBy('event_time') as $slot) {
            $last = ($slot->end_date ?? $slot->event_date)->min($to);
            for ($day = $slot->event_date->max($from)->copy(); $day->lte($last); $day->addDay()) {
                $days[$day->toDateString()][] = [
                    'from' => substr((string) $slot->event_time, 0, 5) ?: null,
                    'to' => substr((string) $slot->end_time, 0, 5) ?: null,
                    'room' => $slot->venue_details,
                    'department' => $slot->department,
                    'name' => VenueSlots::nameFor($request->user(), $slot),
                    'pencil' => ! $slot->exists,
                ];
            }
        }

        return response()->json(['days' => (object) $days]);
    }

    private function own(Booking $booking, Request $request): void
    {
        abort_unless($booking->department_id === $request->user()->department_id, 403, 'This booking belongs to another department.');
    }

    private function answer(Booking $booking, Request $request, int $status = 200): JsonResponse
    {
        return response()->json(['booking' => $this->row($booking->fresh(self::SHOWN), $request->user(), Bookings::waitlist())], $status);
    }

    private function row(Booking $booking, User $user, Collection $waitlist): array
    {
        // An approved booking shows its event as it is now, in case the EMD moved it.
        $shown = $booking->event ?? $booking;
        $waits = $booking->status === 'waitlisted';
        $holds = $booking->status === 'pencil' || ($booking->status === 'approved' && $booking->event?->status === 'upcoming');
        $line = $waits || $holds ? Bookings::waitingFor($booking->event ?? $booking->asEvent(), $waitlist) : collect();

        return [
            'id' => $booking->id,
            'status' => $booking->status,
            'name' => $shown->name,
            'description' => $booking->description,
            'department' => $booking->department->label(),
            'requested_by' => $booking->user?->name,
            'created_at' => $booking->created_at->toIso8601String(),
            'answered_by' => $booking->answerer?->name,
            'answered_at' => $booking->answered_at?->toIso8601String(),
            'reason' => $booking->reason,
            'event_id' => $booking->event_id,
            'event_status' => $booking->event?->status,
            ...$this->slot($shown),
            // Waiting: its place in line, and what holds the slot now.
            'place' => $waits ? $line->search(fn (array $other) => $other['id'] === $booking->id) + 1 : null,
            'behind' => $waits ? VenueSlots::conflicts($booking->asEvent())->map(VenueClashes::summary(...)) : [],
            // Who else wants the slot is only the EMD's to know.
            'waiting' => $holds && ! $user->isDepartment() ? $line->pluck('department') : [],
            // What else is on in that building, to look at before approving.
            'nearby' => $booking->status === 'pencil' && ! $user->isDepartment()
                ? VenueSlots::nearby($booking->asEvent(), $booking->changes_event_id)->map(fn (Event $other) => [
                    'name' => VenueSlots::nameFor($user, $other), 'department' => $other->department, 'pencil' => ! $other->exists, ...$this->slot($other),
                ]) : [],
            // The approved event this asks to move, and where it is now.
            'changes' => $booking->changes ? ['event_id' => $booking->changes_event_id, ...$this->slot($booking->changes)] : null,
        ];
    }

    private function slot(Booking|Event $at): array
    {
        return [
            'venue_id' => $at->venue_id,
            'venue_details' => $at->venue_details,
            'location' => $at->location,
            'event_date' => $at->event_date->toDateString(),
            'end_date' => $at->end_date?->toDateString(),
            'event_time' => $at->event_time,
            'end_time' => $at->end_time,
        ];
    }
}
