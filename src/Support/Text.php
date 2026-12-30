<?php

namespace LuanyCli\Support;

/**
 * Texts for the developer that have no stable message code (see Messages),
 * written where they are used:
 *
 *   Text::t('Port {port} is already in use.', ['port' => $port]);
 */
final class Text
{
    /** @param array<string, string|int> $params */
    public static function t(string $text, array $params = []): string
    {
        $replace = [];
        foreach ($params as $name => $value) {
            $replace['{' . $name . '}'] = (string) $value;
        }

        return strtr($text, $replace);
    }

    /** str_pad() that counts letters, not bytes: "Café" has four. */
    public static function pad(string $text, int $width): string
    {
        return $text . str_repeat(' ', max(0, $width - mb_strlen($text)));
    }
}
