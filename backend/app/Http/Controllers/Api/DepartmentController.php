<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Department;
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

        return response()->json(['departments' => $request->user()->isAdmin()
            ? $departments->withCount(['events', 'users'])->get(['id', 'name', 'short_name', 'is_active'])
            : $departments->where('is_active', true)->get(['id', 'name', 'short_name']),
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
        if ($department->events()->exists() || $department->users()->exists() || $department->bookings()->exists()) {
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
            $department->delete();
        });

        return response()->json(['message' => "Merged into {$into->name}."]);
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        return $request->validate([
            'name' => [$department ? 'sometimes' : 'required', 'string', 'max:255', Rule::unique('departments', 'name')->ignore($department)],
            'short_name' => ['nullable', 'string', 'max:50'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'name.unique' => 'That department is already in the list.',
        ]);
    }
}
