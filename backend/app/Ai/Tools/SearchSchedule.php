<?php

namespace App\Ai\Tools;

use App\Models\Booking;
use App\Models\Event;
use App\Services\VenueClashes;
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

    private const READINESS = ['green' => 'On Track', 'yellow' => 'At Risk', 'red' => 'Critical'];

    public function description(): string
    {
        return 'Finds events and pencil bookings on the schedule, and says how many there are. A long list also comes with the totals by venue, department and month. Use it for "is there an event...", "when is...", "what is on...", "how many events..." and "which venue or department has the most...". Every setting is optional.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'words' => $schema->string()->description('Words from the event\'s name, a department\'s short name such as "CAS", or a status such as "cancelled" or "Critical". Leave out to get everything in the dates.'),
            'venue' => $schema->string()->description('A venue\'s name, from the list of venues.'),
            'from' => $schema->string()->description('First day, YYYY-MM-DD. Leave out both dates to search from today on, or to find an event by its name on any date.'),
            'to' => $schema->string()->description('Last day, YYYY-MM-DD.'),
        ];
    }

    public function handle(Request $request): string
    {
        $request->validate(['words' => ['nullable', 'string'], 'venue' => ['nullable', 'string'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $venue = null;
        if ($request->filled('venue') && ! $venue = $this->venue($request['venue'])) {
            return $this->noVenue($request['venue']);
        }

        $words = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) ($request['words'] ?? '')), -1, PREG_SPLIT_NO_EMPTY))->unique()->diff(self::SMALL);
        $anyDate = ! $request->filled('from') && ! $request->filled('to');
        // A name can be from any year, so without dates it's looked for everywhere.
        $everywhere = $anyDate && $words->isNotEmpty();
        $to = $request->filled('to') ? Carbon::parse($request['to']) : Carbon::create(2100);
        $from = $request->filled('from') ? Carbon::parse($request['from']) : ($everywhere ? Carbon::create(2000) : today()->min($to));

        [$found, $close] = $this->matching($this->between($from, $to, $venue?->id), $words);
        if ($found->isEmpty()) {
            $next = $words->isEmpty() && $request->filled('to') && $to->gte(today())
                ? $this->between($to->copy()->addDay(), Carbon::create(2100), $venue?->id)->first()
                : null;

            return 'Nothing found.'.($next ? " The next one after that:\n{$this->lines(collect([$next]))[0]}" : '');
        }
        [$ahead, $past] = $everywhere
            ? $found->partition(fn (Event $slot) => ($slot->end_date ?? $slot->event_date)->gte(today()))
            : [$found, collect()];

        return implode("\n", array_filter([
            $close ? 'No event has all of those words. The closest:' : null,
            $ahead->isEmpty() ? 'Nothing from today on. Earlier ones, the latest first:' : "{$ahead->count()} found:",
            ...$this->lines($ahead->isEmpty() ? $past->reverse() : $ahead),
            $ahead->isNotEmpty() && $past->isNotEmpty() ? "Also {$past->count()} earlier. Search with dates to see them." : null,
        ]));
    }

    private function between(Carbon $from, Carbon $to, ?int $venueId): Collection
    {
        $range = new Event(['event_date' => $from, 'end_date' => $to]);
        $in = fn ($query) => $query->when($venueId, fn ($q) => $q->where('venue_id', $venueId))->tap(fn ($q) => VenueClashes::sameDays($q, $range))->get();

        return $in(Event::with(['venue', Event::READINESS_TASKS]))
            ->concat($in(Booking::with(['department', 'venue'])->status('pencil'))->map->asEvent())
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
            $this->totals('venue', $slots, fn (Event $slot) => $slot->venue?->name ?? 'no venue yet'),
            $this->totals('department', $slots, fn (Event $slot) => $slot->department ?: 'no department'),
            $this->totals('month', $slots->sortBy('event_date'), fn (Event $slot) => $slot->event_date->format('M Y'), ranked: false),
        ];
    }

    // "All 45 by venue: University Hall 30; Gymnasium 15". Counted here, because an AI miscounts.
    private function totals(string $by, Collection $slots, callable $of, bool $ranked = true): string
    {
        $counts = $slots->countBy($of);
        $shown = $ranked ? $counts->sortDesc()->take(self::TOP) : $counts->take(24);
        $left = $counts->count() - $shown->count();

        return "All {$slots->count()} by {$by}: ".$shown->map(fn (int $count, string $name) => "{$name} {$count}")->join('; ')
            .($left > 0 ? "; and {$left} more" : '');
    }

    private function notes(Event $slot): array
    {
        if (! $slot->exists) {
            return ['pencil booked, waiting for the EMD\'s approval'];
        }

        // The rest is only on the EMD's own pages.
        return array_filter([
            $slot->lifecycle,
            ...($this->user->isDepartment() ? [] : [
                isset(self::READINESS[$slot->readiness]) ? 'readiness: '.self::READINESS[$slot->readiness].($slot->readiness_reason ? " ({$slot->readiness_reason})" : '') : null,
                $slot->original_date ? "moved from {$this->day($slot->original_date)}" : null,
                $slot->event_type === 'external' ? 'external' : null,
            ]),
        ]);
    }
}
