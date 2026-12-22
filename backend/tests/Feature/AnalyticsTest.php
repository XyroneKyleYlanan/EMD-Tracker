<?php

namespace Tests\Feature;

use App\Ai\Tools\SearchSchedule;
use App\Models\Booking;
use App\Models\Department;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Laravel\Ai\Tools\Request;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private Venue $hall;

    private Venue $som;

    private Department $cas;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday, October 14, 10 AM.
        $this->travelTo('2026-10-14 10:00:00');
        $this->hall = Venue::create(['name' => 'University Hall']);
        $this->som = Venue::create(['name' => 'SOM MPH']);
        $this->cas = Department::create(['name' => 'College of Arts and Sciences', 'short_name' => 'CAS']);
        $this->officer = User::factory()->officer()->create();
        Sanctum::actingAs($this->officer);
    }

    private function event(string $date, array $data = []): Event
    {
        return Event::factory()->scheduleOnly()->create([
            'event_date' => $date, 'venue_id' => $this->hall->id, 'department' => null, 'status' => $date < '2026-10-14' ? 'completed' : 'upcoming', ...$data,
        ]);
    }

    private function sixEvents(): void
    {
        $this->event('2026-10-02');
        $this->event('2026-10-14', ['event_time' => '08:00', 'end_time' => '17:00', 'venue_id' => $this->som->id, 'event_type' => 'external']);
        $this->event('2026-10-20', ['status' => 'cancelled', 'department' => 'CAS']);
        $this->event('2026-10-25', ['original_date' => '2026-10-18']);
        $this->event('2026-11-05', ['venue_id' => $this->som->id]);
        $this->event('2025-12-10');
    }

    private function analytics(?int $year = null): array
    {
        return $this->getJson('/api/analytics'.($year ? "?year={$year}" : ''))->assertOk()->json();
    }

    public function test_status_counts_cover_every_event_and_add_up_to_the_total(): void
    {
        $this->sixEvents();
        $schedule = $this->analytics(2026)['schedule'];

        $this->assertSame(5, $schedule['total']);
        $this->assertSame(['upcoming' => 2, 'ongoing' => 1, 'completed' => 1, 'cancelled' => 1], $schedule['status']);
        $this->assertSame(1, $schedule['rescheduled'], 'also counted in its current status');
        $this->assertSame(1, $schedule['external']);
    }

    public function test_one_year_or_all_of_them(): void
    {
        $this->sixEvents();

        $all = $this->analytics();
        $this->assertNull($all['year']);
        $this->assertSame([2025, 2026], $all['years']);
        $this->assertSame([2025, 2026], $all['columns']);
        $this->assertSame(6, $all['schedule']['total']);
        $this->assertSame('2025-12-10', $all['since']);

        $one = $this->analytics(2025);
        $this->assertSame([2025], $one['columns']);
        $this->assertSame(1, $one['schedule']['total']);

        $this->getJson('/api/analytics?year=soon')->assertStatus(422);
    }

    public function test_bookings_per_venue_per_year(): void
    {
        $this->sixEvents();
        Venue::create(['name' => 'Never Used']);
        $this->event('2026-12-30', ['end_date' => '2027-01-02', 'venue_id' => $this->som->id]);

        $this->assertSame([
            // Two not cancelled in 2026. An event over several days counts once, in the year it starts.
            ['name' => 'SOM MPH', 'total' => 3, 'years' => ['2026' => 3]],
            ['name' => 'University Hall', 'total' => 3, 'years' => ['2025' => 1, '2026' => 2]],
            ['name' => 'Never Used', 'total' => 0, 'years' => []],
        ], array_map(fn (array $venue) => Arr::except($venue, 'departments'), $this->analytics()['venues']));
        $this->assertSame(['University Hall' => 1, 'Never Used' => 0, 'SOM MPH' => 0], array_column($this->analytics(2025)['venues'], 'total', 'name'));
    }

    public function test_a_venue_shows_which_departments_booked_it(): void
    {
        $nursing = Department::create(['name' => 'College of Nursing', 'short_name' => 'CON']);
        $this->event('2025-03-02', ['department' => 'CAS']);
        $this->event('2026-03-02', ['department' => 'College of Arts and Sciences']);
        $this->event('2026-03-03', ['department' => 'CAS/CON']); // counts for both
        $this->event('2026-03-04', ['department' => 'An old name', 'department_id' => $nursing->id]);
        $this->event('2026-03-05', ['department' => 'Guidance']);
        $this->event('2026-03-06', ['department' => 'ROTC']);
        $this->event('2026-03-07');
        $this->event('2026-03-08', ['department' => 'CAS', 'status' => 'cancelled']);
        $this->event('2026-03-09', ['department' => 'CON', 'venue_id' => $this->som->id]);

        $all = array_column($this->analytics()['venues'], 'departments', 'name');
        $this->assertSame([
            ['name' => 'College of Arts and Sciences', 'label' => 'CAS', 'total' => 3, 'years' => ['2025' => 1, '2026' => 2]],
            ['name' => 'College of Nursing', 'label' => 'CON', 'total' => 2, 'years' => ['2026' => 2]],
            // Always last, even with more events than a department.
            ['name' => 'Not on the department list, or no department', 'label' => 'Others', 'total' => 3, 'years' => ['2026' => 3]],
        ], $all['University Hall']);
        $this->assertSame(['CON' => 1], array_column($all['SOM MPH'], 'total', 'label'));

        $one = array_column($this->analytics(2025)['venues'], 'departments', 'name');
        $this->assertSame(['CAS' => 1], array_column($one['University Hall'], 'total', 'label'));
        $this->assertSame([], $one['SOM MPH']);
    }

    public function test_only_the_last_three_years_get_a_column_but_all_of_them_count(): void
    {
        foreach ([2023, 2024, 2025, 2026] as $year) {
            $this->event("{$year}-02-01");
        }

        $all = $this->analytics();
        $this->assertSame([2024, 2025, 2026], $all['columns']);
        $this->assertSame(4, $all['venues'][0]['total']);
    }

    public function test_a_department_is_found_however_it_was_typed(): void
    {
        $nursing = Department::create(['name' => 'College of Nursing', 'short_name' => 'CON', 'other_names' => 'Nursing Dept, BSN']);
        $is = Department::create(['name' => 'Integrated School', 'short_name' => 'IS']);
        Department::create(['name' => 'Quiet Office']);

        $typed = [
            'CAS' => ['CAS'],
            'college of arts & sciences' => ['CAS'],
            'College of Arts and Sciences' => ['CAS'],
            'cas' => ['CAS'],
            'CAS - GE' => ['CAS'],
            'CAS/CON' => ['CAS', 'CON'],
            'Nursing' => ['CON'],
            'nursing dept' => ['CON'],
            'BSN Level 4' => ['CON'],
            'CON, IS CAS' => ['CON', 'IS', 'CAS'],
            'IS Guidance' => ['IS'],
            'This is Guidance' => [],
            'Guidance' => [],
            'CASA' => [],
        ];
        foreach (array_keys($typed) as $text) {
            $this->event('2026-03-02', ['department' => $text]);
        }
        $this->event('2026-03-02', ['department' => 'Guidance']);
        $this->event('2026-03-02', ['department' => 'An old name', 'department_id' => $nursing->id]);
        $this->event('2026-03-02', ['department' => 'CAS', 'status' => 'cancelled']);
        $this->event('2026-03-02');

        $expected = array_count_values(array_merge(...array_values($typed)));
        $expected['CON']++; // the linked one
        $departments = $this->analytics()['departments'];

        $this->assertSame($expected['CAS'], $departments['list'][0]['total']);
        $this->assertEqualsCanonicalizing([...$expected, 'Quiet Office' => 0], array_column($departments['list'], 'total', 'label'));
        $this->assertSame('College of Arts and Sciences', $departments['list'][0]['name']);
        $this->assertSame(4, $departments['unlisted']['events']);
        $this->assertSame(['name' => 'Guidance', 'events' => 2], $departments['unlisted']['names'][0]);
        $this->assertCount(3, $departments['unlisted']['names']);
        $this->assertSame(1, $departments['blank']);
        $this->assertSame($is->id, Department::firstWhere('short_name', 'IS')->id);
    }

    public function test_the_busiest_months_and_days(): void
    {
        $this->event('2026-10-05'); // a Monday
        $this->event('2026-10-09'); // Fridays
        $this->event('2026-10-16');
        $this->event('2025-10-17');
        $this->event('2026-03-06');
        $this->event('2026-03-01', ['status' => 'cancelled']);

        $all = $this->analytics();
        $this->assertSame([0, 0, 1, 0, 0, 0, 0, 0, 0, 4, 0, 0], $all['months']);
        $this->assertSame([1, 0, 0, 0, 4, 0, 0], $all['weekdays'], 'Monday first');
        $this->assertSame([0, 0, 1, 0, 0, 0, 0, 0, 0, 3, 0, 0], $this->analytics(2026)['months']);
    }

    public function test_how_online_booking_is_going(): void
    {
        $booking = fn (string $status, ?float $hours = null, string $date = '2026-12-01') => Booking::create([
            'name' => 'Plan', 'department_id' => $this->cas->id, 'venue_id' => $this->hall->id, 'event_date' => $date,
            'event_time' => '08:00', 'end_time' => '12:00', 'status' => $status, 'answered_at' => $hours === null ? null : now()->addMinutes($hours * 60),
        ]);
        $booking('approved', 2);
        $booking('approved', 5);
        $booking('cancelled', 5); // approved first, then the department backed out
        $booking('cancelled');
        $booking('declined', 8);
        $booking('pencil');
        $booking('waitlisted');
        $booking('approved', 1, '2025-12-01');

        $this->assertSame(['total' => 7, 'approved' => 3, 'declined' => 1, 'waiting' => 1, 'waitlisted' => 1, 'answer_minutes' => 300], $this->analytics(2026)['requests']);
        $this->assertSame(8, $this->analytics()['requests']['total']);
    }

    public function test_an_empty_system_has_nothing_to_rank(): void
    {
        $all = $this->analytics();

        $this->assertSame([], $all['years']);
        $this->assertNull($all['since']);
        $this->assertSame(0, $all['schedule']['total']);
        $this->assertNull($all['requests']['answer_minutes']);
        $this->assertSame(array_fill(0, 12, 0), $all['months']);
    }

    // People will ask the assistant and then look at this page.
    public function test_the_assistant_gives_the_same_totals(): void
    {
        foreach (range(1, 25) as $i) {
            $this->event('2026-03-02', ['department' => 'College of Arts and Sciences']);
            $this->event('2026-04-02', ['department' => 'CAS', 'venue_id' => $this->som->id]);
        }
        $this->event('2026-04-02', ['department' => 'CAS', 'venue_id' => $this->som->id, 'status' => 'cancelled']);
        $this->event('2026-04-03', ['department' => 'Guidance']);

        $said = (string) (new SearchSchedule($this->officer))->handle(new Request(['from' => '2026-01-01', 'to' => '2026-12-31']));

        $this->assertStringStartsWith('52 found', $said);
        $this->assertStringContainsString('The 51 confirmed ones (not cancelled, not only pencil booked), by venue: University Hall 26; SOM MPH 25', $said);
        $this->assertStringContainsString('by department: CAS 50; Guidance 1', $said);
        $this->assertSame(50, $this->analytics(2026)['departments']['list'][0]['total']);
    }

    public function test_staff_cannot_see_analytics(): void
    {
        Sanctum::actingAs(User::factory()->staff()->create());

        $this->getJson('/api/analytics')->assertForbidden();
    }
}
