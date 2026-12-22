<?php

namespace App\Ai\Tools;

use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use App\Services\VenueClashes;
use App\Services\VenueSlots;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Laravel\Ai\Contracts\Tool;

/**
 * Something the assistant can look up, always as the person who asked: it
 * returns only what their own pages show. The results are plain text, because
 * they're read by the AI.
 */
abstract class Lookup implements Tool
{
    public function __construct(protected User $user) {}

    // "Fri, Jan 15, 2027"
    protected function day(CarbonInterface $day): string
    {
        return $day->format('D, M j, Y');
    }

    protected function days(Event $slot): string
    {
        return $this->day($slot->event_date).($slot->end_date && ! $slot->end_date->isSameDay($slot->event_date) ? " to {$this->day($slot->end_date)}" : '');
    }

    // "8:00 AM – 12:00 PM"
    protected function hours(?string $from, ?string $to): string
    {
        $time = fn (string $time) => Carbon::parse($time)->format('g:i A');

        return match (true) {
            ! $from => 'all day',
            ! $to => "from {$time($from)}",
            default => "{$time($from)} – {$time($to)}",
        };
    }

    // What it's called for this person, and whose it is.
    protected function title(Event $slot): string
    {
        $name = VenueSlots::nameFor($this->user, $slot);

        return $name === null ? $slot->name : $name.($slot->department ? " ({$slot->department})" : '');
    }

    protected function line(Event $slot, string ...$more): string
    {
        return implode(' | ', [$this->days($slot), $this->hours($slot->event_time, $slot->end_time), $slot->location ?? 'no venue yet', $this->title($slot), ...$more]);
    }

    // The venue with this name, or the only one it could mean. A name with commas is
    // several places at once, so only its full name picks it.
    protected function venue(string $name): ?Venue
    {
        $name = VenueClashes::room($name);
        $venues = Venue::orderBy('name')->get();
        $close = $venues->filter(fn (Venue $venue) => ! str_contains($venue->name, ',') && str_contains(VenueClashes::room($venue->name), $name));

        return $venues->first(fn (Venue $venue) => VenueClashes::room($venue->name) === $name)
            ?? ($close->count() === 1 ? $close->first() : null);
    }

    // The AI sometimes takes the year that's over: this gives it the right one to try.
    protected function rightYear(string $day): string
    {
        $next = Carbon::parse($day)->addYear();

        return Carbon::parse($day)->lt(today()) && $next->gte(today())
            ? " If they didn't say the year, try again with {$next->toDateString()}."
            : '';
    }

    protected function noVenue(string $name): string
    {
        return "There is no venue called \"{$name}\". The venues are: ".Venue::orderBy('name')->pluck('name')->join('; ').'. If one is clearly meant, use it. If not, ask which one. A name with commas is several places together: say so and ask before using it.';
    }
}
