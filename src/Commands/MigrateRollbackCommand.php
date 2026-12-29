<?php

namespace LuanyCli\Commands;

use LuanyCli\Env;
use LuanyCli\Support\PageCache;
use Luany\Database\Migration\MigrationRunner;
use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Support\Text;

class MigrateRollbackCommand extends MigrateBaseCommand implements StructuredCommand
{
    private const USAGE = 'Usage: luany migrate:rollback [--step=N]';

    public function name(): string
    {
        return 'migrate:rollback';
    }

    public function description(): string
    {
        return 'Rollback the last migration batch (--step=N: the last N migrations)';
    }

    /** Shown by `luany migrate:rollback --help` (see Application). */
    public function help(): string
    {
        return "\n  " . Text::t(self::USAGE) . "\n\n" . Text::t(<<<'TEXT'
              Rolls back the last migration batch.

              Options:
                --step=N   Roll back the last N migrations instead (newest first, across batches)
                --dry-run  Show what would be rolled back; nothing changes
            TEXT) . "\n\n";
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $step = self::parseStep($args);
        $out  = Output::current();
        $out->compact();
        $out->line();
        $pdo = $this->pdo();

        if ($out->dryRun) {
            $names = self::toRollBack(self::migrationState($pdo, $this->migrationPath()), $step);
            $out->data(['migrations' => $names, 'count' => count($names)]);
            foreach ($names as $name) {
                $out->say('LUANY-MIGRATE-009', ['name' => $name], 'info');
            }
            if ($names === []) {
                $out->say('LUANY-MIGRATE-006', [], 'info');
            }
            $out->line();
            return;
        }

        $runner = new MigrationRunner($pdo, $this->migrationPath());
        if ($step !== null && !method_exists($runner, 'rollbackLast')) {
            throw new CommandError('LUANY-MIGRATE-010');
        }

        $done   = [];
        $report = function (string $name, string $status) use ($out, &$done): void {
            if ($status === 'nothing') {
                $out->say('LUANY-MIGRATE-006', [], 'info');
                return;
            }
            $done[] = $name;
            $out->say('LUANY-MIGRATE-007', ['name' => $name]);
        };

        $count = self::guard(fn (): int => $step === null
            ? $runner->rollback($report)
            : $runner->rollbackLast($step, $report));

        $out->data(['migrations' => $done, 'count' => $count]);
        if ($count > 0) {
            PageCache::forget(Env::basePath());
            $out->line();
            $out->say('LUANY-MIGRATE-008', ['count' => $count]);
        }
        $out->line();
    }

    /**
     * What a rollback would undo, newest first: the last batch, or with
     * $step the last N migrations across batches.
     *
     * @param list<array{name: string, ran: bool, batch: int|null, order: int|null}> $state
     * @return list<string>
     */
    public static function toRollBack(array $state, ?int $step): array
    {
        $ran = array_values(array_filter($state, fn (array $m): bool => $m['ran']));
        usort($ran, fn (array $a, array $b): int => $b['order'] <=> $a['order']);

        if ($step !== null) {
            return array_column(array_slice($ran, 0, $step), 'name');
        }

        $last = $ran === [] ? null : max(array_column($ran, 'batch'));

        return array_values(array_column(array_filter($ran, fn (array $m): bool => $m['batch'] === $last), 'name'));
    }

    /**
     * --step=N / --step N → N (number of migrations), null when absent.
     *
     * @param array<int, string> $args
     * @throws \InvalidArgumentException On an invalid value or unknown option
     */
    public static function parseStep(array $args): ?int
    {
        $step = null;

        for ($i = 0, $n = count($args); $i < $n; $i++) {
            $arg = $args[$i];

            if (str_starts_with($arg, '--step=')) {
                $value = substr($arg, 7);
            } elseif ($arg === '--step') {
                $value = $args[++$i] ?? '';
            } else {
                throw new \InvalidArgumentException(Text::t('Unknown option [{arg}].', ['arg' => $arg]) . ' ' . Text::t(self::USAGE));
            }

            if (preg_match('/^[1-9]\d*$/', $value) !== 1) {
                throw new \InvalidArgumentException(Text::t('--step must be a positive integer.') . ' ' . Text::t(self::USAGE));
            }

            $step = (int) $value;
        }

        return $step;
    }
}
