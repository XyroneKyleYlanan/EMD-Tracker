<?php

namespace App\Ai\Tools;

use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use App\Services\Bookings;
use App\Services\VenueSlots;
use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;

/**
 * Checks a booking and shows it as a card. It never saves: the person presses
 * the button, and the server checks everything again.
 */
class PrepareBooking extends Lookup
{
    /**
     * @param  Closure(?array): mixed  $show  gets the card, or null to take it away
     * @param  string  $said  everything the person typed in this chat
     */
    public function __construct(User $user, private Closure $show, private string $said)
    {
        parent::__construct($user);
    }

    public function description(): string
    {
        return 'Checks if a booking is possible and shows it as a card with a button. It doesn\'t send or save it.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('What the event is called, in the person\'s own words. If they haven\'t said it, don\'t use this yet: ask for the name first.')->required(),
            'venue' => $schema->string()->description('A venue\'s name, from the list of venues.')->required(),
            'room' => $schema->string()->description('A room or part of the venue, only if the person named one.'),
            'date' => $schema->string()->description('The day, or the first of several, YYYY-MM-DD.')->required(),
            'end_date' => $schema->string()->description('The last day, YYYY-MM-DD, only for several days.'),
            'start' => $schema->string()->description('Start time, 24-hour HH:MM.')->required(),
            'end' => $schema->string()->description('End time, 24-hour HH:MM.')->required(),
            ...($this->user->isDepartment() ? [
                'waitlist' => $schema->boolean()->description('true only when the time is taken and the person wants to wait in line for it.'),
            ] : []),
        ];
    }

    public function handle(Request $request): string
    {
        // A card from an earlier try must not stay under an answer that says no.
        ($this->show)(null);

        $venue = null;
        if (is_string($request['venue'] ?? null) && $request->filled('venue') && ! $venue = $this->venue($request['venue'])) {
            return $this->noVenue($request['venue']);
        }
        $text = fn (string $key) => $request->filled($key) ? $request[$key] : null;
        $slot = [
            'name' => $text('name'),
            'venue_id' => $venue?->id,
            'venue_details' => $text('room'),
            'event_date' => $text('date'),
            'end_date' => $text('end_date') === $text('date') ? null : $text('end_date'),
            'event_time' => $text('start'),
            'end_time' => $text('end'),
        ];
        Validator::validate($slot, ['name' => ['required', 'string', 'max:255'], ...Bookings::slotRules($slot)], ['name.required' => 'Ask for the event\'s name.', ...Bookings::MESSAGES]);
        try {
            Bookings::refusePast($slot);
        } catch (ValidationException $past) {
            return $past->getMessage().$this->rightYear($slot['event_date']);
        }
        if (! $this->wasSaid($slot['name'], $venue)) {
            return 'No card: the person never said that name. Ask what the event is called. If they did say it, use exactly what they typed.';
        }

        try {
            $taken = $this->user->isDepartment()
                ? Bookings::tryOut($this->user, $slot)
                : VenueSlots::conflicts(new Event([...$slot, 'status' => 'upcoming']));
        } catch (HttpResponseException $refused) {
            return $refused->getResponse()->getData()->message;
        }
        $waits = $taken->isNotEmpty();
        if ($waits && ! ($this->user->isDepartment() && $request->boolean('waitlist'))) {
            return "Not free, so there is no card. Taken by:\n{$this->lines($taken)}\nOffer a free time close to it"
                .($this->user->isDepartment() ? ', or a place on the waitlist.' : '.');
        }

        $event = (new Event($slot))->setRelation('venue', $venue);
        ($this->show)([
            'type' => $this->user->isDepartment() ? 'booking' : 'event',
            'waitlist' => $waits,
            'name' => $slot['name'],
            'location' => $event->location,
            ...collect($slot)->except('name'),
        ]);
        $button = match (true) {
            ! $this->user->isDepartment() => 'Open the form',
            $waits => 'Join the waitlist',
            default => 'Send booking',
        };

        return ($waits ? "The time is taken by:\n{$this->lines($taken)}\n" : "It's free. ")
            ."A card now shows: {$this->days($event)}, {$this->hours($slot['event_time'], $slot['end_time'])}, {$event->location}. Nothing is sent yet. Ask them to check it below your answer and press \"{$button}\".";
    }

    /**
     * Whether the event's name comes from the person and isn't made up by the
     * AI: they typed all of it, or a word of it that isn't just the venue,
     * their department or a word like "event".
     */
    private function wasSaid(string $name, ?Venue $venue): bool
    {
        $words = fn (?string $text) => preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $text), -1, PREG_SPLIT_NO_EMPTY);
        $said = $words($this->said);
        $department = $this->user->department;
        $plain = $words("the a an of for and in at on by our event events booking book name venue {$venue?->name} {$department?->name} {$department?->short_name}");

        return str_contains(implode(' ', $said), implode(' ', $words($name)))
            || array_intersect(array_diff($words($name), $plain), $said) !== [];
    }

    private function lines(Collection $taken): string
    {
        return $taken->map(fn (Event $slot) => $this->line($slot))->join("\n");
    }
}
