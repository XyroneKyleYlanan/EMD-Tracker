<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Event;
use App\Models\Task;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Whatever is typed or sent, the answer says what's wrong. Never "Server Error".
 */
class StrangeInputTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->admin = User::factory()->admin()->create());
    }

    public function test_a_very_long_description_is_refused(): void
    {
        $event = Event::factory()->create();
        $task = Task::factory()->create(['event_id' => $event->id]);
        $long = ['description' => str_repeat('x', 70000)];

        $this->putJson("/api/events/{$event->id}", $long)->assertJsonValidationErrors('description');
        $this->putJson("/api/tasks/{$task->id}", $long)->assertJsonValidationErrors('description');
        $this->postJson('/api/events', ['name' => 'Long', 'venue_details' => 'Lobby', 'event_date' => '2027-01-20', ...$long])->assertJsonValidationErrors('description');
        $this->postJson("/api/events/{$event->id}/tasks", ['name' => 'Long', 'due_date' => '2027-01-20', ...$long])->assertJsonValidationErrors('description');
    }

    public function test_dates_and_times_of_any_shape_are_refused(): void
    {
        $slot = ['name' => 'Odd', 'venue_id' => Venue::create(['name' => 'University Hall'])->id, 'event_date' => '2027-06-01', 'event_time' => '08:00', 'end_time' => '09:00'];
        $event = Event::factory()->create();
        $department = User::factory()->create(['role' => 'department', 'department_id' => Department::create(['name' => 'College of Law'])->id]);

        foreach (['event_date' => ['99999-01-01', ['x'], 1.5e20], 'end_date' => [['x'], 1.5e20], 'event_time' => ["08\0:00", 1.5e20, ['x']], 'end_time' => ["09\0:00", 1.5e20]] as $field => $values) {
            foreach ($values as $value) {
                $this->actingAs($this->admin)->postJson('/api/events', [...$slot, $field => $value])->assertJsonValidationErrors($field);
                $this->putJson("/api/events/{$event->id}", [...$slot, $field => $value])->assertJsonValidationErrors($field);
                $this->actingAs($department)->postJson('/api/bookings', [...$slot, $field => $value])->assertJsonValidationErrors($field);
            }
        }
        $this->actingAs($this->admin)->postJson("/api/events/{$event->id}/tasks", ['name' => 'Odd', 'due_date' => '99999-01-01'])->assertJsonValidationErrors('due_date');
    }

    public function test_a_list_where_text_belongs_is_refused(): void
    {
        $person = User::factory()->create();

        $this->postJson('/api/departments', ['name' => 'Law', 'other_names' => ['x']])->assertJsonValidationErrors('other_names');
        $this->postJson('/api/users', ['name' => 'Ana', 'email' => 'ana@emd.test', 'password' => 'abcdefgh', 'role' => ['staff']])->assertJsonValidationErrors('role');
        $this->putJson("/api/users/{$person->id}", ['role' => ['staff']])->assertJsonValidationErrors('role');
    }

    // Two people adding the same account at the same moment both pass the "already used" check.
    public function test_the_same_thing_saved_twice_at_once_says_so(): void
    {
        User::creating(fn (User $user) => DB::table('users')->insert(['name' => 'First', 'email' => $user->email, 'password' => 'x', 'role' => 'staff']));

        $this->postJson('/api/users', ['name' => 'Second', 'email' => 'ana@emd.test', 'password' => 'abcdefgh', 'role' => 'staff'])
            ->assertStatus(409)->assertJson(['message' => 'Someone just saved the same thing. Refresh the page to see it.']);
    }
}
