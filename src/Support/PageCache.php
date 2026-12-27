<?php

namespace LuanyCli\Support;

/**
 * The application's page cache (luany/framework 1.17), seen from the CLI.
 *
 * Migrations, seeders and deploys change data or templates without going
 * through the application, so its stored pages cannot know. Writing a new
 * token to the cache's "epoch" file makes every running process forget all
 * of them at once (the framework compares each page's epoch with the file).
 */
final class PageCache
{
    /**
     * Forget every stored page. Returns false when there is nothing to forget
     * (the page cache never ran here, or its directory is not writable).
     */
    public static function forget(string $basePath): bool
    {
        $file = self::directory($basePath) . '/epoch';
        if (!is_file($file)) {
            return false;
        }

        $tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($tmp, bin2hex(random_bytes(8))) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }

        return true;
    }

    /** PAGE_CACHE_PATH (relative to the project, or absolute), else storage/cache/pages. */
    public static function directory(string $basePath): string
    {
        $basePath = rtrim($basePath, '/\\');
        try {
            $path = (string) EnvRepository::load($basePath)->get('PAGE_CACHE_PATH', '');
        } catch (\Throwable) {
            $path = '';
        }
        if ($path === '') {
            return $basePath . '/storage/cache/pages';
        }

        return str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1 ? rtrim($path, '/\\') : $basePath . '/' . trim($path, '/\\');
    }
}
