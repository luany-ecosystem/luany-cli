<?php

namespace LuanyCli\Output;

use LuanyCli\CommandInterface;

/**
 * Message catalog with stable codes (LUANY-<AREA>-<NNN>).
 *
 * The code never changes between versions; the text may.
 * Templates use :name placeholders.
 */
final class Messages
{
    /** @var array<string, string>|null */
    private static ?array $catalog = null;

    /** @param array<string, string|int> $params */
    public function text(string $code, array $params = []): string
    {
        return self::fill(self::catalog()[$code] ?? $code, $params);
    }

    /** What a command does, for the list and --help. */
    public function describe(CommandInterface $command): string
    {
        return self::catalog()['cmd.' . $command->name()] ?? $command->description();
    }

    /** "Controller created" for a generated kind. */
    public function created(string $kind): string
    {
        return $this->text("kind.{$kind}.created");
    }

    /** @return array<string, string> */
    public static function catalog(): array
    {
        return self::$catalog ??= require dirname(__DIR__) . '/Resources/messages/en.php';
    }

    /** @param array<string, string|int> $params */
    private static function fill(string $template, array $params): string
    {
        if ($params === []) {
            return $template;
        }
        uksort($params, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($params as $key => $value) {
            $template = str_replace(':' . $key, (string) $value, $template);
        }

        return $template;
    }
}
