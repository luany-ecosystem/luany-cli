<?php

namespace LuanyCli\Tests\Commands;

use LuanyCli\Commands\AiContextCommand;
use LuanyCli\Output\Output;
use LuanyCli\Support\AgentsContext;
use PHPUnit\Framework\TestCase;

class AiContextCommandTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/luany_ai_' . bin2hex(random_bytes(4));
        mkdir($this->base . '/vendor/composer', 0777, true);
        $this->install(['luany/framework' => 'v1.14.0', 'luany/database' => '1.9.0', 'luany/cli' => '1.15.0']);
        file_put_contents($this->base . '/.env', "APP_KEY=base64:SEGREDO-NAO-MOSTRAR\nDB_CONNECTION=sqlite\nDB_PASS=outro-segredo\n");
        Output::reset();
    }

    protected function tearDown(): void
    {
        Output::reset();
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    /** @param array<string, string> $packages */
    private function install(array $packages): void
    {
        $list = [];
        foreach ($packages as $name => $version) {
            $list[] = ['name' => $name, 'version' => $version];
        }
        file_put_contents($this->base . '/vendor/composer/installed.json', json_encode(['packages' => $list]));
    }

    private function agents(): string
    {
        return (string) file_get_contents($this->base . '/AGENTS.md');
    }

    public function test_writes_agents_md_and_claude_md(): void
    {
        $result = AiContextCommand::write($this->base);

        $this->assertSame('created', $result['agents']);
        $this->assertSame('created', $result['claude']);
        $this->assertSame("@AGENTS.md\n", file_get_contents($this->base . '/CLAUDE.md'));

        $md = $this->agents();
        $this->assertStringStartsWith(AgentsContext::BEGIN, $md);
        $this->assertStringContainsString('`luany/framework` 1.14.0', $md);
        $this->assertStringNotContainsString('luany/cli', $md);
        $this->assertStringContainsString('Database: `sqlite`', $md);
        $this->assertStringContainsString('not Laravel', $md);
        $this->assertStringContainsString('protected string $table', $md);
        $this->assertStringContainsString('@csrf', $md);
    }

    public function test_the_services_of_the_framework_when_the_project_has_them(): void
    {
        AiContextCommand::write($this->base);
        $this->assertStringNotContainsString('dispatch(', $this->agents());
        mkdir($this->base . '/vendor/luany/framework/src/Queue', 0755, true);
        AiContextCommand::write($this->base);
        foreach (['Who may do what', 'putUpload(', 'dispatch(', 'bootstrap/schedule.php', '`App\Policies\PostPolicy::update($user, $post)`', 'cache()->remember('] as $part) {
            $this->assertStringContainsString($part, $this->agents());
        }
    }

    public function test_never_contains_env_values(): void
    {
        AiContextCommand::write($this->base);

        $this->assertStringNotContainsString('SEGREDO', $this->agents());
        $this->assertStringNotContainsString('outro-segredo', $this->agents());
    }

    public function test_text_outside_the_markers_is_kept_and_a_rerun_changes_nothing(): void
    {
        file_put_contents($this->base . '/AGENTS.md', "# As minhas notas\n\nUsar sempre MySQL em produção.\n");
        file_put_contents($this->base . '/CLAUDE.md', "As minhas regras.\n");

        $result = AiContextCommand::write($this->base);
        $this->assertSame('updated', $result['agents']);
        $this->assertSame('kept', $result['claude']);
        $this->assertSame("As minhas regras.\n", file_get_contents($this->base . '/CLAUDE.md'));
        $this->assertStringStartsWith("# As minhas notas\n\nUsar sempre MySQL em produção.\n\n" . AgentsContext::BEGIN, $this->agents());

        $this->assertSame('unchanged', AiContextCommand::write($this->base)['agents']);

        // Only the block changes when the project does.
        $this->install(['luany/framework' => '1.15.0']);
        AiContextCommand::write($this->base);
        $md = $this->agents();
        $this->assertStringStartsWith("# As minhas notas\n", $md);
        $this->assertStringContainsString('`luany/framework` 1.15.0', $md);
        $this->assertSame(1, substr_count($md, AgentsContext::BEGIN));
    }

    public function test_merge_keeps_text_after_the_block(): void
    {
        $current = "antes\n" . AgentsContext::BEGIN . "\nvelho\n" . AgentsContext::END . "\ndepois\n";

        $this->assertSame(
            "antes\n" . AgentsContext::BEGIN . "\nnovo\n" . AgentsContext::END . "\ndepois\n",
            AgentsContext::merge($current, AgentsContext::BEGIN . "\nnovo\n" . AgentsContext::END)
        );
    }

    public function test_dry_run_writes_nothing_and_plans_a_diff(): void
    {
        Output::begin(new Output('ai:context', json: true, dryRun: true));

        AiContextCommand::write($this->base);

        $this->assertFileDoesNotExist($this->base . '/AGENTS.md');
        $this->assertFileDoesNotExist($this->base . '/CLAUDE.md');
        $plan = Output::current()->plan();
        $this->assertSame(['AGENTS.md', 'CLAUDE.md'], array_column($plan, 'path'));
        $this->assertFalse($plan[0]['applied']);
        $this->assertStringContainsString('+' . AgentsContext::BEGIN, $plan[0]['diff']);
    }

    public function test_update_diff_shows_only_the_changed_lines(): void
    {
        AiContextCommand::write($this->base);
        $this->install(['luany/framework' => '1.15.0', 'luany/database' => '1.9.0']);

        Output::begin(new Output('ai:context', json: true, dryRun: true));
        AiContextCommand::write($this->base);

        $diff = Output::current()->plan()[0]['diff'];
        $this->assertStringContainsString('-- Packages: `luany/database` 1.9.0, `luany/framework` 1.14.0', $diff);
        $this->assertStringContainsString('+- Packages: `luany/database` 1.9.0, `luany/framework` 1.15.0', $diff);
        $changed = array_filter(
            array_slice(explode("\n", trim($diff)), 3),
            fn (string $l): bool => $l !== '' && ($l[0] === '-' || $l[0] === '+')
        );
        $this->assertCount(2, $changed, $diff);
    }
}
