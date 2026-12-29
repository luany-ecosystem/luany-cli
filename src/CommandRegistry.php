<?php

namespace LuanyCli;

class CommandRegistry
{
    /** @var array<string, CommandInterface> */
    private array $commands = [];

    public function register(CommandInterface $command): void
    {
        $this->commands[$command->name()] = $command;
    }

    /** @var array<string, string> alias => command name */
    private array $aliases = [];

    public function alias(string $alias, string $name): void
    {
        $this->aliases[$alias] = $name;
    }

    public function get(string $name): ?CommandInterface
    {
        return $this->commands[$name] ?? $this->commands[$this->aliases[$name] ?? ''] ?? null;
    }

    /** The command (or alias) most like a mistyped name; null when none is. */
    public function nearest(string $name): ?string
    {
        $best = null;
        $most = 0.65;
        foreach (array_merge(array_keys($this->commands), array_keys($this->aliases)) as $candidate) {
            similar_text($name, $candidate, $percent);
            $likeness = max($percent / 100, 1 - levenshtein(substr($name, 0, 60), $candidate) / max(strlen($name), strlen($candidate)));
            if ($likeness > $most) {
                $most = $likeness;
                $best = $candidate;
            }
        }

        return $best;
    }

    /** @return array<string, CommandInterface> */
    public function all(): array
    {
        return $this->commands;
    }

    public function has(string $name): bool
    {
        return isset($this->commands[$name]);
    }
}

