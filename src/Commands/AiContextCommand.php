<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Env;
use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Support\AgentsContext;

/**
 * ai:context — write AGENTS.md (and CLAUDE.md, which imports it) with what
 * coding assistants must know about this Luany project. Only the part
 * between the luany markers is rewritten; run it again after installing
 * luany/pt or luany/lphp, or changing LUANY_SYNTAX.
 */
class AiContextCommand extends BaseCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'ai:context';
    }

    public function description(): string
    {
        return 'Write AGENTS.md (and CLAUDE.md) for coding assistants';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $out = Output::current();
        $out->compact();
        $out->line();

        $result = self::write(Env::basePath());
        $out->data($result);

        if ($out->dryRun && !$out->json) {
            foreach ($out->plan() as $entry) {
                $out->line(preg_replace('/^/m', '     ', rtrim((string) ($entry['diff'] ?? ''))));
            }
        }
        if ($result['agents'] === 'unchanged') {
            $out->say('LUANY-AI-002', [], 'info');
        }
        if (!$out->dryRun && $result['agents'] !== 'unchanged') {
            $out->say('LUANY-AI-001', ['path' => 'AGENTS.md']);
        }
        if (!$out->dryRun && $result['claude'] === 'created') {
            $out->say('LUANY-AI-001', ['path' => 'CLAUDE.md']);
        }
        $out->line();
    }

    /**
     * Write (or, with --dry-run, plan) AGENTS.md and CLAUDE.md in $base.
     *
     * @return array{agents: 'created'|'updated'|'unchanged', claude: 'created'|'kept', language: string, syntax: string, packages: array<string, string>}
     */
    public static function write(string $base): array
    {
        $out    = Output::current();
        $facts  = AgentsContext::facts($base);
        $agents = $base . '/AGENTS.md';

        $current = is_file($agents) ? (string) file_get_contents($agents) : null;
        $new     = AgentsContext::merge($current, AgentsContext::block($facts));

        $state = $current === null ? 'created' : ($current === $new ? 'unchanged' : 'updated');
        if ($state !== 'unchanged') {
            $out->planned($state === 'created' ? 'create' : 'update', 'AGENTS.md', self::diff($current, $new));
            if (!$out->dryRun && file_put_contents($agents, $new) === false) {
                throw new CommandError('LUANY-MAKE-005', ['path' => 'AGENTS.md']);
            }
        }

        // CLAUDE.md imports AGENTS.md (Claude Code reads CLAUDE.md). An
        // existing CLAUDE.md belongs to the developer: never touched.
        $claude = 'kept';
        if (!is_file($base . '/CLAUDE.md')) {
            $claude = 'created';
            $out->planned('create', 'CLAUDE.md', Output::diff('CLAUDE.md', "@AGENTS.md\n"));
            if (!$out->dryRun) {
                file_put_contents($base . '/CLAUDE.md', "@AGENTS.md\n");
            }
        }

        return [
            'agents'   => $state,
            'claude'   => $claude,
            'language' => $facts['language'],
            'syntax'   => $facts['syntax'],
            'packages' => $facts['packages'],
        ];
    }

    /** Unified diff: the whole file when new, otherwise the changed lines. */
    private static function diff(?string $old, string $new): string
    {
        if ($old === null) {
            return Output::diff('AGENTS.md', $new);
        }

        $a = explode("\n", rtrim($old, "\n"));
        $b = explode("\n", rtrim($new, "\n"));

        // Common head and tail; the middle is the change.
        $head = 0;
        while ($head < count($a) && $head < count($b) && $a[$head] === $b[$head]) {
            $head++;
        }
        $tail = 0;
        while ($tail < count($a) - $head && $tail < count($b) - $head
            && $a[count($a) - 1 - $tail] === $b[count($b) - 1 - $tail]) {
            $tail++;
        }

        $removed = array_slice($a, $head, count($a) - $head - $tail);
        $added   = array_slice($b, $head, count($b) - $head - $tail);

        return "--- a/AGENTS.md\n+++ b/AGENTS.md\n"
            . '@@ -' . ($head + 1) . ',' . count($removed) . ' +' . ($head + 1) . ',' . count($added) . " @@\n"
            . implode('', array_map(fn (string $l): string => "-{$l}\n", $removed))
            . implode('', array_map(fn (string $l): string => "+{$l}\n", $added));
    }
}
