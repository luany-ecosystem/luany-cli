<?php

namespace LuanyCli\Support;

/** The application's data cache (cache(), luany/framework 1.19), seen from the CLI. */
final class DataCache
{
    /**
     * Forget every value kept in files.
     *
     * @return int values removed
     */
    public static function flush(string $basePath): int
    {
        $removed = 0;
        // The store's own files: two letters of the hash, then the hash. "lock" stays: another process may hold it.
        foreach (glob(self::directory($basePath) . '/??/*') ?: [] as $file) {
            if (preg_match('/^[0-9a-f]{40}$/', basename($file)) === 1 && @unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }

    /** CACHE_PATH (relative to the project, or absolute), else storage/cache/data. */
    public static function directory(string $basePath): string
    {
        return ProjectPath::fromEnv($basePath, 'CACHE_PATH', 'storage/cache/data');
    }
}
