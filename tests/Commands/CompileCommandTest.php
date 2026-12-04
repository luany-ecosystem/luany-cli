<?php

namespace LuanyCli\Tests\Commands;

use LuanyCli\Commands\CompileCommand;
use PHPUnit\Framework\TestCase;

class CompileCommandTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/luany_compile_' . bin2hex(random_bytes(4));
        mkdir($this->base . '/app/Controllers', 0777, true);
        file_put_contents(
            $this->base . '/app/Controllers/Ola.lphp',
            "<?php\n\nclasse Ola\n{\n    publico funcao dizer(): string\n    {\n        retornar 'olá';\n    }\n}\n"
        );
    }

    protected function tearDown(): void
    {
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->base);
    }

    /** The project gets luany/lphp: a stub bin that runs the real one (dev dependency). */
    private function installCompiler(): void
    {
        mkdir($this->base . '/vendor/luany/lphp/bin', 0777, true);
        $real = dirname(__DIR__, 2) . '/vendor/luany/lphp/bin/lphp';
        file_put_contents($this->base . '/vendor/luany/lphp/bin/lphp', '<?php require ' . var_export($real, true) . ';');
    }

    public function test_compiler_path_is_null_without_luany_lphp(): void
    {
        $this->assertNull(CompileCommand::compilerPath($this->base));
        $this->assertSame(0, CompileCommand::compileProject($this->base));
        $this->assertFileDoesNotExist($this->base . '/app/Controllers/Ola.php');
    }

    public function test_compiles_each_lphp_into_the_php_next_to_it(): void
    {
        $this->installCompiler();

        $this->assertSame(0, CompileCommand::compileProject($this->base));

        $php = (string) file_get_contents($this->base . '/app/Controllers/Ola.php');
        $this->assertStringContainsString('@lphp', $php);
        $this->assertStringContainsString('public function dizer(): string', $php);
        $this->assertStringContainsString("return 'olá';", $php);
    }

    public function test_check_fails_when_a_generated_php_is_missing_or_stale(): void
    {
        $this->installCompiler();

        $this->assertNotSame(0, CompileCommand::compileProject($this->base, true));
        $this->assertFileDoesNotExist($this->base . '/app/Controllers/Ola.php');

        CompileCommand::compileProject($this->base);
        $this->assertSame(0, CompileCommand::compileProject($this->base, true));

        file_put_contents($this->base . '/app/Controllers/Ola.lphp', "<?php\n\nclasse Ola {}\n");
        $this->assertNotSame(0, CompileCommand::compileProject($this->base, true));
    }

    public function test_installs_the_pre_commit_hook_in_a_git_project(): void
    {
        $this->installCompiler();
        mkdir($this->base . '/.git/hooks', 0777, true);

        CompileCommand::compileProject($this->base);

        $this->assertStringContainsString('compile --check', (string) file_get_contents($this->base . '/.git/hooks/pre-commit'));
    }
}
