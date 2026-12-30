<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Env;
use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Support\Portuguese;

class MakeTestCommand extends BaseCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'make:test';
    }

    public function description(): string
    {
        return 'Scaffold a new PHPUnit test class';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $name = $args[0] ?? null;

        if (!$name) {
            throw CommandError::usage('make:test <TestName>', 'make:test UserControllerTest');
        }

        // Normalise — append 'Test' suffix if missing
        ['subPath' => $subPath, 'className' => $className] = $this->normalizeClassPath($name, 'Test');

        $namespace = 'Tests' . ($subPath ? '\\' . str_replace('/', '\\', $subPath) : '');
        $relative  = 'tests/' . ($subPath ? $subPath . '/' : '') . "{$className}.php";

        $stub = $this->stub($className, $namespace);
        if (Portuguese::mode(Env::basePath())['code']) {
            $stub = strtr($stub, [
                'test_the_home_page_opens' => 'test_a_pagina_inicial_abre',
                'test_example'             => 'test_exemplo',
                'Set up test fixtures here' => 'Preparar os dados do teste',
                'Clean up after tests here' => 'Limpar depois do teste',
            ]);
        }

        Output::current()->createFile($relative, $stub, 'test', $className);
    }

    private function stub(string $name, string $namespace): string
    {
        if (is_file(Env::basePath() . '/vendor/luany/framework/src/Testing/TestCase.php')) {
            return $this->httpStub($name, $namespace);
        }

        return <<<PHP
<?php

namespace {$namespace};

use PHPUnit\Framework\TestCase;

class {$name} extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Set up test fixtures here
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        // Clean up after tests here
    }

    public function test_example(): void
    {
        \$this->assertTrue(true);
    }
}
PHP;
    }

    /** luany/framework 1.18: requests through the whole application. */
    private function httpStub(string $name, string $namespace): string
    {
        return <<<PHP
<?php

namespace {$namespace};

use Luany\Framework\Testing\TestCase;

class {$name} extends TestCase
{
    public function test_the_home_page_opens(): void
    {
        \$this->get('/')->assertOk();
    }
}
PHP;
    }
}
