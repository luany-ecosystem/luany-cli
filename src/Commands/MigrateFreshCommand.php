<?php

namespace LuanyCli\Commands;

use LuanyCli\Support\PageCache;
use Luany\Database\Migration\MigrationRunner;
use LuanyCli\Env;
use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Support\Text;

class MigrateFreshCommand extends MigrateBaseCommand implements StructuredCommand
{
    /**
     * Interactive console (overridable in tests).
     */
    protected function console(): \LuanyCli\Support\Console
    {
        return new \LuanyCli\Support\Console();
    }

    public function name(): string
    {
        return 'migrate:fresh';
    }

    public function description(): string
    {
        return 'Drop all tables and re-run all migrations';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        self::rejectUnknownOptions($args, ['--seed', '--force']);
        $seed  = in_array('--seed', $args, true);
        $force = in_array('--force', $args, true);
        $out   = Output::current();

        if (!$force && !$out->dryRun) {
            // --json cannot answer a question: it must say --force.
            if ($out->json) {
                throw new CommandError('LUANY-MIGRATE-014');
            }
            echo "\n";
            if (!$this->console()->confirm("\033[33m⚠\033[0m  " . Text::t('This drops ALL tables. Continue?'), false)) {
                $out->say('LUANY-MIGRATE-013', [], 'info');
                return;
            }
        }

        $this->loadProjectAutoload();
        $out->compact();
        $out->line();
        $pdo = $this->pdo();

        if ($out->dryRun) {
            $all = array_column(self::migrationState($pdo, $this->migrationPath()), 'name');
            $out->data(['dropped' => false, 'migrations' => $all, 'count' => count($all), 'seeders' => $seed ? ['DatabaseSeeder'] : []]);
            $out->say('LUANY-MIGRATE-012', ['count' => count($all)], 'info');
            foreach ($all as $name) {
                $out->say('LUANY-MIGRATE-005', ['name' => $name], 'info');
            }
            if ($seed) {
                $out->say('LUANY-SEED-005', ['class' => 'DatabaseSeeder'], 'info');
            }
            $out->line();
            return;
        }

        $runner = new MigrationRunner($pdo, $this->migrationPath());
        self::guard(fn () => $runner->dropAll($pdo));
        PageCache::forget(Env::basePath()); // the data is gone, whatever happens next
        $out->say('LUANY-MIGRATE-011');

        $ran   = [];
        $count = self::guard(fn (): int => $runner->run(function (string $name, string $status) use ($out, &$ran): void {
            if ($status !== 'nothing') {
                $ran[] = $name;
                $out->say('LUANY-MIGRATE-003', ['name' => $name]);
            }
        }));
        $out->line();
        PageCache::forget(Env::basePath());
        $out->say('LUANY-MIGRATE-004', ['count' => $count]);
        $out->data(['dropped' => true, 'migrations' => $ran, 'count' => $count, 'seeders' => []]);

        if ($seed) {
            $seedersPath = Env::basePath() . '/database/seeders';
            if (!is_dir($seedersPath)) {
                $out->line();
                $out->say('LUANY-SEED-006', [], 'warning');
                $out->line();
                return;
            }
            $out->line();
            $out->data(['seeders' => DbSeedCommand::seed($pdo, $seedersPath, 'DatabaseSeeder')]);
            PageCache::forget(Env::basePath());
        }

        $out->line();
    }
}
