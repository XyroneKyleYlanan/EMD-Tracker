<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Event;

/**
 * Finds which departments an event belongs to. Older events only have a typed
 * name, and the same department was typed in many ways: "College of Nursing",
 * "Nursing", "CON", "CON/CPT".
 */
class DepartmentNames
{
    // Every way to write a department => its id.
    private array $names = [];

    // The ones that are a single word, also found inside a longer text: "CBA - HRDM".
    private array $words = [];

    public function __construct()
    {
        $departments = Department::all();
        // Official names come last, so they win over someone else's other spelling.
        foreach ([fn ($d) => self::split($d->other_names), fn ($d) => array_filter([$d->name, $d->short_name])] as $namesOf) {
            foreach ($departments as $department) {
                foreach ($namesOf($department) as $name) {
                    $this->names[self::plain($name)] = $department->id;
                    $this->words[$name] = $department->id;
                }
            }
        }
    }

    /**
     * @return int[] the departments' ids; more than one for "CBA/COA", none when it isn't on the list
     */
    public function of(Event $event): array
    {
        if ($event->department_id) {
            return [$event->department_id];
        }
        $text = (string) $event->department;
        if ($id = $this->names[self::plain($text)] ?? null) {
            return [$id];
        }
        $found = [];
        foreach (preg_split('~[/,;&+]~', $text) as $part) {
            $id = $this->names[self::plain($part)] ?? null;
            // Capitals count here, or "is" would be the Integrated School.
            $found = [...$found, ...($id ? [$id] : array_values(array_intersect_key($this->words, array_flip(preg_split('/[^\p{L}\p{N}]+/u', $part)))))];
        }

        return array_values(array_unique($found));
    }

    /**
     * @return array<int, int> department id => how many events it has
     */
    public static function eventCounts(): array
    {
        $names = new self;

        return Event::get(['id', 'department', 'department_id'])->flatMap(fn (Event $event) => $names->of($event))->countBy()->all();
    }

    /**
     * @return string[] "Nursing Dept, BSN" as a list, without repeats
     */
    public static function split(?string $names): array
    {
        return collect(explode(',', (string) $names))->map(fn (string $name) => trim($name))->filter()
            ->unique(fn (string $name) => self::plain($name))->values()->all();
    }

    // How two spellings are compared: "College of Nursing" and "nursing" are the same.
    public static function plain(string $name): string
    {
        $name = str_replace('&', ' and ', mb_strtolower($name));

        return preg_replace('/^(college|school) of /', '', trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name)));
    }
}
