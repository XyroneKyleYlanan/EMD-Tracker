<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Document;
use App\Models\Event;
use App\Models\Venue;
use App\Services\Bookings;
use App\Services\VenueClashes;
use App\Services\VenueSlots;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $events = Event::with([
            Event::READINESS_TASKS,
            'creator:id,name',
            'venue:id,name',
        ])
            ->when($request->boolean('mine'), fn ($q) => $q->involving($request->user()))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->boolean('prepared'), fn ($q) => $q->where('needs_preparation', true))
            ->orderBy('event_date')
            ->get();

        $events->transform(fn ($event) => $this->summarize($event));

        return response()->json(['events' => $events]);
    }

    public function show(Event $event): JsonResponse
    {
        $event->load([
            'tasks.assignee:id,name,email,role',
            'creator:id,name',
            'documents.uploader:id,name',
            'venue.building',
            'booking.user:id,name',
        ]);
        $event->booked_by = $event->booking?->user?->name;
        $event->unsetRelation('booking');

        // Other bookings at the same venue and time, while it's still to come.
        $event->clashes = $event->status === 'upcoming'
            ? VenueClashes::for($event)->map(fn (Event $other) => VenueClashes::summary($other))
            : [];
        // Departments that get the slot, in this order, if it's freed.
        $event->waitlist = $event->status === 'upcoming' ? Bookings::waitingFor($event) : [];

        $event->max_upload_mb = Document::maxUploadMb();

        return response()->json(['event' => $event->append('readiness_reason')]);
    }

    /**
     * Bookings that already hold a slot, so the form can say it's taken while
     * the date, time and venue are being chosen.
     */
    public function clashes(Request $request): JsonResponse
    {
        $request->validate(Bookings::SHAPES);
        $data = $request->validate([
            'venue_id' => ['nullable', 'integer'],
            'venue_details' => ['nullable', 'string', 'max:255'],
            'event_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'event_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'ignore' => ['nullable', 'integer'],
            'ignore_booking' => ['nullable', 'integer'],
        ]);

        $event = new Event(collect($data)->except(['ignore', 'ignore_booking'])->all());
        $event->status = 'upcoming';

        return response()->json([
            'clashes' => VenueSlots::conflicts($event, $data['ignore'] ?? null, $data['ignore_booking'] ?? null)->map(fn (Event $other) => VenueClashes::summary($other)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateDetails($request);

        $event = new Event([
            ...$data,
            'event_type' => $data['event_type'] ?? 'internal',
            'needs_preparation' => $data['needs_preparation'] ?? false,
            'status' => Event::statusForDate($data['event_date'], $data['end_date'] ?? null, $data['end_time'] ?? null),
            'created_by' => $request->user()->id,
        ]);
        VenueSlots::reserve($event->venue_id, function () use ($event) {
            VenueSlots::refuseIfTaken($event);
            $event->save();
        });

        return response()->json(['event' => $this->withSummary($event)], 201);
    }

    public function update(Request $request, Event $event): JsonResponse
    {
        $data = $this->validateDetails($request, $event);

        $slot = VenueSlots::of($event);
        $event->fill(collect($data)->except(['cancelled', 'rescheduled'])->all());
        $event->keepFirstDate($request->boolean('rescheduled'));

        // Status follows the date and time, so moving a past event into the
        // future reopens it and moving one into the past closes it. A cancelled
        // event stays cancelled until it's explicitly restored.
        $cancelled = $data['cancelled'] ?? $event->status === 'cancelled';
        $event->status = $cancelled ? 'cancelled' : Event::statusForDate($event->event_date, $event->end_date, $event->end_time);

        // Only a new slot is checked, so an older event that already overlaps can still be edited.
        $oldVenue = $event->getOriginal('venue_id');
        VenueSlots::reserve(Bookings::venuesOf($event), function () use ($event, $slot, $oldVenue) {
            $moved = VenueSlots::of($event) !== $slot;
            if ($moved) {
                VenueSlots::refuseIfTaken($event);
            }
            $event->save();

            // A department's booking follows its event, and a freed slot goes to the waitlist.
            Bookings::follow($event, $moved);
            if ($moved) {
                Bookings::advance($oldVenue);
            }
        });

        return response()->json(['event' => $this->withSummary($event)]);
    }

    public function destroy(Event $event): JsonResponse
    {
        $files = $event->documents()->pluck('file_path')->all();
        VenueSlots::reserve(Bookings::venuesOf($event), function () use ($event) {
            Bookings::follow($event, deleted: true);
            $event->delete();
            Bookings::advance($event->venue_id);
        });

        // The database removes the event's documents; their files go with them.
        Storage::delete($files);
        Storage::deleteDirectory($event->documentsFolder());

        return response()->json(['message' => 'Event deleted.']);
    }

    private function validateDetails(Request $request, ?Event $event = null): array
    {
        $creating = $event === null;
        $required = $creating ? 'required' : 'sometimes';
        $request->validate(Bookings::SHAPES);

        // End time must come after the start time, unless the event runs over several days.
        $startDate = $request->input('event_date', $event?->event_date?->toDateString());
        $endDate = $request->exists('end_date') ? $request->input('end_date') : $event?->end_date?->toDateString();
        $singleDay = ! $endDate || $endDate === $startDate;

        $data = $request->validate([
            'name' => [$required, 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'department' => ['nullable', 'string', 'max:255'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $event?->department_id))],
            'event_type' => ['sometimes', Rule::in(['internal', 'external'])],
            'venue_id' => ['nullable', 'integer', 'exists:venues,id'],
            'venue_details' => ['nullable', 'string', 'max:255', Rule::requiredIf($creating && ! $request->filled('venue_id'))],
            'event_date' => [$required, 'date'],
            'end_date' => array_filter(['nullable', 'date', $startDate ? "after_or_equal:{$startDate}" : null]),
            'event_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', Rule::when($singleDay && $request->filled('event_time'), 'after:event_time')],
            'control_number' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:255'],
            'needs_preparation' => ['sometimes', 'boolean'],
            'cancelled' => [$creating ? 'prohibited' : 'sometimes', 'boolean'],
            // When the date or time changes: true for a reschedule, false for a correction.
            'rescheduled' => [$creating ? 'prohibited' : 'sometimes', 'boolean'],
        ], [
            'venue_details.required' => 'Choose a venue, or type where the event is held.',
            'end_date.after_or_equal' => 'The end date can\'t be before the start date.',
            'end_time.after' => Bookings::MESSAGES['end_time.after'],
        ]);

        // From the list, the department's own name is used; typed text means it isn't on the list.
        if (isset($data['department_id'])) {
            $data['department'] = Department::find($data['department_id'])->label();
        } elseif (array_key_exists('department', $data)) {
            $data['department_id'] = null;
        }

        $this->refuseTypedVenue($data, $event);

        return $data;
    }

    // A typed place can't be checked for overlaps, so one that's really a venue has to be chosen from the list.
    private function refuseTypedVenue(array $data, ?Event $event): void
    {
        $venueId = array_key_exists('venue_id', $data) ? $data['venue_id'] : $event?->venue_id;
        $typed = VenueClashes::room($data['venue_details'] ?? null);
        $unchanged = $event && ! $event->venue_id && $typed === VenueClashes::room($event->venue_details);
        if ($venueId || $typed === '' || $unchanged) {
            return;
        }

        $venue = Venue::pluck('name')->first(fn (string $name) => VenueClashes::room($name) === $typed);
        if ($venue) {
            throw ValidationException::withMessages([
                'venue_details' => "{$venue} is on the venue list. Choose it there, so double bookings are caught.",
            ]);
        }
    }

    private function withSummary(Event $event): Event
    {
        $event->load([Event::READINESS_TASKS, 'creator:id,name', 'venue.building']);

        return $this->summarize($event);
    }

    // Tasks done so far, and how many people have a task on the event.
    private function summarize(Event $event): Event
    {
        $event->task_summary = [
            'total' => $event->tasks->count(),
            'done' => $event->tasks->where('status', 'done')->count(),
            'people' => $event->tasks->whereNotNull('assigned_to')->pluck('assigned_to')->unique()->count(),
        ];

        return $event;
    }
}
