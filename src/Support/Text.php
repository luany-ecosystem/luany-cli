<?php

namespace LuanyCli\Support;

use LuanyCli\Output\Messages;
use LuanyCli\Output\Output;

/**
 * Texts for the developer that have no stable message code (see Messages):
 * the English text is written where it is used, and is the key of its
 * translation in Resources/messages/texts.pt.php.
 *
 *   Text::t('Port {port} is already in use.', ['port' => $port]);
 */
final class Text
{
    /** @param array<string, string|int> $params */
    public static function t(string $english, array $params = []): string
    {
        $text = $english;
        if (Output::current()->text->language === 'pt') {
            $text = Messages::catalog('texts.pt')[$english] ?? $english;
        }
        $replace = [];
        foreach ($params as $name => $value) {
            $replace['{' . $name . '}'] = (string) $value;
        }

        return strtr($text, $replace);
    }

    /** str_pad() that counts letters, not bytes: "Ação" has four. */
    public static function pad(string $text, int $width): string
    {
        return $text . str_repeat(' ', max(0, $width - mb_strlen($text)));
    }
}
