<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Env;
use LuanyCli\Support\NetworkValidator;
use LuanyCli\Support\Text;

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

        if (!self::portIsFree($host, $port)) {
            echo "\n  \033[31m✗\033[0m  " . Text::t("Port {port} is already in use. Stop the other server or choose another port: \033[36mluany serve {host} {next}\033[0m", ['port' => $port, 'host' => $host, 'next' => $port + 1]) . "\n\n";
            exit(1);
        }

        if ($worker) {
            exit(self::serveWorker($host, $port, Env::basePath()));
        }

        echo "\n  \033[32m✓\033[0m  " . Text::t('Luany development server started') . "\n";
        echo "  \033[36m→\033[0m  http://{$host}:{$port}\n";
        echo "  " . Text::t('Press Ctrl+C to stop.') . "\n\n";

        passthru(self::buildCommand($host, $port, Env::basePath() . '/public'), $code);
        if ($code !== 0) {
            exit($code);
        }
    }

    public static function portIsFree(string $host, int $port): bool
    {
        $socket = @stream_socket_server('tcp://' . (str_contains($host, ':') ? "[{$host}]" : $host) . ":{$port}", $code, $message);
        if ($socket !== false) {
            fclose($socket);
            return true;
        }

        // Other failures (an address of another machine, no permission) are for the server to report.
        return !in_array($code, [48, 98, 10048], true) // EADDRINUSE: macOS, Linux, Windows
            && !str_contains(strtolower((string) $message), 'in use');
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
            echo "\n  \033[31m✗\033[0m  " . Text::t('--worker needs FrankenPHP, which was not found on PATH.') . "\n"
                . "     " . Text::t("Install it: \033[36mcurl https://frankenphp.dev/install.sh | sh\033[0m (Linux, macOS)") . "\n"
                . "     " . Text::t("or set FRANKENPHP_BINARY to its path. Without it, \033[36mluany serve\033[0m runs the classic server.") . "\n\n";
            return 1;
        }
        if (!is_file($base . '/public/index.php') || preg_match('/Worker::|->run\(\)/', (string) file_get_contents($base . '/public/index.php')) !== 1) {
            echo "\n  \033[33m→\033[0m  " . Text::t('public/index.php has no worker branch, so each request will still boot the app.') . "\n"
                . "     " . Text::t('Copy the front controller of the skeleton (luany/luany 1.16+) to use worker mode.') . "\n";
        }

        echo "\n  \033[32m✓\033[0m  " . Text::t('Luany worker server started (FrankenPHP)') . "\n";
        echo "  \033[36m→\033[0m  http://{$host}:{$port}\n";
        echo "  " . Text::t('The app stays in memory; workers restart when app code, config, routes or .env change.') . "\n";
        echo "  " . Text::t('Press Ctrl+C to stop.') . "\n\n";

        $previous = getcwd();
        chdir($base);
        passthru(self::buildWorkerCommand($binary, $host, $port), $code);
        if ($previous !== false) {
            chdir($previous);
        }

        return $code;
    }

    /**
     * What restarts the workers. Only the app's own code, never storage/: FrankenPHP's
     * default (every .php file) also matched the templates Luany compiles into
     * storage/cache/views, so each first render of a view restarted every worker.
     * Views need no restart: LTE recompiles a template when its source changes.
     */
    public const WORKER_WATCH = [
        './app/**/*.php',
        './bootstrap/**/*.php',
        './config/**/*.php',
        './routes/**/*.php',
        './lang/**/*.php',
        './.env',
        './composer.lock',
    ];

    public static function buildWorkerCommand(string $binary, string $host, int $port): string
    {
        $parts = [
            escapeshellarg($binary),
            'php-server',
            '--listen', escapeshellarg("{$host}:{$port}"),
            '--root', 'public',
            '--worker', 'public/index.php',
        ];
        foreach (self::WORKER_WATCH as $pattern) {
            $parts[] = escapeshellarg('--watch=' . $pattern);
        }

        return implode(' ', $parts);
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
