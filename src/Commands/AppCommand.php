<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Env;
use LuanyCli\Output\CommandError;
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
        $queue = app('queue.database');
        \assert($queue instanceof \Luany\Framework\Queue\DatabaseQueue);

        return $queue;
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
