<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DepartmentTest extends TestCase
{
    use RefreshDatabase;

    private Department $cas;

    private Department $nursing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cas = Department::create(['name' => 'College of Arts and Sciences', 'short_name' => 'CAS']);
        $this->nursing = Department::create(['name' => 'College of Nursing', 'short_name' => 'CON']);
    }

    public function test_everyone_sees_the_list_but_only_the_admin_changes_it(): void
    {
        Department::create(['name' => 'Old Office', 'is_active' => false]);

        foreach (['officer', 'staff'] as $role) {
            Sanctum::actingAs(User::factory()->{$role}()->create());
            $this->assertSame(
                ['College of Arts and Sciences', 'College of Nursing'],
                array_column($this->getJson('/api/departments')->assertOk()->json('departments'), 'name'),
                'hidden ones are left out',
            );
            $this->postJson('/api/departments', ['name' => 'X'])->assertForbidden();
            $this->putJson("/api/departments/{$this->cas->id}", ['name' => 'X'])->assertForbidden();
            $this->deleteJson("/api/departments/{$this->cas->id}")->assertForbidden();
            $this->postJson("/api/departments/{$this->cas->id}/merge", ['into_id' => $this->nursing->id])->assertForbidden();
        }

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->assertCount(3, $this->getJson('/api/departments')->json('departments'), 'the admin also sees hidden ones');
        $this->postJson('/api/departments', ['name' => 'College of Law', 'short_name' => 'COL'])->assertCreated()->assertJsonPath('department.short_name', 'COL');
        $this->postJson('/api/departments', ['name' => 'College of Law'])->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_other_spellings_belong_to_one_department(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $save = fn (Department $to, ?string $names) => $this->putJson("/api/departments/{$to->id}", ['other_names' => $names]);

        $save($this->nursing, ' Nursing Dept,, BSN ,bsn')->assertOk()->assertJsonPath('department.other_names', 'Nursing Dept, BSN');
        $this->assertSame('Nursing Dept, BSN', $this->getJson('/api/departments')->json('departments.1.other_names'));

        foreach (['bsn', 'CON', 'College of Nursing', 'nursing'] as $taken) {
            $save($this->cas, "Arts, {$taken}")->assertStatus(422)->assertJsonPath('errors.other_names.0', "\"{$taken}\" already belongs to College of Nursing.");
        }
        $save($this->nursing, '')->assertOk()->assertJsonPath('department.other_names', null);
        $save($this->cas, 'BSN')->assertOk();
    }

    public function test_events_that_only_have_a_typed_name_count_too(): void
    {
        Event::factory()->create(['department' => 'Nursing']);
        Event::factory()->create(['department' => 'CAS/CON']);
        Event::factory()->create(['department' => 'Guidance']);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->assertSame([1, 2], array_column($this->getJson('/api/departments')->json('departments'), 'events_count'));
        $this->deleteJson("/api/departments/{$this->cas->id}")->assertStatus(422);
        $this->assertModelExists($this->cas);
    }

    public function test_a_merged_department_leaves_its_names_behind(): void
    {
        $old = Department::create(['name' => 'Nursing Department', 'short_name' => 'ND', 'other_names' => 'BSN']);
        $this->nursing->update(['other_names' => 'Nursing Office']);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson("/api/departments/{$old->id}/merge", ['into_id' => $this->nursing->id])->assertOk();

        $this->assertSame('Nursing Office, Nursing Department, ND, BSN', $this->nursing->fresh()->other_names);
    }

    public function test_an_events_department_follows_the_list(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $event = [
            'name' => 'Research Forum', 'event_date' => today()->addDays(9)->toDateString(), 'venue_details' => 'Lobby',
            'department_id' => $this->cas->id,
        ];
        $id = $this->postJson('/api/events', $event)->assertCreated()->assertJsonPath('event.department', 'CAS')->json('event.id');

        $this->putJson("/api/departments/{$this->cas->id}", ['name' => 'College of Arts and Sciences', 'short_name' => 'CAS Main'])->assertOk();
        $this->assertSame('CAS Main', Event::find($id)->department, 'a new name shows on its events');

        // Outside organizers, and old events, keep typed text.
        $this->putJson("/api/events/{$id}", ['department_id' => null, 'department' => 'Rotary Club'])->assertOk()->assertJsonPath('event.department', 'Rotary Club');
        $this->assertNull(Event::find($id)->department_id);

        $this->nursing->update(['is_active' => false]);
        $this->postJson('/api/events', [...$event, 'department_id' => $this->nursing->id])->assertStatus(422)->assertJsonValidationErrors('department_id');
    }

    public function test_merging_moves_accounts_and_events(): void
    {
        $duplicate = Department::create(['name' => 'Nursing']);
        $account = User::factory()->department($duplicate)->create();
        $event = Event::factory()->create(['department_id' => $duplicate->id, 'department' => 'Nursing']);

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->deleteJson("/api/departments/{$duplicate->id}")->assertStatus(422);
        $this->postJson("/api/departments/{$duplicate->id}/merge", ['into_id' => $duplicate->id])->assertStatus(422);
        $this->postJson("/api/departments/{$duplicate->id}/merge", ['into_id' => $this->nursing->id])->assertOk();

        $this->assertSame($this->nursing->id, $account->fresh()->department_id);
        $this->assertSame([$this->nursing->id, 'CON'], [$event->fresh()->department_id, $event->fresh()->department]);
        $this->assertNull(Department::find($duplicate->id));

        $this->deleteJson("/api/departments/{$this->cas->id}")->assertOk();
    }

    public function test_a_department_account_needs_a_department(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $account = ['name' => 'CAS Secretary', 'email' => 'cas@emd.test', 'password' => 'password123', 'role' => 'department'];

        $this->postJson('/api/users', $account)->assertStatus(422)->assertJsonValidationErrors('department_id');
        $id = $this->postJson('/api/users', [...$account, 'department_id' => $this->cas->id])->assertCreated()
            ->assertJsonPath('user.department.short_name', 'CAS')->json('user.id');

        // Only this role has a department.
        $this->putJson("/api/users/{$id}", ['role' => 'staff'])->assertOk()->assertJsonPath('user.department', null);
        $this->putJson("/api/users/{$id}", ['role' => 'department'])->assertStatus(422)->assertJsonValidationErrors('department_id');
        $this->putJson("/api/users/{$id}", ['role' => 'department', 'department_id' => $this->nursing->id])->assertOk();
        $this->putJson("/api/users/{$id}", ['name' => 'New Secretary'])->assertOk()->assertJsonPath('user.department.short_name', 'CON');
    }
}
