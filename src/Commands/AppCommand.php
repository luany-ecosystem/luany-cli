<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Env;
use LuanyCli\Output\CommandError;
use LuanyCli\Support\MigrationFinder;
use LuanyCli\Support\Text;

/** A command that works with the services of the application. */
abstract class AppCommand extends BaseCommand
{
    /** The application's HTTP Kernel, started. $method is what this command needs from it. */
    protected function kernel(string $method = 'queueWorker'): \Luany\Framework\Http\Kernel
    {
        $base = Env::basePath();
        if (!is_file($base . '/bootstrap/app.php')) {
            throw new CommandError('LUANY-APP-001');
        }
        $app    = (static fn (string $file) => require $file)($base . '/bootstrap/app.php');
        $kernel = is_object($app) && method_exists($app, 'make') ? $app->make('Luany\\Framework\\Http\\Kernel') : null;
        if (!$kernel instanceof \Luany\Framework\Http\Kernel || !method_exists($kernel, $method)) {
            throw new CommandError('LUANY-APP-002', ['command' => $this->name()], 'composer update luany/framework');
        }
        $kernel->boot();

        return $kernel;
    }

    protected function queue(): \Luany\Framework\Queue\DatabaseQueue
    {
        $this->kernel();

        return $this->checkTables();
    }

    /** The queue of the application that has started, if its tables exist. */
    protected function checkTables(): \Luany\Framework\Queue\DatabaseQueue
    {
        $queue = app('queue.database');
        \assert($queue instanceof \Luany\Framework\Queue\DatabaseQueue);
        try {
            $queue->failed(1);
            $queue->count();
        } catch (\Throwable $e) {
            if (self::isMissingTable($e)) {
                // After a git clone or a deploy the migration is there and has not run.
                $created = MigrationFinder::find(Env::basePath() . '/database/migrations', 'create_jobs_table') !== null;
                throw new CommandError('LUANY-QUEUE-016', [], $created ? 'luany migrate' : 'luany queue:table && luany migrate');
            }
            throw self::connectionError() ?? $e;
        }

        return $queue;
    }

    /** Why the application cannot open its database, or null if it can. */
    private static function connectionError(): ?CommandError
    {
        try {
            app(app()->has('connection') ? 'connection' : 'db');
        } catch (\Throwable $e) {
            for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
                if ($cause instanceof \PDOException) {
                    return new CommandError('LUANY-DB-004', ['message' => $cause->getMessage()]);
                }
            }
        }

        return null;
    }

    /** MySQL 42S02, PostgreSQL 42P01; SQLite has no code of its own. */
    private static function isMissingTable(\Throwable $e): bool
    {
        for (; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof \PDOException && (in_array((string) $e->getCode(), ['42S02', '42P01'], true) || str_contains($e->getMessage(), 'no such table'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The number of an option such as --sleep=3.
     *
     * @param array<int, string> $args
     */
    protected static function number(array $args, string $option, int $default, int $min = 0): int
    {
        $value = self::option($args, $option) ?? (string) $default;
        if (!ctype_digit($value) || strlen($value) > 9 || (int) $value < $min) {
            throw new \InvalidArgumentException(Text::t('{option} takes a number from {min}.', ['option' => $option, 'min' => $min]));
        }

        return (int) $value;
    }

    /** @param array<int, string> $args */
    protected static function option(array $args, string $option): ?string
    {
        foreach ($args as $arg) {
            if (str_starts_with($arg, $option . '=')) {
                return substr($arg, strlen($option) + 1);
            }
        }

        return null;
    }
}
