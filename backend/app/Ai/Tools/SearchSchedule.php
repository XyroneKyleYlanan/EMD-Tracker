<?php

namespace App\Ai\Tools;

use App\Models\Booking;
use App\Models\Department;
use App\Models\Event;
use App\Services\DepartmentNames;
use App\Services\VenueClashes;
use App\Services\VenueSlots;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Ai\Tools\Request;

class SearchSchedule extends Lookup
{
    private const MOST = 40;

    private const TOP = 10;

    // Words that say nothing about which event it is.
    private const SMALL = ['the', 'of', 'and', 'in', 'at', 'on', 'for', 'by', 'event', 'events', 'ang', 'ng', 'sa'];

    // Bookings that never became events, so the schedule can't say if there are any.
    private const NOT_HERE = ['declined', 'decline', 'rejected', 'expired'];

    private const READINESS = ['green' => 'On Track', 'yellow' => 'At Risk', 'red' => 'Critical'];

    // The events that overlap another one, by id.
    private array $clashes = [];

    public function description(): string
    {
        return 'Finds events and pencil bookings on the schedule, and says how many there are. A long list also comes with the totals by venue, department and month. Use it for "is there an event...", "when is...", "what is on...", "what needs attention", "how many events..." and "which venue or department has the most...". Every setting is optional.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'words' => $schema->string()->description('Words from the event\'s name, or a status such as "cancelled", "Critical", "needs attention" (every event that is At Risk or Critical) or "overlapping" (two events at the same venue and time). Leave out to get everything in the dates.'),
            'department' => $schema->string()->description('A department\'s short name, from the list of departments, for the events of that department.'),
            'venue' => $schema->string()->description('A venue\'s name, from the list of venues.'),
            'from' => $schema->string()->description('First day, YYYY-MM-DD. Leave out both dates to search from today on, or to find an event by its name or department on any date.'),
            'to' => $schema->string()->description('Last day, YYYY-MM-DD.'),
            'totals' => $schema->boolean()->description('True to count: for "how many events..." and "which venue or department has the most...". Without dates it counts all years, like the Analytics page. If the person names a year or a month, always give its first and last day too.'),
        ];
    }

    public function handle(Request $request): string
    {
        $request->validate(['words' => ['nullable', 'string'], 'department' => ['nullable', 'string'], 'venue' => ['nullable', 'string'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $venue = null;
        if ($request->filled('venue') && ! $venue = $this->venue($request['venue'])) {
            return $this->noVenue($request['venue']);
        }
        // Found the way Analytics does it, so both give the same numbers.
        $names = new DepartmentNames;
        $department = $request->filled('department') ? $names->of(new Event(['department' => $request['department']])) : null;
        if ($department === []) {
            return "There is no department called \"{$request['department']}\". Use a short name from the list of departments, or search for it with words.";
        }
        $between = fn (Carbon $from, Carbon $to) => $this->between($from, $to, $venue?->id)
            ->when($department, fn (Collection $slots) => $slots->filter(fn (Event $slot) => array_intersect($department, $names->of($slot)))->values());

        $words = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) ($request['words'] ?? '')), -1, PREG_SPLIT_NO_EMPTY))->unique()->diff(self::SMALL);
        // "2026" alone means that year, not the events with 2026 in their name.
        if ($words->count() === 1 && preg_match('/^20\d\d$/', $words->first())) {
            $year = $words->pop();
            if (! $request->filled('from') && ! $request->filled('to')) {
                $request = new Request([...$request->all(), 'from' => "{$year}-01-01", 'to' => "{$year}-12-31"]);
            }
        }
        $totals = $request->boolean('totals');
        $anyDate = ! $request->filled('from') && ! $request->filled('to');
        // A name can be from any year, so without dates it's looked for everywhere.
        $everywhere = $anyDate && ($words->isNotEmpty() || $department);
        $to = $request->filled('to') ? Carbon::parse($request['to']) : Carbon::create(2100);
        $from = $request->filled('from') ? Carbon::parse($request['from']) : ($everywhere || $totals ? Carbon::create(2000) : today()->min($to));

        [$found, $close] = $this->matching($between($from, $to), $words);
        if (($close || $found->isEmpty()) && $words->intersect(self::NOT_HERE)->isNotEmpty()) {
            return 'Declined and expired bookings are not on the schedule, so this can\'t say if there are any. Don\'t say there are none. '
                .($this->user->isDepartment()
                    ? 'They are on their Home page, under "Earlier".'
                    : 'They are on the Bookings page, under "Answered". The Analytics page shows how many of a year\'s answered bookings were approved.');
        }
        // Said here, because an AI forgets which dates it searched, and guesses the day of the week.
        $when = match (true) {
            $anyDate => $totals ? 'in all years' : 'from today on',
            $request->filled('to') => "from {$this->day($from)} to {$this->day($to)}",
            default => "from {$this->day($from)} on",
        };
        if ($found->isEmpty()) {
            $next = $words->isEmpty() && $request->filled('to') && $to->gte(today())
                ? $between($to->copy()->addDay(), Carbon::create(2100))->first()
                : null;

            return 'Nothing found'.($anyDate ? '' : " {$when}").'.'.($next ? " The next one after that:\n{$this->lines(collect([$next]))[0]}" : '');
        }
        $closest = $close ? 'No event has all of those words. The closest:' : null;
        if ($totals) {
            return implode("\n", array_filter([$closest, "{$found->count()} found {$when}{$this->unsure($found)}.", ...$this->totals($found)]));
        }
        [$ahead, $past] = $everywhere
            ? $found->partition(fn (Event $slot) => ($slot->end_date ?? $slot->event_date)->gte(today()))
            : [$found, collect()];

        return implode("\n", array_filter([
            $closest,
            $ahead->isEmpty() ? "Nothing from today on. {$past->count()} earlier{$this->unsure($past)}, the latest first:" : "{$ahead->count()} found {$when}{$this->unsure($ahead)}:",
            ...$this->lines($ahead->isEmpty() ? $past->reverse() : $ahead),
            $ahead->isNotEmpty() && $past->isNotEmpty() ? "Also {$past->count()} earlier, so {$found->count()} in all years ({$this->confirmed($found)->count()} confirmed). Search with dates to see them." : null,
        ]));
    }

    private function between(Carbon $from, Carbon $to, ?int $venueId): Collection
    {
        $range = new Event(['event_date' => $from, 'end_date' => $to]);
        $in = fn ($query) => $query->when($venueId, fn ($q) => $q->where('venue_id', $venueId))->tap(fn ($q) => VenueClashes::sameDays($q, $range))->get();

        $events = $in(Event::with(['venue', Event::READINESS_TASKS]));
        $this->clashes = VenueClashes::within($events);

        return $events->concat($in(Booking::with(['department', 'venue'])->status('pencil'))->map->asEvent())
            ->sortBy(fn (Event $slot) => "{$slot->event_date->toDateString()} {$slot->event_time}")->values();
    }

    /**
     * The events that have the most of the words. Only what this person may see
     * is searched, so a hidden name can't be found by guessing it.
     *
     * @return array{0: Collection<int, Event>, 1: bool} the events, and whether some words are missing
     */
    private function matching(Collection $slots, Collection $words): array
    {
        if ($words->isEmpty()) {
            return [$slots, false];
        }
        $score = function (Event $slot) use ($words) {
            $text = mb_strtolower(implode(' ', [$this->title($slot), $slot->location, ...$this->notes($slot)]));

            $whole = preg_split('/[^\p{L}\p{N}]+/u', $text);

            // A short word such as "CAS" or "IS" is also inside many others.
            return $words->filter(fn (string $word) => mb_strlen($word) > 3 ? str_contains($text, $word) : in_array($word, $whole, true))->count();
        };
        $scored = $slots->map(fn (Event $slot) => [$score($slot), $slot]);
        $best = $scored->max(0) ?: 0;

        return [$best ? $scored->where(0, $best)->pluck(1) : collect(), $best < $words->count()];
    }

    private function lines(Collection $slots): array
    {
        $lines = $slots->take(self::MOST)->map(fn (Event $slot) => $this->line($slot, ...$this->notes($slot)))->all();
        $more = $slots->count() - self::MOST;
        if ($more <= 0) {
            return $lines;
        }
        $pencil = $slots->reject(fn (Event $slot) => $slot->exists)->count();

        return [
            ...$lines,
            "And {$more} more. Say how many there are, and offer to narrow it down.",
            ...($pencil ? ["Of these {$slots->count()}, only pencil booked and not approved yet: {$pencil}."] : []),
            ...$this->totals($slots),
        ];
    }

    /**
     * The same counts as the Analytics page: without cancelled events and
     * pencil bookings, and with every spelling of a department together.
     */
    private function totals(Collection $slots): array
    {
        $held = $this->confirmed($slots);
        if ($held->isEmpty()) {
            return ['None of them are confirmed.'];
        }
        $names = new DepartmentNames;
        $labels = Department::all()->mapWithKeys(fn (Department $department) => [$department->id => $department->label()]);
        $which = $held->count() === $slots->count() ? "All {$held->count()}" : "The {$held->count()} confirmed ones (not cancelled, not only pencil booked)";

        $years = $held->countBy(fn (Event $slot) => $slot->event_date->format('Y'))->sortKeys();

        return array_filter([
            "{$which}, by venue: ".$this->ranked($held->countBy(fn (Event $slot) => $slot->venue?->name ?? 'no venue yet')),
            "{$which}, by department: ".$this->ranked($held->flatMap(fn (Event $slot) => ($ids = $names->of($slot))
                ? array_map(fn (int $id) => $labels[$id], $ids)
                : [$slot->department ?: 'no department'])->countBy()),
            "{$which}, by year: ".$this->listed($years),
            "{$which}, by month: ".$this->listed($held->sortBy('event_date')->countBy(fn (Event $slot) => $slot->event_date->format('M Y'))->take(24)),
            $years->count() > 1 ? "{$which}, by month with all years together: ".$this->listed($held->sortBy('event_date')->countBy(fn (Event $slot) => $slot->event_date->format('F'))->sortDesc()) : null,
            "{$which}, by day of the week they start: ".$this->listed($held->sortBy('event_date')->countBy(fn (Event $slot) => $slot->event_date->format('l'))->sortDesc()),
        ]);
    }

    private function confirmed(Collection $slots): Collection
    {
        return $slots->filter(fn (Event $slot) => $slot->exists && $slot->status !== 'cancelled');
    }

    // Without this, a count is higher than the one on the Analytics page and nobody knows why.
    private function unsure(Collection $slots): string
    {
        $others = $slots->count() - $this->confirmed($slots)->count();

        return $others ? " ({$others} of them cancelled or only pencil booked)" : '';
    }

    // Counted here, because an AI miscounts.
    private function ranked(Collection $counts): string
    {
        $left = $counts->count() - self::TOP;

        return $this->listed($counts->sortDesc()->take(self::TOP)).($left > 0 ? "; and {$left} more" : '');
    }

    // "University Hall 30; Gymnasium 15"
    private function listed(Collection $counts): string
    {
        return $counts->map(fn (int $count, string $name) => "{$name} {$count}")->join('; ');
    }

    private function notes(Event $slot): array
    {
        if (! $slot->exists) {
            return array_filter([
                'pencil booked, waiting for the EMD\'s approval',
                // Said outright, or the AI makes up a name for it.
                VenueSlots::nameFor($this->user, $slot) === null ? 'what it is for is private: say so, and never make up a name' : null,
            ]);
        }

        // The rest is only on the EMD's own pages.
        return array_filter([
            $slot->lifecycle,
            ...($this->user->isDepartment() ? [] : [
                isset(self::READINESS[$slot->readiness]) ? 'readiness: '.self::READINESS[$slot->readiness].($slot->readiness_reason ? " ({$slot->readiness_reason})" : '') : null,
                // The words on Home, so asking for them finds the same events.
                in_array($slot->readiness, ['yellow', 'red'], true) ? 'needs attention' : null,
                $slot->original_date ? "moved from {$this->day($slot->original_date)}" : null,
                $slot->event_type === 'external' ? 'external' : null,
                // Like the badge on the Schedule page: past ones can't be fixed.
                $slot->status === 'upcoming' && isset($this->clashes[$slot->id]) ? 'overlapping' : null,
            ]),
        ]);
    }
}
