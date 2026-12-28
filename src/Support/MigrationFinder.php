<?php

namespace LuanyCli\Support;

/**
 * MigrationFinder
 *
 * Migrations are named YYYY_MM_DD_HHMMSS_{name}.php and declare a class
 * derived from {name}. Two files with the same {name} declare the same class,
 * which makes the migration runner fatal with "cannot redeclare class".
 */
final class MigrationFinder
{
    /**
     * YYYY_MM_DD_HHMMSS for a new migration: now, or one second after the
     * newest one. Two created in the same second would run in alphabetical
     * order, before the table they reference.
     */
    public static function nextTimestamp(string $dir): string
    {
        $next = date('Y_m_d_His');
        foreach (glob(rtrim($dir, '/') . '/*.php') ?: [] as $file) {
            if (preg_match('/^\d{4}_\d{2}_\d{2}_\d{6}(?=_)/', basename($file), $m) === 1 && $m[0] >= $next) {
                $last = \DateTimeImmutable::createFromFormat('Y_m_d_His', $m[0]);
                $next = $last === false ? $next : $last->modify('+1 second')->format('Y_m_d_His');
            }
        }

        return $next;
    }

    /**
     * Return the file name of an existing migration called $name, or null.
     */
    public static function find(string $dir, string $name): ?string
    {
        $pattern = '/^\d{4}_\d{2}_\d{2}_\d{6}_' . preg_quote($name, '/') . '\.php$/';

        foreach (glob(rtrim($dir, '/') . '/*.php') ?: [] as $file) {
            $base = basename($file);
            if (preg_match($pattern, $base)) {
                return $base;
            }
        }

        return null;
    }
}
