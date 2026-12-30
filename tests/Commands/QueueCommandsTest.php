<?php

namespace LuanyCli\Tests\Commands;

use LuanyCli\Commands\MakeJobCommand;
use LuanyCli\Commands\MakeRequestCommand;
use LuanyCli\Commands\MakeSeederCommand;
use LuanyCli\Commands\QueueTableCommand;
use LuanyCli\Env;
use LuanyCli\Output\CommandError;
use LuanyCli\Support\InvalidNameException;
use LuanyCli\Support\Portuguese;
use PHPUnit\Framework\TestCase;

/** The commands in a project of their own, each in its process. */
class QueueCommandsTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/luany_queue_' . bin2hex(random_bytes(6));
        foreach (['bootstrap', 'config', 'views', 'storage/cache', 'storage/logs', 'database/migrations', 'vendor/luany/framework'] as $dir) {
            mkdir("{$this->base}/{$dir}", 0755, true);
        }
        Env::setBasePath($this->base);
    }

    protected function tearDown(): void
    {
        Env::reset();
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function test_files(): void
    {
        ob_start();
        (new QueueTableCommand())->handle([]);
        (new MakeJobCommand())->handle(['Billing/send-invoice']);
        ob_end_clean();
        $migration = (glob($this->base . '/database/migrations/*_create_jobs_table.php') ?: [])[0];
        $job       = $this->base . '/app/Jobs/Billing/SendInvoice.php';
        $this->assertStringContainsString('namespace App\Jobs\Billing;', (string) file_get_contents($job));
        foreach ([$migration, $job] as $file) {
            exec(PHP_BINARY . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $status);
            $this->assertSame(0, $status, implode("\n", $output));
        }
        $this->expectException(CommandError::class);
        (new QueueTableCommand())->handle([]);
    }

    public function test_names_that_php_would_refuse(): void
    {
        foreach ([[new MakeJobCommand(), 'Job'], [new MakeJobCommand(), 'job'], [new MakeJobCommand(), 'List'], [new MakeRequestCommand(), 'Request'], [new MakeSeederCommand(), 'Seeder']] as [$command, $name]) {
            try {
                $command->handle([$name]);
                $this->fail($command->name() . ' ' . $name);
            } catch (InvalidNameException $e) {
                $this->assertStringContainsString('Use a more specific', $e->getMessage());
            }
        }
        $this->assertDirectoryDoesNotExist($this->base . '/app');
        $this->assertSame([], glob($this->base . '/database/seeders/*') ?: []);
    }

    public function test_every_command_has_a_portuguese_name(): void
    {
        foreach (['make:job', 'queue:work', 'queue:restart', 'queue:failed', 'queue:retry', 'queue:forget', 'queue:table', 'schedule:run', 'schedule:work', 'schedule:list'] as $command) {
            $this->assertNotNull(Portuguese::commandAlias($command), $command);
        }
    }

    public function test_from_the_queue_to_the_failed_jobs_and_the_schedule(): void
    {
        if (!class_exists(\Luany\Framework\Queue\Job::class)) {
            $this->markTestSkipped('Needs luany/framework 1.22.');
        }
        $autoload = var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true);
        file_put_contents($this->base . '/composer.json', '{"require": {"luany/framework": "*"}}');
        file_put_contents($this->base . '/vendor/autoload.php', "<?php require {$autoload};");
        file_put_contents($this->base . '/.env', "APP_KEY=base64:MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTIzNDU2Nzg5MDE=\nQUEUE_DRIVER=database\n");
        file_put_contents($this->base . '/bootstrap/app.php', <<<'PHP'
            <?php
            require_once __DIR__ . '/../vendor/autoload.php';
            final class TestJob extends Luany\Framework\Queue\Job {
                public int $tries = 1;
                public function __construct(private string $text) {}
                public function handle(): void {
                    $this->text === 'bad' ? throw new RuntimeException('no luck') : file_put_contents(base_path('done'), $this->text . ' ', FILE_APPEND);
                }
            }
            $app = new Luany\Framework\Application(dirname(__DIR__));
            Luany\Framework\Support\Env::load(dirname(__DIR__));
            $app->singleton('connection', fn () => Luany\Database\Connection::make(['driver' => 'sqlite', 'database' => dirname(__DIR__) . '/db.sqlite']));
            $app->singleton(Luany\Framework\Http\Kernel::class, fn ($app) => new Luany\Framework\Http\Kernel($app));
            return $app;
            PHP);
        file_put_contents($this->base . '/bootstrap/schedule.php', '<?php schedule()->job(new TestJob("good"), name: "good job"); schedule()->job(new TestJob("bad"), name: "bad job"); schedule()->call("later", fn () => 1)->when(fn () => false);');
        foreach (['queue:failed', 'queue:retry all', 'queue:forget all', 'queue:work --once'] as $command) {
            $out = $this->luany($command);
            $this->assertStringContainsString('tables of the queue', $out, $command);
            $this->assertStringContainsString('luany queue:table', $out);
            $this->assertStringNotContainsString('PDOException', $out);
        }
        file_put_contents($this->base . '/database/migrations/2026_01_01_000000_create_jobs_table.php', '<?php');
        $out = $this->luany('queue:failed');
        $this->assertStringContainsString('luany migrate', $out);
        $this->assertStringNotContainsString('queue:table', $out, 'the migration is there: it only has to run');

        // A database that cannot be opened.
        $app = (string) file_get_contents($this->base . '/bootstrap/app.php');
        file_put_contents($this->base . '/bootstrap/app.php', str_replace("'/db.sqlite'", "'/nowhere/db.sqlite'", $app));
        foreach (['queue:failed', 'queue:work --once'] as $command) {
            $out = $this->luany($command);
            $this->assertStringContainsString('Database connection failed: SQLSTATE[HY000]', $out);
            $this->assertStringNotContainsString('Stack trace', $out);
        }
        $this->assertSame('LUANY-DB-004', json_decode($this->luany('queue:failed --json'), true)['error']['code'] ?? null);
        file_put_contents($this->base . '/bootstrap/app.php', $app);
        \Luany\Framework\Queue\DatabaseQueue::createTables(new \PDO('sqlite:' . $this->base . '/db.sqlite'));

        $this->assertStringContainsString('good job', $this->luany('schedule:list'));
        $this->assertStringContainsString('its condition is false', $this->luany('schedule:run'));
        $this->assertStringContainsString('no luck', $this->luany('queue:work --stop-when-empty'));
        $this->assertSame('good ', file_get_contents($this->base . '/done'));
        $failed = json_decode($this->luany('queue:failed --json'), true);
        $this->assertSame('TestJob', $failed['data']['failed'][0]['name'] ?? null);
        $id = $failed['data']['failed'][0]['id'];
        $this->assertStringContainsString('1 job(s) would', $this->luany('queue:retry all --dry-run'));
        $this->assertStringContainsString('no failed job [x]', $this->luany('queue:retry x'));
        $this->assertStringContainsString('1 job(s) back', $this->luany("queue:retry {$id}"));
        $this->luany('fila:trabalhar --once');
        $this->assertStringContainsString('1 failed job(s) deleted', $this->luany('queue:forget all'));
        $this->assertStringContainsString('No failed jobs', $this->luany('queue:failed'));
        $this->assertStringContainsString('Unknown option', $this->luany('queue:work --slep=3'));
        $this->assertStringContainsString('will stop', $this->luany('queue:restart'));
    }

    private function luany(string $command): string
    {
        exec('cd ' . escapeshellarg($this->base) . ' && ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/luany') . " {$command} 2>&1", $output);

        return implode("\n", $output);
    }
}
