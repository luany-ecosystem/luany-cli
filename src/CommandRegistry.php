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

    public function get(string $name): ?CommandInterface
    {
        return $this->commands[$name] ?? null;
    }

    /** The command most like a mistyped name; null when none is. */
    public function nearest(string $name): ?string
    {
        $best = null;
        $most = 0.65;
        foreach (array_keys($this->commands) as $candidate) {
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

