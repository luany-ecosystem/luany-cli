<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\CommandRegistry;
use LuanyCli\Output\Output;

class ListCommand extends BaseCommand
{
    public function requiresProject(): bool
    {
        return false;
    }

    public function __construct(private CommandRegistry $registry) {}

    public function name(): string
    {
        return 'list';
    }

    public function description(): string
    {
        return 'List all available commands';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $text     = Output::current()->text;
        $commands = $this->registry->all();

        echo "\n  \033[32m" . $text->text('LUANY-CLI-009') . "\033[0m   luany <" . $text->text('LUANY-CLI-011') . '> [' . $text->text('LUANY-CLI-012') . "]\n\n";
        echo "  \033[32m" . $text->text('LUANY-CLI-010') . "\033[0m\n";

        $width = max(array_map(strlen(...), array_keys($commands)));
        foreach ($commands as $name => $command) {
            echo "    \033[36m" . str_pad($name, $width) . "\033[0m   " . $text->describe($command) . "\n";
        }

        echo "\n";
    }
}

