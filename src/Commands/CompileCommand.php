<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Env;
use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Support\Text;

/**
 * compile — .lphp (PHP em português, luany/lphp) → .php next to each file.
 * `luany dev` does it on every save. The generated .php is committed;
 * `--check` (for CI) fails when one is out of date, empty or missing.
 *
 * Uses the project's own luany/lphp (its vendor/autoload.php), so the
 * compiler version is the one the project pinned.
 */
class CompileCommand extends BaseCommand implements StructuredCommand
{
    /** Directories that may hold .lphp files. */
    public const DIRS = ['app', 'routes', 'database', 'config'];

    private const BUILDER = 'Luany\\Lphp\\Builder';
    private const HOOK    = 'Luany\\Lphp\\Hook';
    private const ERROR   = 'Luany\\Lphp\\CompileError';

    public function name(): string
    {
        return 'compile';
    }

    public function description(): string
    {
        return 'Compile the .lphp files (PHP in Portuguese) into .php (--check: only verify)';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $base = Env::basePath();
        if (self::compilerPath($base) === null) {
            throw new CommandError('LUANY-COMPILE-001');
        }

        $out   = Output::current();
        $check = in_array('--check', $args, true);
        $out->compact();
        $out->line();

        $stale = self::run($base, $check || $out->dryRun);
        if ($check && $stale !== []) {
            $out->line();
            throw new CommandError('LUANY-COMPILE-008', ['count' => count($stale)]);
        }
        $out->line();
    }

    /** vendor/luany/lphp/bin/lphp of the project, or null. */
    public static function compilerPath(string $base): ?string
    {
        $bin = rtrim($base, '/\\') . '/vendor/luany/lphp/bin/lphp';

        return is_file($bin) ? $bin : null;
    }

    /**
     * Compile every .lphp of the project (or, with $check, only verify that
     * every generated .php is up to date); returns the compiler's exit code.
     * Used by `luany dev` on start.
     */
    public static function compileProject(string $base, bool $check = false): int
    {
        if (self::compilerPath($base) === null) {
            return 0;
        }
        try {
            return self::run($base, $check) === [] ? 0 : 1;
        } catch (CommandError $e) {
            fwrite(STDERR, '  ✗  ' . Output::current()->text->text($e->messageCode, $e->params) . "\n");
            return 1;
        }
    }

    /**
     * @return list<string> with $verify: the out-of-date files (nothing is
     *                      written); otherwise the compiled files
     */
    private static function run(string $base, bool $verify): array
    {
        $out  = Output::current();
        $base = rtrim($base, '/\\');
        self::loadCompiler($base);

        $dirs = array_values(array_filter(
            array_map(fn (string $d): string => $base . '/' . $d, self::DIRS),
            'is_dir'
        ));
        $relative = fn (string $path): string => ltrim(substr($path, strlen($base)), '/\\');

        $builderClass = self::BUILDER;
        $builder      = new $builderClass();
        $files        = [];

        try {
            foreach ($dirs as $dir) {
                array_push($files, ...($verify ? $builder->stale($dir) : $builder->siblings($dir)));
            }
        } catch (\Throwable $e) {
            if (!is_a($e, self::ERROR)) {
                throw $e;
            }
            throw new CommandError('LUANY-COMPILE-006', ['message' => $e->getMessage()]);
        }

        $files = array_map($relative, $files);

        if ($verify) {
            $out->data(['stale' => $files]);
            foreach ($files as $file) {
                $out->dryRun
                    ? $out->say('LUANY-COMPILE-005', ['path' => $file], 'info')
                    : $out->say('LUANY-COMPILE-003', ['path' => $file], 'warning');
            }
            if ($files === []) {
                $out->say($out->dryRun ? 'LUANY-COMPILE-007' : 'LUANY-COMPILE-004', [], 'info');
            }

            return $files;
        }

        $out->data(['compiled' => $files]);
        foreach ($files as $file) {
            $out->say('LUANY-COMPILE-002', ['path' => $file]);
        }
        if ($files === []) {
            $out->say('LUANY-COMPILE-007', [], 'info');
        }

        // The generated .php goes to git: a pre-commit hook refuses commits
        // with an out-of-date, empty or missing one — also without CI.
        if (is_dir($base . '/.git')) {
            $hookClass = self::HOOK;
            $state     = $hookClass::install($base);
            $out->data(['hook' => $state]);
            $done = ['installed' => Text::t('pre-commit hook installed'), 'updated' => Text::t('pre-commit hook updated')][$state] ?? null;
            if ($done !== null) {
                $out->line("  \033[32m✓\033[0m  " . $done . " (.git/hooks/pre-commit)");
            }
        }

        return [];
    }

    /** Make the project's luany/lphp classes available. */
    private static function loadCompiler(string $base): void
    {
        if (!class_exists(self::BUILDER) && is_file($base . '/vendor/autoload.php')) {
            require_once $base . '/vendor/autoload.php';
        }
        if (!class_exists(self::BUILDER)) {
            throw new CommandError('LUANY-COMPILE-001');
        }
    }
}
