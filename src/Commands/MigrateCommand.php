<?php

namespace LuanyCli\Commands;

use LuanyCli\Env;
use LuanyCli\Support\PageCache;
use Luany\Database\Migration\MigrationRunner;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;

class MigrateCommand extends MigrateBaseCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'migrate';
    }

    public function description(): string
    {
        return 'Run all pending migrations';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        self::rejectUnknownOptions($args);
        $out = Output::current();
        $out->compact();
        $out->line();
        $pdo = $this->pdo();

        if ($out->dryRun) {
            $pending = array_values(array_column(array_filter(
                self::migrationState($pdo, $this->migrationPath()),
                fn (array $m): bool => !$m['ran']
            ), 'name'));
            $out->data(['migrations' => $pending, 'count' => count($pending)]);
            foreach ($pending as $name) {
                $out->say('LUANY-MIGRATE-005', ['name' => $name], 'info');
            }
            if ($pending === []) {
                $out->say('LUANY-MIGRATE-002', [], 'info');
            }
            $out->line();
            return;
        }

        $ran   = [];
        $count = self::guard(fn (): int => (new MigrationRunner($pdo, $this->migrationPath()))->run(
            function (string $name, string $status) use ($out, &$ran): void {
                if ($status === 'nothing') {
                    $out->say('LUANY-MIGRATE-002', [], 'info');
                    return;
                }
                $ran[] = $name;
                $out->say('LUANY-MIGRATE-003', ['name' => $name]);
            }
        ));

        $out->data(['migrations' => $ran, 'count' => $count]);
        if ($count > 0) {
            PageCache::forget(Env::basePath()); // stored pages may show the old schema or data
            $out->line();
            $out->say('LUANY-MIGRATE-004', ['count' => $count]);
        }
        $out->line();
    }
}
