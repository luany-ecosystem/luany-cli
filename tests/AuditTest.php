<?php

namespace LuanyCli\Tests;

use LuanyCli\Commands\DbSeedCommand;
use LuanyCli\Commands\KeyGenerateCommand;
use LuanyCli\Commands\MakeModelCommand;
use LuanyCli\Commands\MakeTestCommand;
use LuanyCli\Commands\MigrateCommand;
use LuanyCli\Commands\MigrateFreshCommand;
use LuanyCli\Commands\ServeCommand;
use LuanyCli\Env;
use LuanyCli\Support\EnvParser;
use LuanyCli\Support\EnvRepository;
use LuanyCli\Support\EnvWriter;
use LuanyCli\Support\InvalidNameException;
use LuanyCli\Support\MigrationFinder;
use LuanyCli\Support\NameValidator;
use LuanyCli\Support\Pluralizer;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** One test per defect found by the audit of 2026-12-28. */
class AuditTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/luany-cli-audit-' . bin2hex(random_bytes(5));
        mkdir($this->dir . '/database/migrations', 0755, true);
        Env::setBasePath($this->dir);
    }

    protected function tearDown(): void
    {
        Env::reset();
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function test_env_is_read_as_the_application_reads_it(): void
    {
        $file = $this->dir . '/.env';
        file_put_contents($file, "DB_NAME=database/shop.sqlite # main db\nexport DB_HOST=db.local\nCOLOR=#fff\nURL=a#b\nQ=\"x # y\" # z\nS='a \"b\" \\n'\nE=\nK=base64:ab==\n");
        $this->assertSame([
            'DB_NAME' => 'database/shop.sqlite', 'DB_HOST' => 'db.local', 'COLOR' => '', 'URL' => 'a#b', 'Q' => 'x # y', 'S' => 'a "b" \n', 'E' => '', 'K' => 'base64:ab==',
        ], EnvParser::parse($file));

        foreach (['p"w', 'a\\b', "two\nlines", 'c$d', '#x', 'with space', 'a\\nb'] as $password) {
            EnvWriter::set($file, ['DB_PASS' => $password]);
            $this->assertSame($password, EnvParser::parse($file)['DB_PASS']);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_an_encrypted_environment_is_read_through_the_framework(): void
    {
        file_put_contents($this->dir . '/.env.production.encrypted', 'x');
        $this->assertFalse(EnvRepository::load($this->dir)->hasFile(), 'no vendor directory');

        mkdir($this->dir . '/vendor');
        file_put_contents($this->dir . '/vendor/autoload.php', <<<'PHP'
<?php
namespace Luany\Framework\Support;
if (!class_exists(Env::class, false)) {
    final class Env {
        public static ?string $error = null;
        public static function fileValues(string $base): array {
            if (self::$error !== null) { throw new \RuntimeException(self::$error); }
            return ['values' => ['DB_NAME' => 'secret_db'], 'encrypted' => true];
        }
    }
}
PHP);
        $env = EnvRepository::load($this->dir);
        $this->assertTrue($env->hasFile());
        $this->assertSame('secret_db', $env->get('DB_NAME'));
    }

    public function test_names_that_would_not_compile_are_refused(): void
    {
        foreach (['Class', 'list', 'Match', 'String', 'Request', 'Model', 'BelongsTo', 'This', 'Id'] as $name) {
            try {
                NameValidator::modelName($name);
                $this->fail($name);
            } catch (InvalidNameException) {
            }
        }
        foreach (['Data', 'Page', 'Classroom', 'Listing', 'Order'] as $name) {
            $this->assertSame($name, NameValidator::modelName($name));
        }

        $this->expectException(InvalidNameException::class);
        (new MakeModelCommand())->handle(['Class']);
    }

    public function test_plurals(): void
    {
        foreach (['Category' => 'Categories', 'status' => 'statuses', 'Box' => 'Boxes', 'Person' => 'People', 'Child' => 'Children', 'Quiz' => 'Quizzes', 'Day' => 'Days', 'Movie' => 'Movies'] as $one => $many) {
            $this->assertSame($many, Pluralizer::plural($one));
        }
    }

    public function test_migrations_created_together_run_in_that_order(): void
    {
        $dir   = $this->dir . '/database/migrations';
        $names = [];
        foreach (['zones', 'addresses', 'b'] as $table) {
            $names[] = $name = MigrationFinder::nextTimestamp($dir) . "_create_{$table}_table.php";
            touch($dir . '/' . $name);
        }
        $sorted = $names;
        sort($sorted);
        $this->assertSame($sorted, $names);
    }

    public function test_unknown_options_change_nothing(): void
    {
        foreach ([[new MigrateCommand(), '--pretend'], [new DbSeedCommand(), '--clas=X'], [new MigrateFreshCommand(), '--forse']] as [$command, $option]) {
            try {
                $command->handle([$option]);
                $this->fail($option);
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString("Unknown option [{$option}]", $e->getMessage());
            }
        }
        $this->assertFileDoesNotExist($this->dir . '/database/database.sqlite');
    }

    public function test_the_key_replaces_a_commented_one(): void
    {
        foreach (["A=1\n# APP_KEY=\nB=2\n", "MY_APP_KEY=x\n", "APP_KEY=\n# APP_KEY=\n", 'A=1'] as $env) {
            file_put_contents($this->dir . '/.env', $env);
            ob_start();
            (new KeyGenerateCommand())->handle([]);
            ob_end_clean();
            $values = EnvParser::parse($this->dir . '/.env');
            $this->assertStringStartsWith('base64:', $values['APP_KEY'] ?? '');
            $this->assertSame(str_contains($env, 'MY_APP_KEY') ? 'x' : null, $values['MY_APP_KEY'] ?? null);
        }
    }

    public function test_a_busy_port_is_noticed(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($socket);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        $this->assertFalse(ServeCommand::portIsFree('127.0.0.1', $port));
        fclose($socket);
        $this->assertTrue(ServeCommand::portIsFree('127.0.0.1', $port));
    }

    public function test_make_test_uses_the_http_helpers_when_installed(): void
    {
        mkdir($this->dir . '/vendor/luany/framework/src/Testing', 0755, true);
        touch($this->dir . '/vendor/luany/framework/src/Testing/TestCase.php');
        ob_start();
        (new MakeTestCommand())->handle(['Feature/Home']);
        ob_end_clean();
        $test = (string) file_get_contents($this->dir . '/tests/Feature/HomeTest.php');
        $this->assertStringContainsString('use Luany\Framework\Testing\TestCase;', $test);
        $this->assertStringContainsString("\$this->get('/')->assertOk();", $test);
    }
}
