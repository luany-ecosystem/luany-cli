<?php

namespace LuanyCli;

use LuanyCli\Support\NameValidator;
use LuanyCli\Support\Text;

/**
 * BaseCommand
 *
 * Abstract base for all CLI commands.
 * Defaults requiresProject() to true — the vast majority of commands
 * must run inside a valid, installed Luany project.
 *
 * Override requiresProject() and return false for commands that
 * are informational and run anywhere (e.g. about, list).
 */
abstract class BaseCommand implements CommandInterface
{
    public function requiresProject(): bool
    {
        return true;
    }

    /**
     * Validate a class name (converting snake/kebab-case to StudlyCase)
     * and append $suffix if missing.
     *
     * @throws \LuanyCli\Support\InvalidNameException
     */
    protected function normalizeName(string $name, string $suffix): string
    {
        $name = NameValidator::className($name);
        return str_ends_with($name, $suffix) ? $name : $name . $suffix;
    }

    /**
     * Stop on an option the command does not know: a mistyped --dry-run must
     * not run the migrations for real.
     *
     * @param array<int, string> $args
     * @param list<string>       $known options accepted, e.g. ['--seed', '--class=']
     */
    protected static function rejectUnknownOptions(array $args, array $known = []): void
    {
        foreach ($args as $arg) {
            $name = str_contains($arg, '=') ? strstr($arg, '=', true) . '=' : $arg;
            if (str_starts_with($arg, '-') && !in_array($name, $known, true)) {
                throw new \InvalidArgumentException(Text::t('Unknown option [{arg}].', ['arg' => $arg]) . ($known === [] ? '' : ' ' . Text::t('Options: {list}.', ['list' => implode(', ', $known)])));
            }
        }
    }

    /**
     * Validate a "Sub/Dir/Name" class path and append $suffix to the class.
     *
     * @return array{subPath: string, className: string}
     * @throws \LuanyCli\Support\InvalidNameException
     */
    protected function normalizeClassPath(string $name, string $suffix): array
    {
        $parsed = NameValidator::classPath($name);

        return [
            'subPath'   => implode('/', $parsed['segments']),
            'className' => $this->normalizeName($parsed['class'], $suffix),
        ];
    }
}

