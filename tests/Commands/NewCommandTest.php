<?php

namespace LuanyCli\Tests\Commands;

use LuanyCli\Commands\NewCommand;
use LuanyCli\Env;
use PHPUnit\Framework\TestCase;

class NewCommandTest extends TestCase
{
    private string $workDir;

    protected function setUp(): void
    {
        $this->workDir = sys_get_temp_dir() . '/luany_new_test_' . uniqid();
        mkdir($this->workDir, 0755, true);
        Env::setBasePath($this->workDir);
        chdir($this->workDir);
    }

    protected function tearDown(): void
    {
        Env::reset();
        $this->removeDir($this->workDir);
    }

    public function test_name_is_new(): void
    {
        $this->assertSame('new', (new NewCommand())->name());
    }

    public function test_requires_project_returns_false(): void
    {
        $this->assertFalse((new NewCommand())->requiresProject());
    }

    public function test_description_is_not_empty(): void
    {
        $this->assertNotEmpty((new NewCommand())->description());
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }

    // -- Argument hardening (#3) -----------------------------------------------

    public function test_build_command_ends_option_parsing_before_positionals(): void
    {
        $this->assertSame(
            "composer create-project -- " . escapeshellarg('luany/luany') . ' ' . escapeshellarg('my-app') . ' ' . escapeshellarg('1.*'),
            NewCommand::buildCommand('my-app')
        );
        $this->assertStringEndsWith(' ' . escapeshellarg('1.*'), NewCommand::buildCommand('my-app', 'luany/starter'));
    }

    public function test_accepts_valid_project_names(): void
    {
        foreach (['my-app', 'blog', 'App_2', 'site.dev'] as $name) {
            $this->assertSame($name, NewCommand::validateProjectName($name));
        }
    }

    /** @return array<string, array{string}> */
    public static function invalidProjectNames(): array
    {
        return [
            'composer option'  => ['--repository={"type":"path","url":"/tmp/evil"}'],
            'short option'     => ['-s'],
            'traversal'        => ['../evil'],
            'dot'              => ['.'],
            'dotdot'           => ['..'],
            'slash'            => ['foo/bar'],
            'shell'            => ['app; rm -rf ~'],
            'space'            => ['my app'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidProjectNames')]
    public function test_rejects_invalid_project_name(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new NewCommand())->handle([$name]);
    }
}
