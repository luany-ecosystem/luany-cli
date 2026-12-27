<?php

namespace LuanyCli\Tests\Commands;

use LuanyCli\Commands\ServeCommand;
use PHPUnit\Framework\TestCase;

class ServeCommandTest extends TestCase
{
    public function test_command_name(): void
    {
        $this->assertSame('serve', (new ServeCommand())->name());
    }

    public function test_command_description_is_not_empty(): void
    {
        $this->assertNotEmpty((new ServeCommand())->description());
    }

    // -- Shell argument hardening (#3) -----------------------------------------

    public function test_build_command_uses_php_binary_and_escapes_arguments(): void
    {
        $cmd = ServeCommand::buildCommand('localhost', 8000, '/tmp/my project/public');

        $this->assertStringStartsWith(escapeshellarg(PHP_BINARY) . ' -S ', $cmd);
        $this->assertStringContainsString(escapeshellarg('localhost:8000'), $cmd);
        $this->assertStringContainsString(escapeshellarg('/tmp/my project/public'), $cmd);
    }

    /** @return array<string, array{string}> */
    public static function maliciousHosts(): array
    {
        return [
            'command chain'    => ['localhost; touch /tmp/pwned'],
            'subshell'         => ['$(id)'],
            'backticks'        => ['`id`'],
            'space'            => ['local host'],
            'option injection' => ['-dauto_prepend_file=/etc/passwd'],
            'empty'            => [''],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('maliciousHosts')]
    public function test_rejects_malicious_host(string $host): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ServeCommand())->handle([$host, '8000']);
    }

    /** @return array<string, array{string}> */
    public static function invalidPorts(): array
    {
        return [
            'injection' => ['8000; id'],
            'zero'      => ['0'],
            'too large' => ['65536'],
            'text'      => ['abc'],
            'negative'  => ['-1'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidPorts')]
    public function test_rejects_invalid_port(string $port): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ServeCommand())->handle(['localhost', $port]);
    }

    public function test_worker_command_runs_frankenphp_php_server(): void
    {
        $command = ServeCommand::buildWorkerCommand('/usr/local/bin/frankenphp', '127.0.0.1', 8000);

        $this->assertStringStartsWith(
            "'/usr/local/bin/frankenphp' php-server --listen '127.0.0.1:8000' --root public --worker public/index.php ",
            $command
        );
        $this->assertStringContainsString("'--watch=./app/**/*.php'", $command);
        $this->assertStringContainsString("'--watch=./.env'", $command);
    }

    public function test_worker_mode_never_watches_storage(): void
    {
        // FrankenPHP's default --watch (every .php file) matched the compiled views in
        // storage/cache/views: every first render of a template restarted all workers.
        $command = ServeCommand::buildWorkerCommand('frankenphp', '127.0.0.1', 8000);

        $this->assertStringNotContainsString("'--watch' ", $command . ' ');
        $this->assertStringNotContainsString('storage', $command);
        foreach (ServeCommand::WORKER_WATCH as $pattern) {
            $this->assertStringStartsNotWith('./storage', $pattern);
            $this->assertNotSame('./**/*.php', $pattern);
        }
    }

    public function test_frankenphp_is_found_through_frankenphp_binary_or_path(): void
    {
        $dir = sys_get_temp_dir() . '/luany_fp_' . uniqid();
        mkdir($dir);
        file_put_contents($dir . '/frankenphp', "#!/bin/sh\n");
        chmod($dir . '/frankenphp', 0755);
        $path = (string) getenv('PATH');

        try {
            putenv('FRANKENPHP_BINARY');
            putenv('PATH=' . $dir);
            $this->assertSame($dir . '/frankenphp', ServeCommand::frankenphp());

            putenv('PATH=/nonexistent');
            $this->assertNull(ServeCommand::frankenphp());

            putenv('FRANKENPHP_BINARY=' . $dir . '/frankenphp');
            $this->assertSame($dir . '/frankenphp', ServeCommand::frankenphp());
        } finally {
            putenv('PATH=' . $path);
            putenv('FRANKENPHP_BINARY');
            unlink($dir . '/frankenphp');
            rmdir($dir);
        }
    }

    public function test_worker_mode_without_frankenphp_explains_how_to_get_it(): void
    {
        $path = (string) getenv('PATH');
        putenv('FRANKENPHP_BINARY');
        putenv('PATH=/nonexistent');
        try {
            ob_start();
            $code = ServeCommand::serveWorker('127.0.0.1', 8000, sys_get_temp_dir());
            $out = (string) ob_get_clean();
        } finally {
            putenv('PATH=' . $path);
        }

        $this->assertSame(1, $code);
        $this->assertStringContainsString('frankenphp.dev/install.sh', $out);
    }
}
