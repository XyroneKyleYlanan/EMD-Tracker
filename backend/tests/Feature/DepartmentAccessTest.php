<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Department;
use App\Models\Document;
use App\Models\Event;
use App\Models\Task;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * What an account from another department can and can't reach. The server
 * decides; hiding a page is never the only check.
 */
class DepartmentAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $account;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->account = User::factory()->department(Department::create(['name' => 'College of Nursing', 'short_name' => 'CON']))->create();
        $venue = Venue::create(['name' => 'PSB MPH', 'building_id' => Building::create(['name' => 'PSB', 'color' => '#B6D7A8'])->id]);
        $this->event = Event::factory()->inDays(5)->create([
            'name' => 'Board Meeting', 'venue_id' => $venue->id, 'venue_details' => null,
            'remarks' => 'Private note', 'control_number' => '260041',
        ]);
    }

    public function test_office_pages_are_closed_to_departments(): void
    {
        $task = Task::factory()->create(['event_id' => $this->event->id, 'assigned_to' => User::factory()->staff()->create()->id]);
        $document = Document::create([
            'event_id' => $this->event->id, 'uploaded_by' => $this->event->created_by, 'file_name' => 'a.pdf',
            'file_path' => 'documents/a.pdf', 'file_size' => 1, 'mime_type' => 'application/pdf',
        ]);
        $id = $this->event->id;

        Sanctum::actingAs($this->account);
        foreach ([
            ['get', '/api/events'], ['get', "/api/events/{$id}"], ['get', "/api/events/{$id}/tasks"],
            ['get', "/api/events/{$id}/documents"], ['get', "/api/events/{$id}/report"], ['get', "/api/documents/{$document->id}/download"],
            ['get', '/api/my-tasks'], ['patch', "/api/tasks/{$task->id}/status"], ['get', '/api/analytics'], ['get', '/api/schedule/export'],
            ['get', '/api/users'], ['post', '/api/events'], ['put', "/api/events/{$id}"], ['delete', "/api/events/{$id}"],
            ['post', "/api/events/{$id}/tasks"], ['post', "/api/events/{$id}/documents"], ['post', '/api/venues'], ['post', '/api/departments'],
            ['get', '/api/dashboard/admin'], ['get', '/api/dashboard/officer'], ['get', '/api/dashboard/staff'], ['get', '/api/event-clashes'],
        ] as [$method, $url]) {
            $this->json($method, $url, ['status' => 'done'])->assertForbidden();
        }
        $this->assertNotSame('done', $task->fresh()->status);
    }

    public function test_departments_get_a_short_version_of_the_schedule(): void
    {
        Sanctum::actingAs($this->account);
        $row = $this->getJson('/api/schedule?year='.today()->addDays(5)->year)->assertOk()->json('events.0');

        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'department', 'event_date', 'end_date', 'event_time', 'end_time', 'location', 'venue', 'building', 'status', 'ongoing'],
            array_keys($row),
        );
        $this->assertSame('Board Meeting', $row['name']);

        $this->getJson('/api/venues')->assertOk();
        $this->getJson('/api/departments')->assertOk();
        $this->getJson('/api/me')->assertOk()->assertJsonPath('user.department.short_name', 'CON');
    }

    public function test_office_tasks_cannot_go_to_a_department_account(): void
    {
        Sanctum::actingAs(User::factory()->officer()->create());
        $task = ['name' => 'Set up', 'due_date' => today()->addDays(2)->toDateString(), 'assigned_to' => $this->account->id];

        $this->postJson("/api/events/{$this->event->id}/tasks", $task)->assertStatus(422)->assertJsonValidationErrors('assigned_to');
    }
}
