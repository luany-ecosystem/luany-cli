<?php

namespace LuanyCli\Commands;

use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;

class QueueRestartCommand extends AppCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'queue:restart';
    }

    public function description(): string
    {
        return 'Make the workers stop after their current job (after a deploy)';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        self::rejectUnknownOptions($args);
        $out = Output::current();
        if (!$out->dryRun) {
            $this->kernel()->restartQueueWorkers();
        }
        $out->say($out->dryRun ? 'LUANY-QUEUE-007' : 'LUANY-QUEUE-006', [], $out->dryRun ? 'info' : 'success');
    }
}
