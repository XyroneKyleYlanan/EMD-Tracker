<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Department;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use App\Services\DepartmentNames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AnalyticsController extends Controller
{
    // How many years get their own column. Older ones still count in the totals.
    private const COLUMNS = 3;

    public function index(Request $request): JsonResponse
    {
        $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']]);
        $year = $request->integer('year') ?: null;

        // Events count in the year they start.
        $inYear = fn ($query) => $query->when($year, fn ($q) => $q->whereYear('event_date', $year));
        $events = $inYear(Event::query())->get();
        // A cancelled event didn't use its venue.
        $held = $events->where('status', '!=', 'cancelled');
        $names = new DepartmentNames;
        $of = $held->mapWithKeys(fn (Event $event) => [$event->id => $names->of($event)])->all();
        $years = Event::pluck('event_date')->map->year->unique()->sort()->values();

        return response()->json([
            'year' => $year,
            'years' => $years,
            'columns' => $year ? [$year] : $years->take(-self::COLUMNS)->values(),
            'since' => $events->min('event_date')?->toDateString(),
            'schedule' => $this->schedule($events),
            'venues' => $this->venues($held, $of),
            'departments' => $this->departments($held, $of),
            'months' => $this->spread($held, 12, fn (Event $event) => $event->event_date->month),
            'weekdays' => $this->spread($held, 7, fn (Event $event) => $event->event_date->dayOfWeekIso),
            'requests' => $this->requests($inYear(Booking::query())->get()),
            ...$this->preparation($inYear(Event::with([Event::READINESS_TASKS, 'venue:id,name']))
                ->where('needs_preparation', true)
                ->where('status', '!=', 'cancelled')
                ->get()),
        ]);
    }

    /**
     * Every event on the schedule: how many are upcoming, ongoing, completed or
     * cancelled (these add up to the total), and how many were moved or are for
     * an outside organizer.
     */
    private function schedule(Collection $events): array
    {
        $status = ['upcoming' => 0, 'ongoing' => 0, 'completed' => 0, 'cancelled' => 0];
        foreach ($events as $event) {
            $status[$event->lifecycle]++;
        }

        return [
            'total' => $events->count(),
            'status' => $status,
            'rescheduled' => $events->whereNotNull('original_date')->count(),
            'external' => $events->where('event_type', 'external')->count(),
        ];
    }

    /**
     * Every venue, the most used first, and which departments booked it. The
     * ones nobody used are last.
     *
     * @param  array<int, int[]>  $of  event id => its departments' ids
     */
    private function venues(Collection $events, array $of): Collection
    {
        $years = $this->perYear($events, fn (Event $event) => array_filter([$event->venue_id]));
        $departments = Department::all();

        return $this->ranked(Venue::all(['id', 'name'])->map(function (Venue $venue) use ($events, $of, $years, $departments) {
            // 0 is for events without a department on the list.
            $here = $this->perYear($events->where('venue_id', $venue->id), fn (Event $event) => $of[$event->id] ?: [0]);
            $rows = $this->ranked($this->departmentRows($departments->whereIn('id', array_keys($here)), $here));
            if (isset($here[0])) {
                $rows->push(['name' => 'Not on the department list, or no department', 'label' => 'Others', ...$this->counts($here, 0)]);
            }

            return ['name' => $venue->name, ...$this->counts($years, $venue->id), 'departments' => $rows];
        }));
    }

    /**
     * Every department, the one that books the most first, and what was typed
     * for the events that don't match any of them.
     *
     * @param  array<int, int[]>  $of  event id => its departments' ids
     */
    private function departments(Collection $events, array $of): array
    {
        $years = $this->perYear($events, fn (Event $event) => $of[$event->id]);
        [$blank, $unlisted] = $events->filter(fn (Event $event) => ! $of[$event->id])->partition(fn (Event $event) => blank($event->department));

        return [
            'list' => $this->ranked($this->departmentRows(
                Department::all()->filter(fn (Department $department) => $department->is_active || isset($years[$department->id])), $years)),
            'unlisted' => [
                'events' => $unlisted->count(),
                'names' => $unlisted->countBy('department')->map(fn (int $events, string $name) => ['name' => $name, 'events' => $events])
                    ->sortBy([['events', 'desc'], ['name', 'asc']])->values(),
            ],
            'blank' => $blank->count(),
        ];
    }

    private function departmentRows(Collection $departments, array $years): Collection
    {
        return $departments->map(fn (Department $department) => ['name' => $department->name, 'label' => $department->label(), ...$this->counts($years, $department->id)]);
    }

    // [id => [2026 => 108, 2027 => 14]], for whatever an event belongs to.
    private function perYear(Collection $events, callable $idsOf): array
    {
        $years = [];
        foreach ($events->sortBy('event_date') as $event) {
            foreach ($idsOf($event) as $id) {
                $years[$id][$event->event_date->year] = ($years[$id][$event->event_date->year] ?? 0) + 1;
            }
        }

        return $years;
    }

    private function counts(array $years, int $id): array
    {
        return ['total' => array_sum($years[$id] ?? []), 'years' => (object) ($years[$id] ?? [])];
    }

    private function ranked(Collection $rows): Collection
    {
        return $rows->sortBy([['total', 'desc'], ['name', 'asc']])->values();
    }

    // How many events fall on each month or weekday, from the first one.
    private function spread(Collection $events, int $size, callable $of): array
    {
        $counts = $events->countBy($of);

        return array_map(fn (int $i) => $counts[$i] ?? 0, range(1, $size));
    }

    // What departments asked for online, by the date they asked for.
    private function requests(Collection $bookings): array
    {
        // Still counted as approved when it was cancelled later.
        $answered = $bookings->whereNotNull('answered_at');
        $declined = $answered->where('status', 'declined')->count();

        return [
            'total' => $bookings->count(),
            'approved' => $answered->count() - $declined,
            'declined' => $declined,
            'waiting' => $bookings->where('status', 'pencil')->count(),
            'waitlisted' => $bookings->where('status', 'waitlisted')->count(),
            'answer_minutes' => $answered->isEmpty() ? null
                : (int) round($answered->avg(fn (Booking $booking) => $booking->created_at->diffInMinutes($booking->answered_at))),
        ];
    }

    // Readiness only covers events the office prepares; schedule-only and cancelled events are left out.
    private function preparation($events): array
    {
        $totalTasks = $events->sum(fn ($e) => $e->tasks->count());
        $tasksDone = $events->sum(fn ($e) => $e->tasks->where('status', 'done')->count());

        // Members with at least one task on these events.
        $activeMembers = User::where('is_active', true)
            ->whereIn('id', $events->flatMap->tasks->pluck('assigned_to')->filter()->unique())
            ->count();

        $distribution = ['green' => 0, 'yellow' => 0, 'red' => 0, 'completed' => 0];
        foreach ($events as $event) {
            $key = $event->readiness;
            $distribution[$key] = ($distribution[$key] ?? 0) + 1;
        }

        $urgencyRank = ['red' => 0, 'yellow' => 1, 'green' => 2];

        $topUrgent = $events
            ->where('status', 'upcoming')
            ->sortBy([
                fn ($a, $b) => $urgencyRank[$a->readiness] <=> $urgencyRank[$b->readiness],
                fn ($a, $b) => $a->event_date <=> $b->event_date,
            ])
            ->take(5)
            ->values()
            ->map(fn (Event $e) => [
                'id' => $e->id,
                'name' => $e->name,
                'event_date' => $e->event_date->toDateString(),
                'event_time' => $e->event_time,
                'location' => $e->location,
                'status' => $e->status,
                'ongoing' => $e->ongoing,
                'needs_preparation' => $e->needs_preparation,
                'readiness' => $e->readiness,
                'task_summary' => [
                    'total' => $e->tasks->count(),
                    'done' => $e->tasks->where('status', 'done')->count(),
                ],
            ]);

        return [
            'stats' => [
                'totalEvents' => $events->count(),
                'totalTasks' => $totalTasks,
                'tasksDone' => $tasksDone,
                'tasksDonePercent' => $totalTasks > 0 ? round(($tasksDone / $totalTasks) * 100) : 0,
                'activeMembers' => $activeMembers,
            ],
            'distribution' => $distribution,
            'topUrgent' => $topUrgent,
        ];
    }
}
