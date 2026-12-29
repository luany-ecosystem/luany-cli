<?php

namespace LuanyCli\Tests\Commands;

use LuanyCli\Commands\MakePolicyCommand;
use LuanyCli\Env;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MakePolicyCommandTest extends TestCase
{
    private string $baseDir;

    protected function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/luany_policy_test_' . bin2hex(random_bytes(6));
        mkdir($this->baseDir . '/app/Models', 0755, true);
        Env::setBasePath($this->baseDir);
    }

    protected function tearDown(): void
    {
        Env::reset();
        exec('rm -rf ' . escapeshellarg($this->baseDir));
    }

    private function make(string $name): void
    {
        ob_start();
        try {
            (new MakePolicyCommand())->handle([$name]);
        } finally {
            ob_end_clean();
        }
    }

    /** @return array<string, array{string, string, list<string>}> */
    public static function names(): array
    {
        return [
            'a model'       => ['Post', 'PostPolicy', ['namespace App\Policies;', 'use App\Models\Post;', 'update(User $user, Post $post)', 'create(User $user)']],
            'with suffix'   => ['PostPolicy', 'PostPolicy', ['use App\Models\Post;']],
            'a directory'   => ['Shop/Order', 'Shop/OrderPolicy', ['namespace App\Policies\Shop;', 'use App\Models\Shop\Order;', 'use App\Models\User;']],
            'the user'      => ['User', 'UserPolicy', ['update(User $user, User $record)']],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('names')]
    public function test_writes_the_policy_of(string $name, string $file, array $expected): void
    {
        $this->make($name);
        $path = "{$this->baseDir}/app/Policies/{$file}.php";
        $code = (string) file_get_contents($path);
        foreach ($expected as $text) {
            $this->assertStringContainsString($text, $code);
        }
        $this->assertStringNotContainsString('return true', $code, 'nothing is allowed until someone says so');
        $this->assertSame(1, substr_count($code, 'use App\Models\User;'));
        exec(PHP_BINARY . ' -l ' . escapeshellarg($path) . ' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));
    }

    public function test_the_users_of_a_project_in_portuguese(): void
    {
        touch($this->baseDir . '/app/Models/Utilizador.php');
        $this->make('Artigo');
        $code = (string) file_get_contents($this->baseDir . '/app/Policies/ArtigoPolicy.php');
        $this->assertStringContainsString('update(Utilizador $user, Artigo $artigo)', $code);
    }

    public function test_a_name_cannot_leave_the_directory(): void
    {
        $this->expectException(\Throwable::class);
        $this->make('../../Evil');
    }

    public function test_every_kind_of_file_has_a_message_in_both_languages(): void
    {
        $kinds = [];
        foreach (glob(dirname(__DIR__, 2) . '/src/Commands/*.php') ?: [] as $file) {
            preg_match_all("/createFile\(.*, '([a-z]+)', /", (string) file_get_contents($file), $found);
            $kinds = [...$kinds, ...$found[1]];
        }
        $this->assertContains('policy', $kinds);
        foreach (['en', 'pt'] as $language) {
            $messages = require dirname(__DIR__, 2) . "/src/Resources/messages/{$language}.php";
            foreach (array_unique($kinds) as $kind) {
                $this->assertArrayHasKey("kind.{$kind}.created", $messages, $language);
            }
        }
    }
}
