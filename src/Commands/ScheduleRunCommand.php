<?php

namespace LuanyCli\Commands;

use LuanyCli\Output\Output;

class ScheduleRunCommand extends AppCommand
{
    public function name(): string
    {
        return 'schedule:run';
    }

    public function description(): string
    {
        return 'Run the scheduled tasks that are due now (called by cron every minute)';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        self::rejectUnknownOptions($args);
        $out = Output::current();
        $out->compact();
        $failed = $this->kernel('schedule')->schedule()->run(new \DateTimeImmutable(), self::report($out));
        if ($failed > 0) {
            exit(1);
        }
    }

    /** @return \Closure(string, object, ?\Throwable, float): void */
    public static function report(Output $out): \Closure
    {
        return static function (string $event, object $task, ?\Throwable $error, float $seconds) use ($out): void {
            [$code, $level] = match ($event) {
                'done'    => ['LUANY-SCHEDULE-001', 'success'],
                'skipped' => ['LUANY-SCHEDULE-002', 'info'],
                'running' => ['LUANY-SCHEDULE-003', 'info'],
                default   => ['LUANY-SCHEDULE-004', 'error'],
            };
            $out->say($code, ['time' => date('H:i:s'), 'task' => (string) $task->name, 'ms' => (int) round($seconds * 1000), 'error' => $error === null ? '' : $error::class . ': ' . $error->getMessage()], $level);
        };
    }
}
