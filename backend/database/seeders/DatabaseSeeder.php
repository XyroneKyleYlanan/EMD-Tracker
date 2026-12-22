<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Document;
use App\Models\Event;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use App\Models\Venue;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(VenueSeeder::class);
        $this->call(DepartmentSeeder::class);
        $venue = fn (string $name) => Venue::where('name', $name)->value('id');

        // The demo password is in the README, so online it would let anyone in.
        // There every account gets an address in one real inbox
        // (admin@emd.test becomes name+admin@gmail.com) and a password typed here.
        $inbox = config('app.demo_inbox');
        $email = fn (string $demo) => $inbox ? str_replace('@', '+'.strstr($demo, '@', true).'@', $inbox) : $demo;
        $password = Hash::make($inbox ? $this->typedPassword() : 'password123');

        $admin = User::create([
            'name' => 'EMD Administrator',
            'email' => $email('admin@emd.test'),
            'password' => $password,
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $officer1 = User::create([
            'name' => 'Maria Santos',
            'email' => $email('maria.officer@emd.test'),
            'password' => $password,
            'role' => 'officer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        User::create([
            'name' => 'Juan Dela Cruz',
            'email' => $email('juan.officer@emd.test'),
            'password' => $password,
            'role' => 'officer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Two departments, so one can wait for a slot the other holds.
        foreach (['CAS', 'CED'] as $short) {
            User::create([
                'name' => "{$short} Secretary",
                'email' => $email(strtolower($short).'@emd.test'),
                'password' => $password,
                'role' => 'department',
                'department_id' => Department::where('short_name', $short)->value('id'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
        }

        $staffData = [
            ['Anna Reyes', 'anna.staff@emd.test'],
            ['Mark Tan', 'mark.staff@emd.test'],
            ['Joy Garcia', 'joy.staff@emd.test'],
            ['Paolo Cruz', 'paolo.staff@emd.test'],
            ['Liza Ramos', 'liza.staff@emd.test'],
            ['Ben Aquino', 'ben.staff@emd.test'],
            ['Carla Lim', 'carla.staff@emd.test'],
        ];

        $staff = [];
        foreach ($staffData as [$name, $address]) {
            $staff[] = User::create([
                'name' => $name,
                'email' => $email($address),
                'password' => $password,
                'role' => 'staff',
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
        }

        // Event 1: COMPLETED (past) — University Foundation Day
        $foundation = Event::create([
            'name' => 'University Foundation Day',
            'description' => 'Annual celebration of NEU\'s founding anniversary.',
            'department' => 'Office of the President',
            'venue_id' => $venue('NEU Open Field'),
            'event_date' => now()->subDays(20)->toDateString(),
            'event_time' => '08:00:00',
            'end_time' => '12:00:00',
            'needs_preparation' => true,
            'status' => 'completed',
            'created_by' => $admin->id,
        ]);
        $this->makeTasks($foundation->id, [
            ['Book main hall', 'done', 'high', $staff[0]->id, -25],
            ['Print programs', 'done', 'medium', $staff[1]->id, -23],
            ['Coordinate guests', 'done', 'high', $staff[2]->id, -22],
            ['Sound system setup', 'done', 'medium', $staff[0]->id, -21],
        ]);

        // Event 2: AT RISK (YELLOW) — Freshmen Orientation, 14 days away, 3 of 5 tasks done (60%), all assigned.
        // Marking one more task done pushes it to 80% and it turns GREEN live (used in the demo).
        $orientation = Event::create([
            'name' => 'Freshmen Orientation 2026',
            'description' => 'Welcome orientation for incoming first-year students.',
            'department' => 'Office of Student Affairs',
            'venue_id' => $venue('University Hall'),
            'event_date' => now()->addDays(14)->toDateString(),
            'event_time' => '09:00:00',
            'end_time' => '12:00:00',
            'needs_preparation' => true,
            'status' => 'upcoming',
            'created_by' => $admin->id,
        ]);
        $this->makeTasks($orientation->id, [
            ['Prepare welcome kits', 'done', 'medium', $staff[0]->id, 10],
            ['Invite keynote speaker', 'done', 'high', $staff[3]->id, 7],
            ['Reserve auditorium', 'done', 'high', $staff[4]->id, 5],
            ['Print ID lanyards', 'in_progress', 'low', $staff[0]->id, 12],
            ['Setup registration booth', 'pending', 'medium', $staff[3]->id, 13],
        ]);

        // Event 3: AT RISK (YELLOW) — Sports Fest, 5 days away
        $sportsFest = Event::create([
            'name' => 'Sports Fest Opening Ceremony',
            'description' => 'Annual inter-college sports festival kickoff.',
            'department' => 'Physical Education Department',
            'venue_id' => $venue('NEU Covered Court'),
            'event_date' => now()->addDays(5)->toDateString(),
            'event_time' => '14:00:00',
            'end_time' => '18:00:00',
            'needs_preparation' => true,
            'status' => 'upcoming',
            'created_by' => $admin->id,
        ]);
        $this->makeTasks($sportsFest->id, [
            ['Coordinate with college reps', 'done', 'high', $staff[1]->id, 2],
            ['Print event tarpaulins', 'done', 'medium', $staff[5]->id, 3],
            ['Rent sound equipment', 'in_progress', 'high', $staff[1]->id, 4],
            ['Brief torch bearers', 'pending', 'medium', null, 4],
            ['Arrange refreshments', 'pending', 'low', $staff[5]->id, 4],
        ]);

        // Event 4: CRITICAL (RED) — Faculty Recognition Night, 1 day away, barely started
        $facultyNight = Event::create([
            'name' => 'Faculty Recognition Night',
            'description' => 'Annual awards ceremony honoring outstanding faculty members.',
            'department' => 'Human Resources',
            'venue_id' => $venue('PSB MPH'),
            'event_date' => now()->addDays(1)->toDateString(),
            'event_time' => '18:00:00',
            'end_time' => '21:00:00',
            'needs_preparation' => true,
            'status' => 'upcoming',
            'created_by' => $admin->id,
        ]);
        $this->makeTasks($facultyNight->id, [
            ['Print awardee certificates', 'pending', 'high', $staff[6]->id, 1],
            ['Confirm dinner catering', 'pending', 'high', null, 1],
            ['Setup stage decor', 'pending', 'medium', null, 1],
            ['Brief emcees', 'pending', 'medium', null, 1],
        ]);

        // Event 5: YELLOW (edge case — 0 tasks) — Inter-College Quiz Bee
        $quizBee = Event::create([
            'name' => 'Inter-College Quiz Bee',
            'description' => 'Annual academic competition between colleges.',
            'department' => 'Academic Affairs',
            'venue_id' => $venue('SOM MPH'),
            'event_date' => now()->addDays(30)->toDateString(),
            'event_time' => '13:00:00',
            'end_time' => '17:00:00',
            'needs_preparation' => true,
            'status' => 'upcoming',
            'created_by' => $admin->id,
        ]);

        // Uploaded files aren't committed, so generate the sample document's file here.
        $samplePath = 'documents/sample/foundation-day-program.pdf';
        Storage::put($samplePath, Pdf::loadHTML(
            '<h1>University Foundation Day</h1>'
            .'<p>NEU Open Field &middot; 8:00 AM</p>'
            .'<ol><li>Opening prayer and national anthem</li><li>Welcome remarks</li>'
            .'<li>Founding anniversary address</li><li>Awarding of loyalty service awards</li>'
            .'<li>Closing remarks</li></ol>'
        )->output());

        Document::create([
            'event_id' => $foundation->id,
            'uploaded_by' => $officer1->id,
            'file_name' => 'foundation-day-program.pdf',
            'file_path' => $samplePath,
            'file_size' => Storage::size($samplePath),
            'mime_type' => 'application/pdf',
        ]);

        $this->call(ScheduleSeeder::class);
        $this->call(HistorySeeder::class);

        Setting::set('school_year_start_month', '8');
        Setting::set('school_year_end_month', '5');
        Setting::set('current_school_year', '2025-2026');
    }

    private function typedPassword(): string
    {
        while (true) {
            $password = (string) $this->command->secret('Password for every sample account (at least 8 characters, not shown while you type)');
            if ($password === 'password123') {
                $this->command->error('That one is public on GitHub. Choose another.');
            } elseif (strlen($password) < 8) {
                $this->command->error('Use at least 8 characters.');
            } elseif ($this->command->secret('Type it again') !== $password) {
                $this->command->error('The two didn\'t match. Try again.');
            } else {
                return $password;
            }
        }
    }

    private function makeTasks(int $eventId, array $tasks): void
    {
        foreach ($tasks as [$name, $status, $priority, $assignedTo, $dueDateOffset]) {
            Task::create([
                'event_id' => $eventId,
                'name' => $name,
                'due_date' => now()->addDays($dueDateOffset)->toDateString(),
                'status' => $status,
                'priority' => $priority,
                'assigned_to' => $assignedTo,
            ]);
        }
    }
}
