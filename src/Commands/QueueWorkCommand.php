<?php

namespace LuanyCli\Commands;

use LuanyCli\Output\Output;
use LuanyCli\Support\Text;

class QueueWorkCommand extends AppCommand
{
    public function name(): string
    {
        return 'queue:work';
    }

    public function description(): string
    {
        return 'Run the jobs of the queue';
    }

    private const OPTIONS = ['--queue=', '--once', '--stop-when-empty', '--sleep=', '--max-jobs=', '--max-time=', '--memory='];

    public function help(): string
    {
        return "\n" . Text::t(<<<'TEXT'
              luany queue:work

              Run the jobs that dispatch() left in the database, until it is stopped.

              --queue=high,default   queues to work on, the first ones first
              --once                 one job, then stop
              --stop-when-empty      stop when there is nothing to do
              --sleep=1              seconds to wait when there is nothing to do
              --max-jobs=0           stop after this many jobs (0: no limit)
              --max-time=0           stop after this many seconds (0: no limit)
              --memory=128           stop above this many MB
            TEXT) . "\n\n";
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        self::rejectUnknownOptions($args, self::OPTIONS);
        $queues = array_values(array_filter(array_map('trim', explode(',', self::option($args, '--queue') ?? 'default')), static fn (string $name): bool => $name !== ''));
        $sleep  = self::number($args, '--sleep', 1, 1);
        $jobs   = in_array('--once', $args, true) ? 1 : self::number($args, '--max-jobs', 0);
        $time   = self::number($args, '--max-time', 0);
        $memory = self::number($args, '--memory', 128, 16);
        $empty  = in_array('--once', $args, true) || in_array('--stop-when-empty', $args, true);

        $out    = Output::current();
        $kernel = $this->kernel();
        $this->checkTables();
        $out->compact();
        $worker = $kernel->queueWorker(static function (string $event, object $job, ?\Throwable $error, float $seconds) use ($out): void {
            [$code, $level] = match ($event) {
                'done'  => ['LUANY-QUEUE-001', 'success'],
                'retry' => ['LUANY-QUEUE-002', 'warning'],
                default => ['LUANY-QUEUE-003', 'error'],
            };
            $out->say($code, [
                'time' => date('H:i:s'), 'job' => (string) $job->name, 'ms' => (int) round($seconds * 1000),
                'attempt' => (int) $job->attempt, 'tries' => (int) $job->tries, 'error' => $error === null ? '' : $error::class . ': ' . $error->getMessage(),
            ], $level);
        });
        if (!function_exists('pcntl_alarm')) {
            $out->say('LUANY-QUEUE-004', [], 'warning');
        }
        $out->say('LUANY-QUEUE-005', ['queues' => implode(', ', $queues)], 'info');
        $worker->work($queues ?: ['default'], $empty, $sleep, $jobs, $time, $memory);
    }
}
