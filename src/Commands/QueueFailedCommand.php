<?php

namespace LuanyCli\Commands;

use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;

class QueueFailedCommand extends AppCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'queue:failed';
    }

    public function description(): string
    {
        return 'List the jobs that failed';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        self::rejectUnknownOptions($args, ['--limit=']);
        $jobs = $this->queue()->failed(self::number($args, '--limit', 50, 1));
        $out  = Output::current();
        $out->data(['failed' => $jobs]);
        if ($jobs === []) {
            $out->say('LUANY-QUEUE-008');

            return;
        }
        $out->line();
        foreach ($jobs as $job) {
            $out->line("  \033[31m{$job['id']}\033[0m  " . date('Y-m-d H:i:s', $job['failed_at']) . "  {$job['queue']}  \033[1m{$job['name']}\033[0m");
            $out->line('     ' . strtok($job['error'], "\n"));
        }
        $out->say('LUANY-QUEUE-009', ['count' => count($jobs)], 'info');
    }
}
