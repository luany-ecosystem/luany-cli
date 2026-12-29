<?php

namespace LuanyCli\Commands;

use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;

class ScheduleListCommand extends AppCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'schedule:list';
    }

    public function description(): string
    {
        return 'List the scheduled tasks and when they run next';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        self::rejectUnknownOptions($args);
        $now   = new \DateTimeImmutable();
        $tasks = array_map(static fn ($task): array => [
            'name' => $task->name, 'cron' => $task->expression(), 'next' => $task->next($now)?->format('Y-m-d H:i T'),
        ], $this->kernel('schedule')->schedule()->tasks());
        $out = Output::current();
        $out->data(['tasks' => $tasks]);
        if ($tasks === []) {
            $out->say('LUANY-SCHEDULE-006', [], 'info');

            return;
        }
        $width = max(array_map(static fn (array $task): int => mb_strlen($task['name']), $tasks));
        $out->line();
        foreach ($tasks as $task) {
            $out->line('  ' . $task['name'] . str_repeat(' ', $width - mb_strlen($task['name'])) . "  \033[36m" . str_pad($task['cron'], 14) . "\033[0m  " . ($task['next'] ?? '—'));
        }
        $out->line();
    }
}
