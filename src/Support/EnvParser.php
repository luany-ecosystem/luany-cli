<?php

namespace LuanyCli\Support;

class EnvParser
{
    /**
     * Parse a .env file as the application does (vlucas/phpdotenv): comments
     * after a value, "export KEY=…", quotes and their escapes.
     *
     * @return array<string, string>
     */
    public static function parse(string $filePath): array
    {
        return is_file($filePath) ? self::parseText((string) file_get_contents($filePath)) : [];
    }

    /** @return array<string, string> */
    public static function parseText(string $text): array
    {
        $result = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (preg_match('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_.]*)\s*=\s*(.*)$/', $line, $m) !== 1) {
                continue;
            }
            $result[$m[1]] = self::value($m[2]);
        }

        return $result;
    }

    private static function value(string $raw): string
    {
        if (preg_match('/^"((?:[^"\\\\]|\\\\.)*)"/', $raw, $m) === 1) {
            return strtr($m[1], ['\\\\' => '\\', '\\"' => '"', '\\$' => '$', '\\n' => "\n", '\\r' => "\r", '\\t' => "\t"]);
        }
        if (preg_match("/^'([^']*)'/", $raw, $m) === 1) {
            return $m[1];
        }

        // Unquoted: a # after a space starts a comment.
        return trim((string) preg_replace('/(^|\s)#.*$/', '', $raw));
    }
}
