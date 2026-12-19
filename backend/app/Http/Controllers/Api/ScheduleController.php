<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use App\Services\ScheduleExport;
use App\Services\VenueClashes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The office's schedule sheet: every NEU event for a year, visible to all roles.
 */
class ScheduleController extends Controller
{
    private const FOR_DEPARTMENTS = [
        'id', 'name', 'department', 'event_date', 'end_date', 'event_time', 'end_time', 'location', 'venue', 'building', 'status', 'ongoing',
    ];

    public function index(Request $request): JsonResponse
    {
        $years = Event::pluck('event_date')->map->year->push(today()->year)->unique()->sort()->values();
        $year = (int) $request->input('year', today()->year);

        $events = Event::with(['venue.building', Event::READINESS_TASKS])
            ->whereYear('event_date', $year)
            ->orderBy('event_date')
            ->orderBy('event_time')
            ->get();

        // Double bookings matter for events still to come; past ones can't be fixed.
        $clashes = VenueClashes::within($events);

        $rows = $events->map(fn (Event $e) => [
            'id' => $e->id,
            'name' => $e->name,
            'event_type' => $e->event_type,
            'department' => $e->department,
            'event_date' => $e->event_date->toDateString(),
            'end_date' => $e->end_date?->toDateString(),
            'event_time' => $e->event_time,
            'end_time' => $e->end_time,
            'original_date' => $e->original_date?->toDateString(),
            'original_time' => $e->original_time,
            'location' => $e->location,
            'venue' => $e->venue?->name,
            'building' => $e->venue?->building?->only(['id', 'name', 'color']),
            'control_number' => $e->control_number,
            'remarks' => $e->remarks,
            'status' => $e->status,
            'ongoing' => $e->ongoing,
            'clashes' => $e->status === 'upcoming' ? collect($clashes[$e->id] ?? [])->pluck('name')->values() : [],
            'readiness' => $e->readiness,
            'needs_preparation' => $e->needs_preparation,
        ]);

        // Other departments see what's booked, not the EMD's own notes and preparation.
        if ($request->user()->isDepartment()) {
            $rows = $rows->map(fn (array $row) => Arr::only($row, self::FOR_DEPARTMENTS));
        }

        return response()->json([
            'year' => $year, 'current_year' => today()->year, 'years' => $years, 'events' => $rows,
            'pencil' => $this->pencil($year, $request->user()),
        ]);
    }

    /**
     * Bookings waiting for the EMD's answer. They hold their slot, so everyone
     * sees them; what another department planned stays private.
     */
    private function pencil(int $year, User $user): Collection
    {
        return Booking::with(['department', 'venue.building'])->status('pencil')
            ->whereYear('event_date', $year)->orderBy('event_date')->orderBy('event_time')->get()
            ->map(fn (Booking $b) => [
                'id' => "b{$b->id}",
                'name' => $user->isDepartment() && $user->department_id !== $b->department_id ? null : $b->name,
                'department' => $b->department->label(),
                'event_date' => $b->event_date->toDateString(),
                'end_date' => $b->end_date?->toDateString(),
                'event_time' => $b->event_time,
                'end_time' => $b->end_time,
                'location' => $b->location,
                'venue' => $b->venue->name,
                'building' => $b->venue->building?->only(['id', 'name', 'color']),
                'event_type' => 'internal',
                'status' => 'pencil',
            ]);
    }

    /**
     * The year as an Excel (.xlsx, the default) or CSV file. When the page is
     * filtered it sends the rows it shows (ids), so the file always matches it.
     */
    public function export(Request $request): Response
    {
        $request->validate([
            'format' => ['nullable', Rule::in(['xlsx', 'csv'])],
            // Sent but empty means no rows on screen, which isn't the whole year.
            'ids' => ['sometimes', 'required', 'string', 'regex:/^\d+(,\d+)*$/'],
        ]);
        $year = (int) $request->input('year', today()->year);
        $format = $request->input('format', 'xlsx');

        $events = ScheduleExport::events($year);
        $note = null;
        $name = "emd-schedule-{$year}";
        if ($request->filled('ids')) {
            $total = $events->count();
            $events = $events->whereIn('id', explode(',', $request->input('ids')))->values();
            $note = "{$events->count()} of {$total} events";
            $name .= '-filtered';
        }

        return $format === 'csv'
            ? response(ScheduleExport::csv($events), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$name}.csv\"",
            ])
            : response(ScheduleExport::xlsx($year, $events, $note), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$name}.xlsx\"",
            ]);
    }
}
