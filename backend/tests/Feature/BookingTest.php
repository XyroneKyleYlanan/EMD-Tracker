<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Building;
use App\Models\Department;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\BookingNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private Venue $hall;

    private User $cas;

    private User $ced;

    private User $con;

    private User $officer;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hall = Venue::create(['name' => 'University Hall']);
        foreach (['CAS' => 'cas', 'CED' => 'ced', 'CON' => 'con'] as $short => $account) {
            $this->{$account} = User::factory()->department(Department::create(['name' => "College {$short}", 'short_name' => $short]))->create();
        }
        $this->officer = User::factory()->officer()->create();
        $this->date = today()->addDays(20)->toDateString();
    }

    private function book(User $by, array $data = []): TestResponse
    {
        Sanctum::actingAs($by);

        return $this->postJson('/api/bookings', [
            'name' => 'Research Forum', 'venue_id' => $this->hall->id,
            'event_date' => $this->date, 'event_time' => '08:00', 'end_time' => '17:00', ...$data,
        ]);
    }

    private function booked(User $by, array $data = []): Booking
    {
        return Booking::findOrFail($this->book($by, $data)->assertCreated()->json('booking.id'));
    }

    private function waits(User $by, array $data = []): Booking
    {
        $booking = $this->booked($by, ['waitlist' => true, ...$data]);
        $this->assertSame('waitlisted', $booking->status);

        return $booking;
    }

    private function act(User $by, Booking $booking, string $action, array $data = []): TestResponse
    {
        Sanctum::actingAs($by);

        return $this->postJson("/api/bookings/{$booking->id}/{$action}", $data);
    }

    // ---------- booking

    public function test_a_free_slot_becomes_a_pencil_booking(): void
    {
        $this->book($this->cas)->assertCreated()->assertJsonPath('booking.status', 'pencil')->assertJsonPath('booking.department', 'CAS');
        $this->assertSame(0, Event::count(), 'nothing is final until the EMD approves');
    }

    public function test_a_taken_slot_offers_the_waitlist(): void
    {
        $this->booked($this->cas);

        $this->book($this->ced, ['event_time' => '13:00', 'end_time' => '15:00'])->assertStatus(409)
            ->assertJsonPath('conflicts.0.name', 'Pencil booked by CAS')
            ->assertJsonMissing(['name' => 'Research Forum']);
        $this->assertSame(1, Booking::count());

        $this->book($this->ced, ['waitlist' => true])->assertCreated()->assertJsonPath('booking.status', 'waitlisted')->assertJsonPath('booking.place', 1);
        $this->book($this->con, ['waitlist' => true])->assertCreated()->assertJsonPath('booking.place', 2);
        $this->book($this->ced, ['event_time' => '17:00', 'end_time' => '19:00'])->assertCreated()->assertJsonPath('booking.status', 'pencil');
    }

    public function test_a_room_typed_another_way_is_still_taken(): void
    {
        $this->booked($this->cas, ['venue_details' => 'rm 101']);

        $this->book($this->ced, ['venue_details' => '101'])->assertStatus(409)->assertJsonPath('conflicts.0.name', 'Pencil booked by CAS');
        $this->book($this->cas, ['venue_details' => 'Room 101'])->assertStatus(422);
        $this->book($this->ced, ['venue_details' => 'Room 102'])->assertCreated()->assertJsonPath('booking.status', 'pencil');
    }

    public function test_an_end_after_midnight_says_what_to_do(): void
    {
        $this->book($this->cas, ['event_time' => '23:00', 'end_time' => '01:00'])
            ->assertJsonPath('errors.end_time.0', 'The end time must be after the start time. If it ends the next day, tick "Runs for several days".');
        $this->book($this->cas, ['event_time' => '23:00', 'end_time' => '01:00', 'end_date' => today()->addDays(21)->toDateString()])->assertCreated();
    }

    public function test_what_a_booking_needs(): void
    {
        $this->book($this->cas, ['venue_id' => null])->assertJsonValidationErrors('venue_id');
        $this->book($this->cas, ['event_time' => null])->assertJsonValidationErrors('event_time');
        $this->book($this->cas, ['end_time' => null])->assertJsonValidationErrors('end_time');
        $this->book($this->cas, ['end_time' => '07:00'])->assertJsonValidationErrors('end_time');
        $this->book($this->cas, ['event_date' => today()->subDay()->toDateString()])->assertJsonValidationErrors('event_date');
        $this->travelTo(today()->setTime(10, 0));
        $this->book($this->cas, ['event_date' => today()->toDateString(), 'event_time' => '09:00'])->assertJsonValidationErrors('event_date');
        $this->assertSame(0, Booking::count());
    }

    public function test_a_department_can_only_hold_so_many_unanswered_bookings(): void
    {
        foreach (range(1, 5) as $i) {
            $this->booked($this->cas, ['event_date' => today()->addDays(20 + $i)->toDateString()]);
        }
        $this->book($this->cas)->assertStatus(422)->assertJsonPath('message', 'Your department already has 5 bookings waiting for the EMD. Wait for an answer, or cancel one.');
        $this->book($this->ced)->assertCreated();
    }

    public function test_a_department_cannot_wait_behind_itself(): void
    {
        $this->booked($this->cas);
        $this->book($this->cas, ['waitlist' => true])->assertStatus(422)->assertJsonPath('message', 'Your department already has, or is waiting for, this venue at that time.');
    }

    public function test_the_emd_cannot_add_an_event_over_a_pencil_booking(): void
    {
        $this->booked($this->cas);
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->postJson('/api/events', [
            'name' => 'Assembly', 'venue_id' => $this->hall->id, 'event_date' => $this->date, 'event_time' => '09:00', 'end_time' => '10:00',
        ])->assertStatus(422)->assertJsonPath('errors.venue_id.0', 'University Hall is already booked at that time: Pencil booked by CAS.');
    }

    public function test_departments_see_only_their_own_bookings(): void
    {
        $mine = $this->booked($this->cas);
        $theirs = $this->waits($this->ced);

        Sanctum::actingAs($this->cas);
        $this->assertSame([$mine->id], array_column($this->getJson('/api/bookings')->assertOk()->json('bookings'), 'id'));
        foreach (['cancel', 'change', 'approve', 'decline', 'choose'] as $action) {
            $this->act($this->cas, $theirs, $action, ['reason' => 'x'])->assertForbidden();
        }

        foreach ([$this->officer, User::factory()->staff()->create()] as $member) {
            Sanctum::actingAs($member);
            $this->assertCount(2, $this->getJson('/api/bookings')->json('bookings'));
        }
        $this->act(User::factory()->staff()->create(), $mine, 'approve')->assertForbidden();
        $this->book($this->officer)->assertForbidden();
    }

    public function test_older_answered_bookings_load_a_few_at_a_time(): void
    {
        $sent = [];
        foreach (range(1, 5) as $day) {
            $this->travelTo(now()->addDay());
            $sent[$day] = $this->booked($this->cas, ['event_date' => today()->addDays(20)->toDateString()]);
            if ($day > 1) {
                $this->act($this->officer, $sent[$day], 'decline', ['reason' => 'x'])->assertOk();
            }
        }
        // Sent first but answered last, so it goes on top. The next one still waits.
        $this->travelTo(now()->addDay());
        $this->act($this->officer, $sent[1], 'decline', ['reason' => 'x'])->assertOk();
        $waiting = $this->booked($this->ced);
        $ids = fn (int ...$days) => array_map(fn (int $day) => $sent[$day]->id, $days);

        Sanctum::actingAs($this->officer);
        foreach ([2 => $ids(1, 5), 4 => $ids(1, 5, 4, 3), 20 => $ids(1, 5, 4, 3, 2)] as $limit => $shown) {
            $page = $this->getJson("/api/bookings?answered={$limit}")->assertOk()->assertJsonPath('answered_total', 5);
            $this->assertSame([$waiting->id, ...$shown], array_column($page->json('bookings'), 'id'));
        }
        $this->getJson('/api/bookings?answered=0')->assertStatus(422);

        Sanctum::actingAs($this->ced);
        $this->getJson('/api/bookings?answered=2')->assertJsonPath('answered_total', 0)->assertJsonCount(1, 'bookings');
    }

    public function test_the_calendar_shows_taken_hours_without_other_departments_plans(): void
    {
        $this->booked($this->cas);
        Event::factory()->create(['name' => 'Assembly', 'department' => 'EMD', 'venue_id' => $this->hall->id, 'venue_details' => null, 'event_date' => $this->date, 'event_time' => '18:00', 'end_time' => '19:00']);

        $month = substr($this->date, 0, 7);
        Sanctum::actingAs($this->ced);
        $taken = $this->getJson("/api/availability?venue_id={$this->hall->id}&month={$month}")->assertOk()->json("days.{$this->date}");
        $this->assertSame(['08:00', '17:00', 'CAS', null, true], [$taken[0]['from'], $taken[0]['to'], $taken[0]['department'], $taken[0]['name'], $taken[0]['pencil']]);
        $this->assertSame(['18:00', 'Assembly', false], [$taken[1]['from'], $taken[1]['name'], $taken[1]['pencil']]);

        $rows = $this->getJson('/api/schedule?year='.substr($this->date, 0, 4))->json('pencil');
        $this->assertSame([null, 'CAS', 'University Hall'], [$rows[0]['name'], $rows[0]['department'], $rows[0]['venue']]);
        Sanctum::actingAs($this->cas);
        $this->assertSame('Research Forum', $this->getJson('/api/schedule?year='.substr($this->date, 0, 4))->json('pencil.0.name'));
    }

    // ---------- the EMD answers

    public function test_approving_creates_the_event(): void
    {
        $booking = $this->booked($this->cas, ['venue_details' => 'Stage', 'description' => 'Yearly forum']);
        $this->act($this->officer, $booking, 'approve')->assertOk();

        $event = Event::sole();
        $this->assertSame(
            ['Research Forum', 'CAS', $this->cas->department_id, $this->hall->id, 'Stage', 'Yearly forum', $this->date, '08:00', '17:00', 'upcoming', 'internal'],
            [$event->name, $event->department, $event->department_id, $event->venue_id, $event->venue_details, $event->description, $event->event_date->toDateString(),
                substr($event->event_time, 0, 5), substr($event->end_time, 0, 5), $event->status, $event->event_type],
        );
        $this->assertSame(['approved', $event->id, $this->officer->id], [$booking->fresh()->status, $booking->fresh()->event_id, $booking->fresh()->answered_by]);

        // Two people answering at once: the second is told.
        $this->act($this->officer, $booking, 'decline', ['reason' => 'x'])->assertStatus(409)->assertJsonPath('message', 'This booking was already answered.');
        $this->act($this->officer, $booking, 'approve')->assertStatus(409);
        $this->assertSame(1, Event::count());
    }

    public function test_declining_needs_a_reason(): void
    {
        $booking = $this->booked($this->cas);
        $this->act($this->officer, $booking, 'decline')->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->act($this->officer, $booking, 'decline', ['reason' => 'Venue under repair'])->assertOk();
        $this->assertSame(['declined', 'Venue under repair'], [$booking->fresh()->status, $booking->fresh()->reason]);
    }

    public function test_an_account_that_was_deactivated_can_still_be_answered(): void
    {
        $booking = $this->booked($this->cas);
        $this->cas->update(['is_active' => false]);
        $this->act($this->officer, $booking, 'approve')->assertOk();
    }

    public function test_bookings_whose_time_has_come_expire(): void
    {
        $booking = $this->booked($this->cas);
        $waiting = $this->waits($this->ced);
        $later = $this->waits($this->con, ['event_time' => '13:00', 'end_time' => '15:00']);

        $this->travelTo("{$this->date} 09:00");
        $this->act($this->officer, $booking, 'approve')->assertStatus(409);
        $this->assertSame(['expired', 'expired'], [$booking->fresh()->status, $waiting->fresh()->status]);
        $this->assertSame('pencil', $later->fresh()->status, 'the afternoon is still ahead, and free now');
    }

    // ---------- backing out and the waitlist

    public function test_when_a_department_backs_out_the_next_in_line_gets_the_slot(): void
    {
        $booking = $this->booked($this->cas);
        $this->act($this->officer, $booking, 'approve')->assertOk();
        $ced = $this->waits($this->ced);
        $con = $this->waits($this->con);

        $this->act($this->cas, $booking, 'cancel')->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->act($this->cas, $booking, 'cancel', ['reason' => 'Speaker unavailable'])->assertOk();

        $this->assertSame('cancelled', Event::sole()->status);
        $this->assertSame(['cancelled', 'Speaker unavailable'], [$booking->fresh()->status, $booking->fresh()->reason]);
        $this->assertSame(['pencil', 'waitlisted'], [$ced->fresh()->status, $con->fresh()->status]);

        // Declined: the next one moves up.
        $this->act($this->officer, $ced, 'decline', ['reason' => 'No'])->assertOk();
        $this->assertSame('pencil', $con->fresh()->status);
        // CAS can't simply take it back.
        $this->book($this->cas)->assertStatus(409);
    }

    // Online, the database's servers each hand out their own numbers, so a later
    // booking can have a smaller id. Only the time says who was first.
    public function test_the_line_follows_the_time_people_joined_not_their_ids(): void
    {
        $holder = $this->booked($this->cas);
        $late = $this->waits($this->ced);
        $early = $this->waits($this->con);
        Booking::whereKey($late->id)->update(['created_at' => now()->addMinute()]);

        Sanctum::actingAs($this->con);
        $this->assertSame(1, $this->getJson('/api/bookings')->json('bookings.0.place'));
        Sanctum::actingAs($this->officer);
        $rows = collect($this->getJson('/api/bookings')->json('bookings'));
        $this->assertSame(['CON', 'CED'], $rows->firstWhere('id', $holder->id)['waiting']);
        $this->assertSame('CED', $rows->first()['department'], 'newest first');

        $this->act($this->cas, $holder, 'cancel')->assertOk();
        $this->assertSame(['pencil', 'waitlisted'], [$early->fresh()->status, $late->fresh()->status]);
    }

    public function test_two_in_line_with_different_hours_both_get_in(): void
    {
        $booking = $this->booked($this->cas);
        $afternoon = $this->waits($this->ced, ['event_time' => '13:00', 'end_time' => '15:00']);
        $clashing = $this->waits($this->con, ['event_time' => '14:00', 'end_time' => '16:00']);
        $morning = $this->waits($this->con, ['event_time' => '08:00', 'end_time' => '11:00']);

        $this->act($this->cas, $booking, 'cancel')->assertOk();
        $this->assertSame(['pencil', 'waitlisted', 'pencil'], [$afternoon->fresh()->status, $clashing->fresh()->status, $morning->fresh()->status]);
    }

    public function test_the_emd_can_choose_someone_else_in_line(): void
    {
        $cas = $this->booked($this->cas);
        $ced = $this->waits($this->ced);
        $con = $this->waits($this->con);

        $this->act($this->officer, $con, 'choose')->assertOk();
        $this->assertSame(['waitlisted', 'waitlisted', 'pencil'], [$cas->fresh()->status, $ced->fresh()->status, $con->fresh()->status]);

        $this->act($this->officer, $ced, 'decline', ['reason' => 'No'])->assertOk();
        $this->assertSame(['declined', 'pencil'], [$ced->fresh()->status, $con->fresh()->status], 'only the one in line is declined');
        $ced = $this->waits($this->ced);

        // The one it replaced went back to its place: first.
        $this->act($this->con, $con, 'cancel')->assertOk();
        $this->assertSame(['pencil', 'waitlisted'], [$cas->fresh()->status, $ced->fresh()->status]);

        $this->act($this->officer, $cas, 'approve')->assertOk();
        $this->act($this->officer, $ced, 'choose')->assertStatus(409)->assertJsonPath('message', 'Research Forum is already approved at that time. Cancel or move it first.');
    }

    public function test_the_line_also_moves_when_the_emd_frees_the_slot(): void
    {
        $admin = User::factory()->admin()->create();
        foreach (['cancel', 'move', 'delete'] as $i => $how) {
            $date = today()->addDays(30 + $i)->toDateString();
            $booking = $this->booked($this->cas, ['event_date' => $date]);
            $this->act($this->officer, $booking, 'approve')->assertOk();
            $waiting = $this->waits($this->ced, ['event_date' => $date]);
            $id = $booking->fresh()->event_id;

            Sanctum::actingAs($admin);
            match ($how) {
                'cancel' => $this->putJson("/api/events/{$id}", ['cancelled' => true])->assertOk(),
                'move' => $this->putJson("/api/events/{$id}", ['event_date' => today()->addDays(60)->toDateString(), 'rescheduled' => true])->assertOk(),
                'delete' => $this->deleteJson("/api/events/{$id}")->assertOk(),
            };
            $this->assertSame('pencil', $waiting->fresh()->status, $how);
            $this->assertSame($how === 'move' ? 'approved' : 'cancelled', $booking->fresh()->status, $how);
        }
    }

    public function test_an_event_that_has_started_cannot_be_backed_out_of(): void
    {
        $booking = $this->booked($this->cas);
        $this->act($this->officer, $booking, 'approve')->assertOk();
        $this->travelTo("{$this->date} 09:00");
        $this->act($this->cas, $booking, 'cancel', ['reason' => 'x'])->assertStatus(409);
    }

    // ---------- changing an approved booking

    public function test_a_change_keeps_the_old_slot_until_it_is_approved(): void
    {
        $booking = $this->booked($this->cas);
        $this->act($this->officer, $booking, 'approve')->assertOk();
        $waiting = $this->waits($this->ced);
        $slot = ['venue_id' => $this->hall->id, 'event_date' => $this->date, 'event_time' => '13:00', 'end_time' => '18:00'];

        // The new hours may overlap its own old ones.
        $change = Booking::findOrFail($this->act($this->cas, $booking, 'change', $slot)->assertCreated()->json('booking.id'));
        $this->act($this->cas, $booking, 'change', $slot)->assertStatus(422);
        $this->assertSame(['08:00', 'waitlisted'], [substr(Event::sole()->event_time, 0, 5), $waiting->fresh()->status]);

        $this->act($this->officer, $change, 'approve')->assertOk();
        $event = Event::sole();
        $this->assertSame(['13:00', $this->date, '08:00'], [substr($event->event_time, 0, 5), $event->original_date->toDateString(), substr($event->original_time, 0, 5)], 'marked rescheduled');
        $this->assertSame('waitlisted', $waiting->fresh()->status, 'still overlaps the new hours');

        // Back to its first hours: no longer rescheduled.
        $back = Booking::findOrFail($this->act($this->cas, $booking, 'change', [...$slot, 'event_time' => '08:00', 'end_time' => '17:00'])->assertCreated()->json('booking.id'));
        $this->act($this->officer, $back, 'approve')->assertOk();
        $this->assertNull(Event::sole()->original_date);

        $other = Booking::findOrFail($this->act($this->cas, $booking, 'change', [...$slot, 'event_date' => today()->addDays(40)->toDateString()])->assertCreated()->json('booking.id'));
        $this->act($this->officer, $other, 'decline', ['reason' => 'Keep it'])->assertOk();
        $this->assertSame([$this->date, 'approved'], [Event::sole()->event_date->toDateString(), $booking->fresh()->status]);

        // Someone else's slot can't be asked for.
        $this->booked($this->con, ['event_date' => today()->addDays(50)->toDateString()]);
        $this->act($this->cas, $booking, 'change', [...$slot, 'event_date' => today()->addDays(50)->toDateString()])->assertStatus(409);
    }

    public function test_a_booking_can_be_changed_freely_until_it_is_answered(): void
    {
        $booking = $this->booked($this->cas);
        $waiting = $this->waits($this->ced);
        $slot = ['name' => 'Research Week', 'venue_id' => $this->hall->id, 'event_date' => $this->date, 'event_time' => '18:00', 'end_time' => '20:00'];

        $this->act($this->cas, $booking, 'change', $slot)->assertCreated()->assertJsonPath('booking.id', $booking->id)->assertJsonPath('booking.name', 'Research Week');
        $this->assertSame(['pencil', '18:00', 'pencil'], [$booking->fresh()->status, substr($booking->fresh()->event_time, 0, 5), $waiting->fresh()->status], 'the freed hours go to the line');

        $this->act($this->cas, $booking, 'change', [...$slot, 'event_time' => '09:00'])->assertStatus(409)->assertJsonPath('conflicts.0.name', 'Pencil booked by CED');
        $this->act($this->cas, $this->waits($this->cas, ['event_time' => '10:00', 'end_time' => '11:00']), 'change', $slot)->assertStatus(409);
    }

    public function test_cancelling_the_event_also_drops_the_change_that_was_asked_for(): void
    {
        $admin = User::factory()->admin()->create();
        $later = today()->addDays(40)->toDateString();
        foreach (['department', 'emd', 'delete'] as $i => $who) {
            $date = today()->addDays(20 + $i)->toDateString();
            $booking = $this->booked($this->cas, ['event_date' => $date]);
            $this->act($this->officer, $booking, 'approve')->assertOk();
            $id = $booking->fresh()->event_id;
            $change = $this->act($this->cas, $booking, 'change', ['venue_id' => $this->hall->id, 'event_date' => $later, 'event_time' => '08:00', 'end_time' => '09:00'])->assertCreated()->json('booking.id');
            $waiting = $this->waits($this->ced, ['event_date' => $later, 'event_time' => '08:00', 'end_time' => '09:00']);

            if ($who === 'department') {
                $this->act($this->cas, $booking, 'cancel', ['reason' => 'x'])->assertOk();
            } else {
                Sanctum::actingAs($admin);
                ($who === 'emd' ? $this->putJson("/api/events/{$id}", ['cancelled' => true]) : $this->deleteJson("/api/events/{$id}"))->assertOk();
            }
            $this->assertNotSame('pencil', Booking::find($change)?->status, $who);
            $this->assertSame('pencil', $waiting->fresh()->status, "{$who}: the slot it asked for is free again");
            $waiting->delete();
        }
    }

    public function test_a_change_expires_when_its_event_is_over(): void
    {
        $booking = $this->booked($this->cas);
        $this->act($this->officer, $booking, 'approve')->assertOk();
        $later = ['venue_id' => $this->hall->id, 'event_date' => today()->addDays(60)->toDateString(), 'event_time' => '08:00', 'end_time' => '09:00'];
        $change = $this->act($this->cas, $booking, 'change', $later)->assertCreated()->json('booking.id');
        $waiting = $this->waits($this->ced, $later);

        $this->travelTo(today()->addDays(25));
        Sanctum::actingAs($this->officer);
        $this->getJson('/api/bookings')->assertOk();
        $this->assertSame(['expired', 'pencil'], [Booking::find($change)->status, $waiting->fresh()->status]);
    }

    public function test_a_change_that_lost_its_slot_still_belongs_to_its_event(): void
    {
        $booking = $this->booked($this->cas);
        $this->act($this->officer, $booking, 'approve')->assertOk();
        $later = ['venue_id' => $this->hall->id, 'event_date' => today()->addDays(60)->toDateString(), 'event_time' => '08:00', 'end_time' => '09:00'];
        $change = $this->act($this->cas, $booking, 'change', $later)->assertCreated()->json('booking.id');
        $ced = $this->waits($this->ced, $later);

        $this->act($this->officer, $ced, 'choose')->assertOk();
        $this->assertSame('waitlisted', Booking::find($change)->status);
        $this->act($this->cas, $booking, 'change', [...$later, 'event_time' => '13:00', 'end_time' => '14:00'])->assertStatus(422);

        $this->act($this->cas, $booking, 'cancel', ['reason' => 'x'])->assertOk();
        $this->assertSame('cancelled', Booking::find($change)->status);
    }

    public function test_an_event_is_not_in_the_way_of_its_own_change(): void
    {
        $booking = $this->booked($this->cas);
        $this->act($this->officer, $booking, 'approve')->assertOk();
        $this->act($this->cas, $booking, 'change', ['venue_id' => $this->hall->id, 'event_date' => $this->date, 'event_time' => '10:00', 'end_time' => '18:00'])->assertCreated();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->putJson('/api/events/'.$booking->fresh()->event_id, ['event_time' => '09:00', 'rescheduled' => false])->assertOk();
    }

    // ---------- what the EMD sees

    public function test_the_emd_sees_who_is_waiting(): void
    {
        $booking = $this->booked($this->cas);
        $ced = $this->waits($this->ced);
        $this->waits($this->con, ['event_time' => '13:00', 'end_time' => '15:00']);

        Sanctum::actingAs($this->officer);
        $this->getJson('/api/dashboard/officer')->assertOk()
            ->assertJsonPath('waitingBookings.0.id', $booking->id)
            ->assertJsonPath('waitingBookings.0.department', 'CAS')
            ->assertJsonCount(1, 'waitingBookings');
        $rows = collect($this->getJson('/api/bookings')->json('bookings'))->keyBy('id');
        $this->assertSame(['CED', 'CON'], $rows[$booking->id]['waiting']);
        $this->assertSame(['Pencil booked by CAS'], array_column($rows[$ced->id]['behind'], 'name'));

        $this->act($this->officer, $booking, 'approve')->assertOk();
        $event = $this->getJson('/api/events/'.$booking->fresh()->event_id)->assertOk();
        $this->assertSame(['CED', 'CON'], array_column($event->json('event.waitlist'), 'department'));
        $this->assertSame($this->cas->name, $event->json('event.booked_by'));
    }

    public function test_the_emd_sees_what_else_is_on_nearby_before_approving(): void
    {
        $main = Building::create(['name' => 'Main', 'color' => '#B6D7A8']);
        $building = Venue::create(['name' => 'Main Building', 'building_id' => $main->id]);
        $floor = Venue::create(['name' => '2nd Floor Lobby', 'building_id' => $main->id]);
        $at = fn (Venue $venue, ?string $room, string $from, string $to) => ['venue_id' => $venue->id, 'venue_details' => $room, 'event_time' => $from, 'end_time' => $to];
        $lobby = $this->booked($this->ced, ['name' => 'PTCA Conference', ...$at($building, 'lobby', '14:00', '16:00')]);
        $upstairs = $this->booked($this->con, ['name' => 'Oath-Taking', ...$at($floor, null, '16:30', '18:00')]);
        $this->act($this->officer, $upstairs, 'approve')->assertOk();
        // Another time, another day and another building are not nearby.
        $this->booked($this->ced, $at($building, 'gym', '08:00', '15:00'));
        $this->booked($this->con, ['event_date' => today()->addDays(21)->toDateString(), ...$at($building, 'lobby', '15:00', '17:00')]);
        $this->booked($this->con, $at($this->hall, null, '15:00', '17:00'));
        $forum = $this->booked($this->cas, ['name' => 'Forum', ...$at($building, 'lobby area', '15:00', '17:00')]);

        $nearby = function (User $user, ?int $id = null) use ($forum) {
            Sanctum::actingAs($user);
            $rows = collect($this->getJson('/api/bookings')->assertOk()->json('bookings'));

            return array_map(fn (array $other) => [$other['name'], $other['department'], $other['location'], $other['pencil']], $rows->firstWhere('id', $id ?? $forum->id)['nearby']);
        };
        $this->assertSame([
            ['PTCA Conference', 'CED', 'Main Building lobby', true],
            ['Oath-Taking', 'CON', '2nd Floor Lobby', false],
        ], $nearby($this->officer));
        $this->assertSame([], $nearby($this->cas), 'what others plan is not for departments');

        // It informs, it doesn't block.
        $this->act($this->officer, $forum, 'approve')->assertOk();
        $this->assertSame([], $nearby($this->officer), 'nothing left to decide');

        // Moving an event: its own old slot isn't something else.
        $change = $this->act($this->cas, $forum, 'change', $at($building, 'lobby area', '15:30', '17:00') + ['event_date' => $this->date])->assertCreated()->json('booking.id');
        $this->assertSame(['PTCA Conference', 'Oath-Taking'], array_column($nearby($this->officer, $change), 0));
    }

    public function test_departments_can_check_a_slot_without_seeing_plans(): void
    {
        $booking = $this->booked($this->cas);
        $query = ['venue_id' => $this->hall->id, 'event_date' => $this->date, 'event_time' => '09:00', 'end_time' => '10:00'];

        Sanctum::actingAs($this->ced);
        $this->getJson('/api/event-clashes?'.http_build_query($query))->assertOk()->assertJsonPath('clashes.0.name', 'Pencil booked by CAS');
        Sanctum::actingAs($this->cas);
        $this->getJson('/api/event-clashes?'.http_build_query([...$query, 'ignore_booking' => $booking->id]))->assertOk()->assertJsonCount(0, 'clashes');
    }

    // ---------- emails

    public function test_the_right_people_are_emailed(): void
    {
        $this->withoutDefer();
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->staff()->create();
        $gone = User::factory()->officer()->create(['is_active' => false]);
        $got = fn (User $user) => Notification::sent($user, BookingNotice::class)->pluck('what')->all();

        $booking = $this->booked($this->cas);
        $this->assertSame([['sent'], ['sent'], [], []], [$got($admin), $got($this->officer), $got($staff), $got($gone)]);

        $waiting = $this->waits($this->ced);
        $this->assertSame(['sent'], $got($admin), 'nothing to answer for a waitlist');

        $this->act($this->officer, $booking, 'approve')->assertOk();
        $this->assertSame(['approved'], $got($this->cas));

        $this->act($this->cas, $booking, 'cancel', ['reason' => 'Speaker unavailable'])->assertOk();
        $this->assertSame(['moved-up'], $got($this->ced));
        $this->assertSame(['sent', 'backed-out', 'sent'], $got($admin));

        $this->act($this->officer, $waiting, 'decline', ['reason' => 'Under repair'])->assertOk();
        $mail = Notification::sent($this->ced, BookingNotice::class)->last()->toMail($this->ced);
        $this->assertSame('Declined: Research Forum', $mail->subject);
        $text = implode("\n", $mail->introLines);
        $this->assertStringContainsString('8:00 AM to 5:00 PM, University Hall', $text);
        $this->assertStringContainsString('Reason: Under repair', $text);
    }

    public function test_a_link_typed_into_a_booking_is_not_a_link_in_the_email(): void
    {
        $booking = $this->booked($this->cas, ['name' => 'Forum [Open the form](http://evil.example)']);
        $booking->update(['reason' => 'See ![this](http://evil.example/a.png) <a href="http://evil.example">page</a>']);

        $html = (string) (new BookingNotice($booking, 'backed-out'))->toMail($this->officer)->render();

        $this->assertStringContainsString('Forum [Open the form](http://evil.example)', $html);
        $this->assertDoesNotMatchRegularExpression('/<[^>]+evil\.example/', $html, 'no link or picture');
        $this->assertStringContainsString('href="'.config('app.frontend_url').'"', $html, 'our own button still works');
    }

    public function test_the_department_hears_when_the_emd_moves_or_cancels_its_event(): void
    {
        $this->withoutDefer();
        Notification::fake();
        $booking = $this->booked($this->cas);
        $this->act($this->officer, $booking, 'approve')->assertOk();
        $id = $booking->fresh()->event_id;

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->putJson("/api/events/{$id}", ['remarks' => 'Bring chairs'])->assertOk();
        $this->putJson("/api/events/{$id}", ['event_time' => '10:00', 'rescheduled' => true])->assertOk();
        $this->putJson("/api/events/{$id}", ['cancelled' => true])->assertOk();
        $this->deleteJson("/api/events/{$id}")->assertOk();
        $this->assertSame(['approved', 'moved-by-emd', 'cancelled-by-emd'], Notification::sent($this->cas, BookingNotice::class)->pluck('what')->all(), 'told once that it is cancelled');
    }

    public function test_deleting_an_event_that_is_over_is_not_a_cancellation(): void
    {
        $this->withoutDefer();
        Notification::fake();
        $booking = $this->booked($this->cas);
        $this->act($this->officer, $booking, 'approve')->assertOk();

        $this->travelTo(today()->addDays(30));
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->deleteJson('/api/events/'.$booking->fresh()->event_id)->assertOk();
        $this->assertSame('approved', $booking->fresh()->status);
        $this->assertSame(['approved'], Notification::sent($this->cas, BookingNotice::class)->pluck('what')->all());
    }

    public function test_a_failed_email_never_undoes_an_approval(): void
    {
        $this->withoutDefer();
        $booking = $this->booked($this->cas);
        Notification::shouldReceive('send')->andThrow(new RuntimeException('No internet'));

        $this->act($this->officer, $booking, 'approve')->assertOk();
        $this->assertSame(['approved', 1], [$booking->fresh()->status, Event::count()]);
    }

    // ---------- the lists behind it

    public function test_venues_and_departments_with_bookings_are_kept_or_moved(): void
    {
        $booking = $this->booked($this->cas);
        $uhall = Venue::create(['name' => 'UHALL']);
        $same = $this->booked($this->ced, ['venue_id' => $uhall->id]);
        $nursing = Department::create(['name' => 'Arts']);

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->deleteJson("/api/venues/{$uhall->id}")->assertStatus(422);
        $this->postJson("/api/venues/{$uhall->id}/merge", ['into_id' => $this->hall->id])->assertStatus(422);
        $this->deleteJson("/api/departments/{$this->cas->department_id}")->assertStatus(422);
        $this->postJson("/api/departments/{$this->cas->department_id}/merge", ['into_id' => $nursing->id])->assertOk();
        $this->assertSame($nursing->id, $booking->fresh()->department_id);

        $this->act($this->ced, $same, 'cancel')->assertOk();
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->postJson("/api/venues/{$uhall->id}/merge", ['into_id' => $this->hall->id])->assertOk();
    }
}
