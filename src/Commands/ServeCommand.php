<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Env;
use LuanyCli\Support\NetworkValidator;

class ServeCommand extends BaseCommand
{
    public function name(): string
    {
        return 'serve';
    }

    public function description(): string
    {
        return 'Start the development server (--worker: FrankenPHP worker mode, reloads on save)';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $worker = in_array('--worker', $args, true);
        $args   = array_values(array_filter($args, static fn (string $arg): bool => $arg !== '--worker'));
        $host   = NetworkValidator::host($args[0] ?? 'localhost');
        $port   = NetworkValidator::port($args[1] ?? '8000');

        if ($worker) {
            exit(self::serveWorker($host, $port, Env::basePath()));
        }

        echo "\n  \033[32m✓\033[0m  Luany development server started\n";
        echo "  \033[36m→\033[0m  http://{$host}:{$port}\n";
        echo "  Press Ctrl+C to stop.\n\n";

        passthru(self::buildCommand($host, $port, Env::basePath() . '/public'));
    }

    /**
     * Build the shell command that starts the PHP built-in server.
     * Every argument is escaped; the host and port must already be validated.
     */
    public static function buildCommand(string $host, int $port, string $docRoot): string
    {
        return implode(' ', [
            escapeshellarg(PHP_BINARY),
            '-S',
            escapeshellarg("{$host}:{$port}"),
            '-t',
            escapeshellarg($docRoot),
            escapeshellarg(self::routerPath()),
        ]);
    }

    /**
     * Router script that sends every non-file URI to public/index.php
     * (the built-in server would otherwise 404 URIs such as /sitemap.xml).
     */
    /**
     * Worker mode, as in production: the app boots once and stays in memory
     * (luany/framework 1.16+, public/index.php with the Worker branch).
     * FrankenPHP restarts the workers when a .php or .env file changes.
     */
    public static function serveWorker(string $host, int $port, string $base): int
    {
        $binary = self::frankenphp();
        if ($binary === null) {
            echo "\n  \033[31m✗\033[0m  --worker needs FrankenPHP, which was not found on PATH.\n"
                . "     Install it: \033[36mcurl https://frankenphp.dev/install.sh | sh\033[0m (Linux, macOS)\n"
                . "     or set FRANKENPHP_BINARY to its path. Without it, \033[36mluany serve\033[0m runs the classic server.\n\n";
            return 1;
        }
        if (!is_file($base . '/public/index.php') || !str_contains((string) file_get_contents($base . '/public/index.php'), 'Worker::')) {
            echo "\n  \033[33m→\033[0m  public/index.php has no worker branch, so each request will still boot the app.\n"
                . "     Copy the front controller of the skeleton (luany/luany 1.16+) to use worker mode.\n";
        }

        echo "\n  \033[32m✓\033[0m  Luany worker server started (FrankenPHP)\n";
        echo "  \033[36m→\033[0m  http://{$host}:{$port}\n";
        echo "  The app stays in memory; workers restart when a .php or .env file changes.\n";
        echo "  Press Ctrl+C to stop.\n\n";

        $previous = getcwd();
        chdir($base);
        passthru(self::buildWorkerCommand($binary, $host, $port), $code);
        if ($previous !== false) {
            chdir($previous);
        }

        return $code;
    }

    public static function buildWorkerCommand(string $binary, string $host, int $port): string
    {
        return implode(' ', [
            escapeshellarg($binary),
            'php-server',
            '--listen', escapeshellarg("{$host}:{$port}"),
            '--root', 'public',
            '--worker', 'public/index.php',
            '--watch',
        ]);
    }

    /** FRANKENPHP_BINARY, or frankenphp on PATH. */
    public static function frankenphp(): ?string
    {
        $configured = getenv('FRANKENPHP_BINARY');
        if (is_string($configured) && $configured !== '') {
            return is_file($configured) ? $configured : null;
        }
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            foreach (['frankenphp', 'frankenphp.exe'] as $name) {
                $candidate = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;
                if ($dir !== '' && is_file($candidate) && is_executable($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    public static function routerPath(): string
    {
        return dirname(__DIR__, 2) . '/resources/server.php';
    }
}
