<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Env;

/**
 * compile — .lphp (PHP em português, luany/lphp) → .php next to each file.
 * `luany dev` does it on every save. The generated .php is committed;
 * `--check` (for CI) fails when one is out of date, empty or missing.
 */
class CompileCommand extends BaseCommand
{
    /** Directories that may hold .lphp files. */
    public const DIRS = ['app', 'routes', 'database', 'config'];

    public function name(): string
    {
        return 'compile';
    }

    public function description(): string
    {
        return 'Compile the .lphp files (PHP in Portuguese) into .php';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $base = Env::basePath();
        if (self::compilerPath($base) === null) {
            fwrite(STDERR, "\n  \033[31m✗\033[0m  luany/lphp is not installed in this project: composer require luany/lphp\n\n");
            exit(1);
        }

        exit(self::compileProject($base, in_array('--check', $args, true)));
    }

    /** vendor/bin/lphp of the project, or null. */
    public static function compilerPath(string $base): ?string
    {
        $bin = rtrim($base, '/\\') . '/vendor/luany/lphp/bin/lphp';

        return is_file($bin) ? $bin : null;
    }

    /**
     * Compile every .lphp of the project (or, with $check, only verify that
     * every generated .php is up to date); returns the compiler's exit code.
     */
    public static function compileProject(string $base, bool $check = false): int
    {
        $bin  = self::compilerPath($base);
        $dirs = array_values(array_filter(
            array_map(fn (string $d): string => rtrim($base, '/\\') . '/' . $d, self::DIRS),
            'is_dir'
        ));
        if ($bin === null || $dirs === []) {
            return 0;
        }

        $cmd = array_merge([PHP_BINARY, $bin, 'compile'], $dirs, $check ? ['--check'] : []);
        $process = proc_open($cmd, [1 => STDOUT, 2 => STDERR], $pipes, $base);
        $code = is_resource($process) ? proc_close($process) : 1;
        if ($check) {
            return $code;
        }

        // The generated .php goes to git (option A): a pre-commit hook refuses
        // commits with an out-of-date, empty or missing one — also without CI.
        if (is_dir(rtrim($base, '/\\') . '/.git')) {
            $hook = proc_open([PHP_BINARY, $bin, 'hook', $base], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $base);
            if (is_resource($hook)) {
                $said = (string) stream_get_contents($pipes[1]);
                proc_close($hook);
                if (!str_contains($said, 'já instalado')) {
                    echo $said;
                }
            }
        }

        return $code;
    }
}
