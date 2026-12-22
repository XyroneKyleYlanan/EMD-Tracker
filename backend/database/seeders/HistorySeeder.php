<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * About a year and a half of past sample events, so the Analytics page has
 * something to show. All made up; real data is never seeded.
 */
class HistorySeeder extends Seeder
{
    // How many events a month gets, January first, and how likely each weekday is, Monday first.
    private const MONTHS = [14, 22, 18, 14, 16, 10, 8, 18, 26, 22, 20, 10];

    private const WEEKDAYS = [4, 5, 6, 5, 5, 3, 1];

    // [name, department, venue, room/details, start, end, how likely]
    private const EVENTS = [
        ['Research Colloquium', 'CAS', 'University Hall', null, '08:00', '17:00', 5],
        ['Psychology Week', 'College of Arts and Sciences', 'University Hall', null, '09:00', '16:00', 4],
        ['Language Month Program', 'CAS', 'PSB MPH', null, '13:00', '17:00', 3],
        ['Poetry Reading', 'CAS', 'Main Library', null, '14:00', '16:00', 2],
        ['Demo Teaching Day', 'CED', 'IS MPH', null, '08:00', '15:00', 4],
        ['Future Teachers Summit', 'College of Education', 'University Hall', null, '08:00', '17:00', 4],
        ['Storytelling Workshop', 'CED', 'Main Library', null, '09:00', '12:00', 2],
        ['Capping and Pinning Rites', 'College of Nursing', 'University Hall', null, '08:00', '12:00', 3],
        ['Community Health Lecture', 'CON', 'PSB MPH', null, '13:00', '16:00', 3],
        ['First Aid Training', 'CON/CPT', 'NEU Covered Court', null, '08:00', '12:00', 2],
        ['Blood Donation Drive', 'CMT', '2nd Floor Lobby', null, '08:00', '16:00', 2],
        ['Laboratory Safety Seminar', 'College of Medical Technology', 'PSB MPH', null, '09:00', '12:00', 2],
        ['Business Plan Competition', 'CBA', 'SOM MPH', null, '08:00', '17:00', 4],
        ['Entrepreneurs Fair', 'College of Business Administration', 'SOM Building', '504', '09:00', '17:00', 3],
        ['Tax Updates Seminar', 'COA', 'SOM MPH', null, '13:00', '17:00', 3],
        ['Accounting Quiz Night', 'CBA/COA', 'University Hall', null, '15:00', '19:00', 2],
        ['Student Film Showing', 'College of Communication', 'University Hall', null, '13:00', '18:00', 2],
        ['Programming Contest', 'CICS', 'SOM Building', '506', '08:00', '17:00', 3],
        ['Technology Talk', 'College of Informatics and Computing Studies', 'PSB MPH', null, '13:00', '16:00', 2],
        ['Design Exhibit', 'CEA', '2nd Floor Lobby', null, '09:00', '17:00', 2],
        ['Moot Court Competition', 'COL', 'University Hall', null, '13:00', '18:00', 2],
        ['Model United Nations', 'SOIR', 'University Hall', null, '08:00', '17:00', 2],
        ['Movement and Wellness Clinic', 'CPT', 'NEU Covered Court', null, '09:00', '15:00', 1],
        ['Breathing Easy Forum', 'CRT', 'PSB MPH', null, '09:00', '11:00', 1],
        ['Reading Month Culminating Program', 'Integrated School', 'IS MPH', null, '08:00', '11:00', 4],
        ['Family Day', 'IS', 'IS Covered Court', null, '07:00', '15:00', 3],
        ['Field Demonstration', 'IS', 'NEU Open Field', null, '06:00', '10:00', 2],
        ['Leadership Training', 'Office of Student Affairs', 'SOM MPH', null, '08:00', '17:00', 3],
        ['Wellness Check-in', 'Guidance Office', 'IS MPH', null, '09:00', '12:00', 2],
        ['Battalion Formation (training day)', 'NSTP ROTC', 'NEU Open Field', null, '06:00', '12:00', 3],
        ['Choral Concert', 'Center for Culture and the Arts', 'University Hall', null, '18:00', '20:00', 2],
        ['Regional Teachers Conference', 'DepEd Division Office', 'University Hall', null, '08:00', '17:00', 1],
        ['Savings and Investment Talk', 'Partner bank', 'SOM MPH', null, '10:00', '12:00', 1],
    ];

    private const EXTERNAL = ['DepEd Division Office', 'Partner bank'];

    private Randomizer $random;

    public function run(): void
    {
        if (! Event::where('name', 'University Foundation Day')->exists() || Event::count() > 100) {
            throw new RuntimeException('Nothing was added. This only goes into the sample data, and only once.');
        }
        // The same events every time.
        $this->random = new Randomizer(new Mt19937(2026));

        // All or nothing, so a lost connection doesn't leave half of it.
        DB::transaction(function () {
            $events = $this->events();
            Event::insert($events);
            $this->bookings(array_filter($events, fn (array $event) => $event['status'] === 'completed' && $event['event_date'] >= today()->subMonths(4)->toDateString()));
        });
    }

