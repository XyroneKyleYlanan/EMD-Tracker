<?php

namespace App\Ai\Tools;

use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

/**
 * The tasks on the person's own My tasks page. Nobody else's are ever given.
 */
class ListTasks extends Lookup
{
    private const OPEN = 40;

    private const DONE = 10;

    public function description(): string
    {
        return 'Lists the tasks assigned to the person who is asking: due date, name, status, priority and event. Open tasks come first, then the ones on hold, then the latest done. It can\'t see anyone else\'s tasks.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): string
    {
        $tasks = Task::with('event')->where('assigned_to', $this->user->id)->orderBy('due_date')->get();
        if ($tasks->isEmpty()) {
            return 'No tasks are assigned to this person.';
        }
        [$done, $left] = $tasks->partition(fn (Task $task) => $task->status === 'done');
        // The same as on My tasks: a cancelled event's tasks are on hold, not work to do.
        [$held, $open] = $left->partition(fn (Task $task) => $task->event->status === 'cancelled');

        return collect($open->isEmpty() ? ['No open tasks.'] : [])
            ->concat($open->take(self::OPEN)->map($this->task(...)))
            ->when($open->count() > self::OPEN, fn ($lines) => $lines->push('And '.($open->count() - self::OPEN).' more open tasks: see the My tasks page.'))
            ->concat($held->take(self::DONE)->map($this->task(...)))
            ->concat($done->reverse()->take(self::DONE)->map($this->task(...)))
            ->join("\n");
    }

    private function task(Task $task): string
    {
        $held = $task->status !== 'done' && $task->event->status === 'cancelled';
        $when = match (true) {
            $held || $task->status === 'done' => '',
            $task->due_date->isToday() => ', today',
            $task->due_date->isPast() => ', overdue',
            default => '',
        };

        return implode(' | ', [
            "due {$this->day($task->due_date)}{$when}",
            $task->name,
            match (true) {
                $task->status === 'done' => 'done',
                $held => 'on hold, the event is cancelled',
                default => str_replace('_', ' ', $task->status).", {$task->priority} priority",
            },
            "for {$task->event->name} on {$this->days($task->event)}",
        ]);
    }
}
