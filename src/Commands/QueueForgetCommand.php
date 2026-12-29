<?php

namespace LuanyCli\Commands;

use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;

class QueueForgetCommand extends AppCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'queue:forget';
    }

    public function description(): string
    {
        return 'Delete failed jobs (an id, or all)';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        self::rejectUnknownOptions($args);
        $id = $args[0] ?? throw CommandError::usage('queue:forget <id|all>', 'queue:forget all');
        $queue = $this->queue();
        $out   = Output::current();
        $all   = in_array($id, ['all', 'todos'], true);
        if ($out->dryRun) {
            $failed = array_filter($queue->failed(PHP_INT_MAX), static fn (array $job): bool => $all || $job['id'] === $id);
            $out->data(['count' => count($failed)]);
            $out->say('LUANY-QUEUE-013', ['count' => count($failed)], 'info');

            return;
        }
        $count = $queue->forget($all ? null : $id);
        $out->data(['count' => $count]);
        if ($count === 0 && !$all) {
            throw new CommandError('LUANY-QUEUE-014', ['id' => $id], 'luany queue:failed');
        }
        $out->say('LUANY-QUEUE-012', ['count' => $count]);
    }
}