    private function events(): array
    {
        $venues = Venue::pluck('id', 'name');
        $adminId = User::where('role', 'admin')->value('id');
        $last = today()->subDays(21);
        $taken = [];
        foreach (Event::whereNotNull('venue_id')->get() as $event) {
            foreach ($event->event_date->daysUntil($event->end_date ?? $event->event_date) as $day) {
                $taken[$event->venue_id][$day->toDateString()] = true;
            }
        }

        $rows = [];
        for ($month = today()->subMonths(18)->startOfMonth(); $month->lte($last); $month->addMonth()) {
            $days = $month->isSameMonth($last) ? $last->day : $month->daysInMonth;
            $dates = [];
            for ($day = 0; $day < $days; $day++) {
                $date = $month->copy()->addDays($day);
                // Nothing during the Christmas break.
                if (! in_array($date->format('W'), ['52', '53', '01'], true)) {
                    $dates[] = [$date->toDateString(), self::WEEKDAYS[$date->dayOfWeekIso - 1]];
                }
            }
            $wanted = intdiv(self::MONTHS[$month->month - 1] * $days, $month->daysInMonth);
            // One event a day at each venue, so nothing can overlap. A full day is tried again.
            for ($added = 0, $tries = 0; $added < $wanted && $tries < 200; $tries++) {
                [$name, $department, $venue, $details, $start, $end] = $this->pick(self::EVENTS);
                [$date] = $this->pick($dates);
                if (isset($taken[$venues[$venue]][$date])) {
                    continue;
                }
                $taken[$venues[$venue]][$date] = true;
                $added++;
                $number = count($rows) + 1;
                $rows[] = [
                    'name' => $name,
                    'department' => $department,
                    'event_type' => in_array($department, self::EXTERNAL, true) ? 'external' : 'internal',
                    'venue_id' => $venues[$venue],
                    'venue_details' => $details,
                    'event_date' => $date,
                    'event_time' => "{$start}:00",
                    'end_time' => "{$end}:00",
                    'original_date' => $number % 18 === 0 ? Carbon::parse($date)->subWeek()->toDateString() : null,
                    'original_time' => $number % 18 === 0 ? "{$start}:00" : null,
                    'control_number' => sprintf('%s-H%03d', substr($date, 0, 4), $number),
                    'needs_preparation' => false,
                    'status' => $number % 25 === 0 ? 'cancelled' : 'completed',
                    'created_by' => $adminId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        return $rows;
    }

    // The latest events of the departments with accounts were booked online. Now and then
    // another department asked for the same slot, and was declined or never got its turn.
    private function bookings(array $events): void
    {
        $accounts = User::with('department')->where('role', 'department')->whereNotNull('department_id')->get();
        $officerId = User::where('role', 'officer')->value('id');
        $ids = Event::whereIn('control_number', array_column($events, 'control_number'))->pluck('id', 'control_number');

        $rows = [];
        foreach ($accounts as $account) {
            $other = $accounts->firstWhere('department_id', '!=', $account->department_id);
            $booked = array_values(array_filter($events, fn (array $event) => in_array($event['department'], [$account->department->name, $account->department->short_name], true)));
            foreach ($booked as $i => $event) {
                $asked = Carbon::parse($event['event_date'])->subDays($this->random->getInt(10, 35))->setTime($this->random->getInt(8, 16), $this->random->getInt(0, 59));
                $answered = $asked->copy()->addMinutes($this->random->getInt(60, 3 * 24 * 60));
                $rows[] = $approved = [
                    ...array_intersect_key($event, array_flip(['name', 'venue_id', 'venue_details', 'event_date', 'event_time', 'end_time'])),
                    'user_id' => $account->id,
                    'department_id' => $account->department_id,
                    'status' => 'approved',
                    'reason' => null,
                    'answered_by' => $officerId,
                    'answered_at' => $answered,
                    'event_id' => $ids[$event['control_number']],
                    'created_at' => $asked,
                    'updated_at' => $answered,
                ];
                if ($other && $i % 4 === 0) {
                    $rows[] = [...$approved, 'name' => 'Student Assembly', 'user_id' => $other->id, 'department_id' => $other->department_id, 'event_id' => null,
                        ...($i % 8 === 0
                            ? ['status' => 'declined', 'reason' => 'The venue is needed for another event']
                            : ['status' => 'expired', 'answered_by' => null, 'answered_at' => null])];
                }
            }
            Event::whereKey($ids->only(array_column($booked, 'control_number'))->all())->update(['department_id' => $account->department_id]);
        }
        Booking::insert($rows);
    }

    // One row, more often the ones with a higher last number.
    private function pick(array $rows): array
    {
        $left = $this->random->getInt(1, array_sum(array_map(fn (array $row) => end($row), $rows)));
        foreach ($rows as $row) {
            if (($left -= end($row)) <= 0) {
                return $row;
            }
        }
    }
}
