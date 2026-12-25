<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Services\DepartmentNames;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The managed list of departments. Everyone can choose from it; only the admin
 * changes it.
 */
class DepartmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $departments = Department::orderBy('name');
        if (! $request->user()->isAdmin()) {
            return response()->json(['departments' => $departments->where('is_active', true)->get(['id', 'name', 'short_name'])]);
        }
        $events = DepartmentNames::eventCounts();

        return response()->json(['departments' => $departments->withCount('users')->get(['id', 'name', 'short_name', 'other_names', 'is_active'])
            ->each(fn (Department $department) => $department->setAttribute('events_count', $events[$department->id] ?? 0)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['department' => Department::create($this->validated($request))], 201);
    }

    public function update(Request $request, Department $department): JsonResponse
    {
        $department->update($this->validated($request, $department));

        return response()->json(['department' => $department]);
    }

    // One that's in use is merged or hidden instead, so its events and accounts keep a department.
    public function destroy(Department $department): JsonResponse
    {
        if (isset(DepartmentNames::eventCounts()[$department->id]) || $department->users()->exists() || $department->bookings()->exists()) {
            return response()->json([
                'message' => 'This department has events, bookings or accounts. Merge it into another department, or hide it.',
            ], 422);
        }

        $department->delete();

        return response()->json(['message' => 'Department deleted.']);
    }

    // Fix duplicates such as "Nursing" and "College of Nursing".
    public function merge(Request $request, Department $department): JsonResponse
    {
        $data = $request->validate([
            'into_id' => ['required', 'integer', 'exists:departments,id', Rule::notIn([$department->id])],
        ], [
            'into_id.not_in' => 'Choose a different department to merge into.',
        ]);
        $into = Department::findOrFail($data['into_id']);

        DB::transaction(function () use ($department, $into) {
            $department->events()->update(['department_id' => $into->id, 'department' => $into->label()]);
            $department->users()->update(['department_id' => $into->id]);
            $department->bookings()->update(['department_id' => $into->id]);
            // Older events only have the typed name, so it has to be remembered.
            $names = array_filter([$into->other_names, $department->name, $department->short_name, $department->other_names]);
            $department->delete();
            $into->update(['other_names' => implode(', ', DepartmentNames::split(implode(',', $names)))]);
        });

        return response()->json(['message' => "Merged into {$into->name}."]);
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        $data = $request->validate([
            'name' => [$department ? 'sometimes' : 'required', 'string', 'max:255', Rule::unique('departments', 'name')->ignore($department)],
            'short_name' => ['nullable', 'string', 'max:50'],
            'other_names' => ['bail', 'nullable', 'string', 'max:1000', function (string $field, string $names, Closure $fail) use ($department) {
                $others = Department::whereKeyNot($department?->id)->get();
                foreach (DepartmentNames::split($names) as $name) {
                    $owner = $others->first(fn (Department $other) => in_array(DepartmentNames::plain($name), array_map(
                        DepartmentNames::plain(...), [$other->name, (string) $other->short_name, ...DepartmentNames::split($other->other_names)],
                    ), true));
                    if ($owner) {
                        $fail("\"{$name}\" already belongs to {$owner->name}.");

                        return;
                    }
                }
            }],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'name.unique' => 'That department is already in the list.',
        ]);
        if (isset($data['other_names'])) {
            $data['other_names'] = implode(', ', DepartmentNames::split($data['other_names'])) ?: null;
        }

        return $data;
    }
}
