<?php

namespace LuanyCli\Commands;

use LuanyCli\Output\Output;

class ScheduleWorkCommand extends AppCommand
{
    public function name(): string
    {
        return 'schedule:work';
    }

    public function description(): string
    {
        return 'Run the scheduled tasks every minute, without cron (development)';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        self::rejectUnknownOptions($args);
        Output::current()->say('LUANY-SCHEDULE-005', [], 'info');
        $luany = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: 'vendor/bin/luany';
        while (true) { // @phpstan-ignore while.alwaysTrue
            sleep(60 - (int) date('s'));
            // A process of its own each minute, as with cron: it sees the code as it is now.
            passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($luany) . ' schedule:run');
        }
    }
}
