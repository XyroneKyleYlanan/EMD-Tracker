<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use App\Services\VenueSlots;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Two bookings can never hold the same venue and time. What counts as an
 * overlap is tested in VenueClashTest; this is about refusing it everywhere.
 */
class VenueSlotsTest extends TestCase
{
    use RefreshDatabase;

    private Venue $hall;

    private Event $seminar;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hall = Venue::create(['name' => 'University Hall']);
        $this->date = today()->addDays(5)->toDateString();
        $this->seminar = $this->event(['name' => 'CAS Seminar']);
        Sanctum::actingAs(User::factory()->admin()->create());
    }

    private function event(array $attributes = []): Event
    {
        return Event::factory()->scheduleOnly()->create([
            'venue_id' => $this->hall->id, 'venue_details' => null,
            'event_date' => $this->date, 'event_time' => '08:00', 'end_time' => '12:00', ...$attributes,
        ]);
    }

    private function add(array $attributes = []): TestResponse
    {
        return $this->postJson('/api/events', [
            'name' => 'Choir Rehearsal', 'venue_id' => $this->hall->id,
            'event_date' => $this->date, 'event_time' => '10:00', 'end_time' => '11:00', ...$attributes,
        ]);
    }

    public function test_an_overlapping_event_is_not_saved(): void
    {
        $this->add()->assertStatus(422)
            ->assertJsonPath('errors.venue_id.0', 'University Hall is already booked at that time: CAS Seminar.')
            ->assertJsonPath('conflicts.0.name', 'CAS Seminar');
        $this->assertSame(1, Event::count());

        $this->add(['event_time' => '12:00', 'end_time' => '13:00'])->assertCreated();
        $this->add(['venue_id' => Venue::create(['name' => 'PSB MPH'])->id])->assertCreated();
    }

    public function test_moving_an_event_onto_a_taken_slot_is_refused(): void
    {
        $id = $this->add(['event_time' => '13:00', 'end_time' => '15:00'])->json('event.id');

        $this->putJson("/api/events/{$id}", ['event_time' => '11:00', 'rescheduled' => false])->assertStatus(422)->assertJsonValidationErrors('venue_id');
        $this->assertSame('13:00', substr(Event::find($id)->event_time, 0, 5));
        // Its own old slot is never in the way.
        $this->putJson("/api/events/{$id}", ['event_time' => '12:30', 'rescheduled' => false])->assertOk();
    }

    public function test_a_cancelled_event_cannot_be_restored_onto_a_taken_slot(): void
    {
        $this->putJson("/api/events/{$this->seminar->id}", ['cancelled' => true])->assertOk();
        $this->add()->assertCreated();

        $this->putJson("/api/events/{$this->seminar->id}", ['cancelled' => false])->assertStatus(422)->assertJsonValidationErrors('venue_id');
        $this->assertSame('cancelled', $this->seminar->fresh()->status);
    }

    public function test_an_event_that_already_overlaps_can_still_be_edited(): void
    {
        $old = $this->event(['name' => 'Rehearsal', 'event_time' => '11:00']);

        $this->putJson("/api/events/{$old->id}", [
            'name' => 'Final Rehearsal', 'remarks' => 'Bring mics', 'venue_id' => $this->hall->id, 'venue_details' => null,
            'event_date' => $this->date, 'event_time' => '11:00', 'end_time' => '12:00', 'cancelled' => false,
        ])->assertOk();
        $this->putJson("/api/events/{$old->id}", ['end_time' => '11:30'])->assertStatus(422);
        $this->putJson("/api/events/{$old->id}", ['event_time' => '12:00', 'end_time' => '13:00', 'rescheduled' => false])->assertOk();
    }

    public function test_events_that_are_over_are_not_checked(): void
    {
        $past = ['event_date' => today()->subDays(3)->toDateString(), 'event_time' => '08:00', 'end_time' => '12:00'];
        $this->add($past)->assertCreated();
        $this->add($past)->assertCreated();
    }

    public function test_merging_venues_cannot_create_an_overlap(): void
    {
        $duplicate = Venue::create(['name' => 'UHALL']);
        $rehearsal = $this->event(['name' => 'Rehearsal', 'venue_id' => $duplicate->id]);

        $this->postJson("/api/venues/{$duplicate->id}/merge", ['into_id' => $this->hall->id])->assertStatus(422)
            ->assertJsonPath('message', 'Merging would double-book University Hall: Rehearsal and CAS Seminar are at the same time. Move one of them first.');
        $this->assertModelExists($duplicate);

        $rehearsal->update(['event_time' => '13:00', 'end_time' => '14:00']);
        $this->postJson("/api/venues/{$duplicate->id}/merge", ['into_id' => $this->hall->id])->assertOk();
        $this->assertSame($this->hall->id, $rehearsal->fresh()->venue_id);
    }

    public function test_nothing_is_saved_at_a_venue_that_was_just_merged_or_deleted(): void
    {
        $ran = false;
        try {
            VenueSlots::reserve([$this->hall->id, 999], function () use (&$ran) {
                $ran = true;
            });
            $this->fail('The venue is gone.');
        } catch (HttpException $e) {
            $this->assertSame([422, 'That venue was just merged or deleted. Refresh the page and choose another.'], [$e->getStatusCode(), $e->getMessage()]);
        }
        $this->assertFalse($ran);
    }

    public function test_merging_locks_both_venues(): void
    {
        $duplicate = Venue::create(['name' => 'UHALL']);
        $first = null;
        DB::listen(function ($query) use (&$first) {
            $first ??= str_contains($query->sql, 'from "venues"') && str_contains($query->sql, 'order by "id"') ? $query->sql.implode(',', $query->bindings) : null;
        });

        $this->postJson("/api/venues/{$duplicate->id}/merge", ['into_id' => $this->hall->id])->assertOk();
        $this->assertStringContainsString("in ({$duplicate->id}, {$this->hall->id})", (string) $first);
    }

    public function test_a_typed_place_cannot_hide_a_venue_from_the_list(): void
    {
        $this->add(['venue_id' => null, 'venue_details' => ' university  HALL '])->assertStatus(422)
            ->assertJsonPath('errors.venue_details.0', 'University Hall is on the venue list. Choose it there, so double bookings are caught.');
        $this->add(['venue_id' => null, 'venue_details' => 'Rooftop garden'])->assertCreated();

        // An older event that has one can still be edited.
        $typed = $this->event(['venue_id' => null, 'venue_details' => 'University Hall']);
        $this->putJson("/api/events/{$typed->id}", ['remarks' => 'Note', 'venue_id' => null, 'venue_details' => 'University Hall'])->assertOk();
    }
}
