<?php

namespace LuanyCli\Commands;

use LuanyCli\Support\PageCache;
use Luany\Database\Seeder\SeederRunner;
use LuanyCli\Env;
use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;

class DbSeedCommand extends MigrateBaseCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'db:seed';
    }

    public function description(): string
    {
        return 'Run database seeders';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        self::rejectUnknownOptions($args, ['--class', '--class=']);
        $this->loadProjectAutoload();

        $class = $this->resolveClass($args);
        $path  = Env::basePath() . '/database/seeders';
        $out   = Output::current();

        if (!is_dir($path)) {
            throw new CommandError('LUANY-SEED-001');
        }

        $out->compact();
        $out->line();

        if ($out->dryRun) {
            $out->data(['seeders' => [$class]]);
            $out->say('LUANY-SEED-005', ['class' => $class], 'info');
            $out->line();
            return;
        }

        $out->data(['seeders' => self::seed($this->pdo(), $path, $class)]);
        PageCache::forget(Env::basePath()); // the seeders wrote outside the app
        $out->line();
        $out->say('LUANY-SEED-003');
        $out->line();
    }

    /**
     * Run $class (and the seeders it calls); returns the classes run.
     *
     * @return list<string>
     */
    public static function seed(\PDO $pdo, string $path, string $class): array
    {
        $out  = Output::current();
        $done = [];

        try {
            (new SeederRunner($pdo, $path))->run($class, function (string $seeder) use ($out, &$done): void {
                $done[] = $seeder;
                $out->say('LUANY-SEED-002', ['class' => $seeder]);
            });
        } catch (CommandError $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new CommandError('LUANY-SEED-004', ['message' => $e->getMessage()]);
        }

        return $done;
    }

    /**
     * Resolve the seeder class from args.
     * Supports: --class=UserSeeder  or  --class UserSeeder
     *
     * @param array<int, string> $args
     */
    private function resolveClass(array $args): string
    {
        foreach ($args as $i => $arg) {
            if (str_starts_with($arg, '--class=')) {
                return substr($arg, 8);
            }
            if ($arg === '--class' && isset($args[$i + 1])) {
                return $args[$i + 1];
            }
        }

        return 'DatabaseSeeder';
    }
}
