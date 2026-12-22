<?php

namespace App\Ai\Tools;

use App\Models\Event;
use App\Models\Venue;
use App\Services\VenueClashes;
use App\Services\VenueSlots;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Ai\Tools\Request;

/**
 * The free hours are worked out here, with the same overlap rule as booking.
 * The AI only puts them into a sentence.
 */
class FindFreeTimes extends Lookup
{
    private const MOST_DAYS = 62;

    private const MIDNIGHT = 24 * 60;

    public function description(): string
    {
        return 'Finds which days and hours are free, at one venue or at all of them. Use it for "what days are available this month", "is ... free on ..." and "which venues are free on ...".';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'venue' => $schema->string()->description('A venue\'s name, from the list of venues. Leave out to check all venues.'),
            'room' => $schema->string()->description('A room or part of the venue, only if the person named one.'),
            'from' => $schema->string()->description('First day, YYYY-MM-DD.')->required(),
            'to' => $schema->string()->description('Last day, YYYY-MM-DD. Leave out for one day. At most two months.'),
            'start' => $schema->string()->description('Only if the person gave hours: start time, 24-hour HH:MM.'),
            'end' => $schema->string()->description('Only if the person gave hours: end time, 24-hour HH:MM.'),
        ];
    }

    public function handle(Request $request): string
    {
        $request->validate([
            'venue' => ['nullable', 'string'], 'room' => ['nullable', 'string'],
            'from' => ['required', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'start' => ['nullable', 'required_with:end', 'date_format:H:i'], 'end' => ['nullable', 'required_with:start', 'date_format:H:i'],
        ]);
        $venue = null;
        if ($request->filled('venue') && ! $venue = $this->venue($request['venue'])) {
            return $this->noVenue($request['venue']);
        }
        $from = Carbon::parse($request['from'])->max(today());
        $to = $request->filled('to') ? Carbon::parse($request['to']) : Carbon::parse($request['from']);
        if ($to->lt($from)) {
            return 'Those days have already passed.'.$this->rightYear($request['from']);
        }
        $last = $from->copy()->addDays(self::MOST_DAYS - 1)->min($to);

        $held = VenueSlots::held($from, $last, $venue?->id)->whereNotNull('venue_id')->sortBy('event_time');
        $room = $request['room'] ?? null;
        $hours = $request->filled('start') ? [$request['start'], $request['end']] : null;
        $days = collect($from->daysUntil($last)->toArray())->map(fn ($day) => Carbon::instance($day));
        $taken = fn (Carbon $day) => $held->filter(fn (Event $slot) => VenueClashes::between(new Event([
            'venue_id' => $slot->venue_id, 'venue_details' => $room, 'status' => 'upcoming',
            'event_date' => $day, 'event_time' => $hours[0] ?? null, 'end_time' => $hours[1] ?? null,
        ]), $slot))->values();

        return implode("\n", array_filter([
            $venue ? trim("{$venue->name} {$room}").':' : null,
            ...($venue ? $this->oneVenue($days, $taken, $hours) : $this->allVenues($days, $taken, $hours)),
            $last->lt($to) ? 'Only the first '.self::MOST_DAYS." days were checked, until {$this->day($last)}." : null,
        ]));
    }

    private function oneVenue(Collection $days, callable $taken, ?array $hours): array
    {
        $free = [];
        $lines = [];
        foreach ($days as $day) {
            $slots = $taken($day);
            $why = $slots->isEmpty() ? '' : ' (taken: '.$slots->map(fn (Event $slot) => "{$this->hours($slot->event_time, $slot->end_time)} {$this->short($slot)}")->join('; ').')';
            if ($hours) {
                $passed = Event::startsAt($day, $hours[0])->isPast();
                $slots->isEmpty() && ! $passed
                    ? $free[] = $day
                    : $lines[] = "{$this->day($day)}: ".($passed ? 'that time has already passed' : 'not free at that time').$why;

                continue;
            }
            $gaps = $this->gaps($slots, $day->isToday() ? now()->hour * 60 + now()->minute : 0);
            $gaps === ['all day']
                ? $free[] = $day
                : $lines[] = "{$this->day($day)}: ".($gaps ? 'free '.implode('; ', $gaps) : 'not free').$why;
        }

        return [$free ? ($hours ? 'Free at that time: ' : 'Free all day: ').$this->ranges($free) : null, ...$lines];
    }

    private function allVenues(Collection $days, callable $taken, ?array $hours): array
    {
        $empty = [];
        $lines = [];
        foreach ($days as $day) {
            $slots = $taken($day);
            $slots->isEmpty()
                ? $empty[] = $day
                : $lines[] = "{$this->day($day)} | taken: ".$slots->map(fn (Event $slot) => "{$slot->location} {$this->hours($slot->event_time, $slot->end_time)}")->join('; ');
        }
        $when = $hours ? 'at that time' : 'all day';

        return [
            $empty ? 'Nothing is booked at any venue'.($hours ? ' at that time' : '').': '.$this->ranges($empty) : null,
            ...$lines,
            $days->count() === 1
                ? "Free {$when}: ".Venue::whereNotIn('id', $taken($days[0])->pluck('venue_id'))->orderBy('name')->pluck('name')->join('; ')
                : "Every venue that isn't listed as taken on a day is free {$when}.",
        ];
    }

    /**
     * Days in a row become one range: "Fri, Jan 8, 2027 to Thu, Jan 21, 2027".
     *
     * @param  Carbon[]  $days
     */
    private function ranges(array $days): string
    {
        return collect($days)
            ->chunkWhile(fn (Carbon $day, int $i, Collection $row) => $row->last()->copy()->addDay()->isSameDay($day))
            ->map(fn (Collection $row) => $this->day($row->first()).($row->count() > 1 ? " to {$this->day($row->last())}" : ''))
            ->join('; ');
    }

    // Who or what holds it, and in which room.
    private function short(Event $slot): string
    {
        return (VenueSlots::nameFor($this->user, $slot) ?? $slot->name).($slot->venue_details ? ", {$slot->venue_details}" : '');
    }

    /**
     * The hours nothing holds, in words. $from is where the day starts.
     *
     * @return string[]
     */
    private function gaps(Collection $slots, int $from): array
    {
        $free = [];
        foreach ([...$slots->map(VenueClashes::hours(...))->sort()->values(), [self::MIDNIGHT, self::MIDNIGHT]] as [$start, $end]) {
            if ($start > $from) {
                $free[] = [$from, $start];
            }
            $from = max($from, $end);
        }
        $time = fn (int $minutes) => today()->addMinutes($minutes)->format('g:i A');

        return array_map(fn (array $gap) => match (true) {
            $gap === [0, self::MIDNIGHT] => 'all day',
            $gap[0] === 0 => "before {$time($gap[1])}",
            $gap[1] === self::MIDNIGHT => "after {$time($gap[0])}",
            default => "{$time($gap[0])} – {$time($gap[1])}",
        }, $free);
    }
}
