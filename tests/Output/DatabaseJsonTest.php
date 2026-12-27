<?php

namespace LuanyCli\Tests\Output;

use LuanyCli\Commands\MigrateRollbackCommand;
use PHPUnit\Framework\TestCase;

/**
 * --json / --dry-run for doctor, migrate*, db:seed and compile, end to end
 * through bin/luany on a SQLite project.
 */
class DatabaseJsonTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not available.');
        }
        $this->project = sys_get_temp_dir() . '/luany_cli_db_' . bin2hex(random_bytes(4));
        mkdir($this->project . '/vendor/luany/framework', 0777, true);
        mkdir($this->project . '/database/migrations', 0777, true);
        mkdir($this->project . '/database/seeders', 0777, true);
        file_put_contents($this->project . '/composer.json', json_encode(['require' => ['luany/framework' => '^1.7']]));
        file_put_contents($this->project . '/.env', "DB_CONNECTION=sqlite\nDB_NAME=database/database.sqlite\n");

        foreach (['create_autores_table' => 'autores', 'create_livros_table' => 'livros'] as $i => $table) {
            $n     = $table === 'autores' ? 1 : 2;
            $class = 'Create' . ucfirst($table) . 'Table';
            file_put_contents(
                $this->project . "/database/migrations/2026_01_0{$n}_000000_{$i}.php",
                "<?php\nuse Luany\\Database\\Migration\\Migration;\nclass {$class} extends Migration {\n"
                . "    public function up(\\PDO \$pdo): void { \$pdo->exec('CREATE TABLE {$table} (id INTEGER PRIMARY KEY, nome TEXT)'); }\n"
                . "    public function down(\\PDO \$pdo): void { \$pdo->exec('DROP TABLE {$table}'); }\n}\n"
            );
        }
        file_put_contents(
            $this->project . '/database/seeders/DatabaseSeeder.php',
            "<?php\nuse Luany\\Database\\Seeder\\Seeder;\nclass DatabaseSeeder extends Seeder {\n"
            . "    public function run(\\PDO \$pdo): void { \$pdo->exec(\"INSERT INTO autores (nome) VALUES ('Pepetela')\"); }\n}\n"
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->project)) {
            exec('rm -rf ' . escapeshellarg($this->project));
        }
    }

    /** @return array<string, mixed> */
    private function json(string $args, int $expectedCode = 0): array
    {
        $cmd = 'cd ' . escapeshellarg($this->project) . ' && LUANY_NO_UPDATE_CHECK=1 ' . escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg(dirname(__DIR__, 2) . '/bin/luany') . ' ' . $args . ' --json 2>/dev/null';
        exec($cmd, $out, $code);
        $out = implode("\n", $out);
        $this->assertSame($expectedCode, $code, $out);
        $data = json_decode($out, true);
        $this->assertIsArray($data, "not JSON: {$out}");

        return $data;
    }

    public function test_commands_that_change_the_database_forget_cached_pages(): void
    {
        $epoch = $this->project . '/storage/cache/pages/epoch';
        mkdir(dirname($epoch), 0777, true);
        $last = 'initial';
        file_put_contents($epoch, $last);
        $changed = function () use ($epoch, &$last): bool {
            $now = (string) file_get_contents($epoch);
            $changed = $now !== $last;
            $last = $now;
            return $changed;
        };

        $this->json('migrate --dry-run');
        $this->assertFalse($changed(), 'a dry run changes nothing');
        $this->json('migrate');
        $this->assertTrue($changed(), 'migrate');
        $this->json('migrate');
        $this->assertFalse($changed(), 'nothing to migrate');
        $this->json('db:seed');
        $this->assertTrue($changed(), 'db:seed');
        $this->json('migrate:rollback --step=1');
        $this->assertTrue($changed(), 'migrate:rollback');
        $this->json('migrate:fresh --force --seed');
        $this->assertTrue($changed(), 'migrate:fresh');
        $this->assertSame(16, strlen($last));
    }

    private function tables(): array
    {
        $pdo = new \PDO('sqlite:' . $this->project . '/database/database.sqlite');

        return $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function test_migrate_dry_run_lists_pending_and_changes_nothing(): void
    {
        $r = $this->json('migrate --dry-run');

        $this->assertTrue($r['ok']);
        $this->assertTrue($r['dry_run']);
        $this->assertSame(['2026_01_01_000000_create_autores_table', '2026_01_02_000000_create_livros_table'], $r['data']['migrations']);
        $this->assertSame('LUANY-MIGRATE-005', $r['messages'][0]['code']);
        $this->assertSame([], $this->tables(), 'a dry run must not even create _migrations');
    }

    public function test_migrate_rollback_and_status(): void
    {
        $r = $this->json('migrate');
        $this->assertSame(2, $r['data']['count']);
        $this->assertSame(['_migrations', 'autores', 'livros'], $this->tables());

        $this->assertSame([], $this->json('migrate --dry-run')['data']['migrations']);

        $r = $this->json('migrate:rollback --dry-run');
        $this->assertSame(['2026_01_02_000000_create_livros_table', '2026_01_01_000000_create_autores_table'], $r['data']['migrations']);
        $this->assertSame(['_migrations', 'autores', 'livros'], $this->tables());

        $r = $this->json('migrate:rollback --step=1');
        $this->assertSame(['2026_01_02_000000_create_livros_table'], $r['data']['migrations']);
        $this->assertSame(['_migrations', 'autores'], $this->tables());
    }

    public function test_migrate_fresh_needs_force_with_json(): void
    {
        $r = $this->json('migrate:fresh', 1);
        $this->assertFalse($r['ok']);
        $this->assertSame('LUANY-MIGRATE-014', $r['error']['code']);

        $this->json('migrate');
        $r = $this->json('migrate:fresh --dry-run --seed');
        $this->assertSame(2, $r['data']['count']);
        $this->assertSame(['DatabaseSeeder'], $r['data']['seeders']);

        $r = $this->json('migrate:fresh --force --seed');
        $this->assertTrue($r['data']['dropped']);
        $this->assertSame(['DatabaseSeeder'], $r['data']['seeders']);
        $pdo = new \PDO('sqlite:' . $this->project . '/database/database.sqlite');
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM autores')->fetchColumn());
    }

    public function test_db_seed_and_its_errors(): void
    {
        $this->json('migrate');

        $r = $this->json('db:seed --dry-run');
        $this->assertSame(['DatabaseSeeder'], $r['data']['seeders']);

        $r = $this->json('db:seed');
        $this->assertSame(['DatabaseSeeder'], $r['data']['seeders']);

        $r = $this->json('db:seed --class=NaoExiste', 1);
        $this->assertSame('LUANY-SEED-004', $r['error']['code']);
    }

    public function test_database_errors_are_coded(): void
    {
        unlink($this->project . '/.env');
        $r = $this->json('migrate', 1);
        $this->assertSame('LUANY-DB-003', $r['error']['code']);

        file_put_contents($this->project . '/.env', "DB_CONNECTION=oracle\n");
        $r = $this->json('migrate', 1);
        $this->assertFalse($r['ok']);
        $this->assertStringStartsWith('LUANY-', $r['error']['code']);
    }

    public function test_doctor_json(): void
    {
        $r = $this->json('doctor');

        $this->assertSame('doctor', $r['command']);
        $names = array_column($r['data']['checks'], 'name');
        $this->assertContains('PHP version', $names);
        $this->assertContains('ext/pdo', $names);
        $this->assertIsBool($r['data']['healthy']);
        foreach ($r['data']['checks'] as $check) {
            $this->assertContains($check['status'], ['ok', 'warning', 'update', 'error', 'skipped']);
        }
    }

    public function test_compile_json_without_luany_lphp(): void
    {
        $r = $this->json('compile', 1);
        $this->assertSame('LUANY-COMPILE-001', $r['error']['code']);
    }

    public function test_rollback_order_follows_the_order_migrations_ran(): void
    {
        $state = [
            ['name' => 'a', 'ran' => true,  'batch' => 1, 'order' => 0],
            ['name' => 'b', 'ran' => true,  'batch' => 2, 'order' => 2],
            ['name' => 'c', 'ran' => true,  'batch' => 2, 'order' => 1],
            ['name' => 'd', 'ran' => false, 'batch' => null, 'order' => null],
        ];

        $this->assertSame(['b', 'c'], MigrateRollbackCommand::toRollBack($state, null));
        $this->assertSame(['b', 'c', 'a'], MigrateRollbackCommand::toRollBack($state, 5));
        $this->assertSame([], MigrateRollbackCommand::toRollBack([], null));
    }

    public function test_help_explains_the_command_and_never_runs_it(): void
    {
        $this->json('migrate');
        $this->assertSame(['_migrations', 'autores', 'livros'], $this->tables());

        foreach (['migrate:fresh --force --help', 'migrate:rollback -h', 'db:seed --help', 'migrate --help'] as $args) {
            $cmd = 'cd ' . escapeshellarg($this->project) . ' && LUANY_NO_UPDATE_CHECK=1 ' . escapeshellarg(PHP_BINARY) . ' '
                . escapeshellarg(dirname(__DIR__, 2) . '/bin/luany') . ' ' . $args . ' 2>&1';
            exec($cmd, $out, $code);
            $this->assertSame(0, $code, implode("\n", $out));
            $this->assertStringContainsString('luany ' . strtok($args, ' '), implode("\n", $out));
            $out = [];
        }

        $this->assertSame(['_migrations', 'autores', 'livros'], $this->tables(), '--help must not touch the database');
        $pdo = new \PDO('sqlite:' . $this->project . '/database/database.sqlite');
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM autores')->fetchColumn(), '--help must not seed');
    }
}
