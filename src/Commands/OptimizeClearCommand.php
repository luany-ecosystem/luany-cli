<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Env;

/**
 * optimize:clear — delete the caches written by `luany optimize`
 * (env, config, routes, preload).
 */
class OptimizeClearCommand extends BaseCommand
{
    public function name(): string
    {
        return 'optimize:clear';
    }

    public function description(): string
    {
        return 'Delete the caches written by optimize (env, config, routes, preload)';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        self::remove(Env::basePath());
    }

    /**
     * @return int number of files removed
     */
    public static function remove(string $base, bool $quiet = false): int
    {
        $base    = rtrim($base, '/\\');
        $removed = 0;
        foreach ([OptimizeCommand::ENV_FILE, OptimizeCommand::CONFIG_FILE, RouteCacheCommand::DEFAULT_PATH, OptimizeCommand::PRELOAD_FILE] as $file) {
            if (is_file($base . '/' . $file) && @unlink($base . '/' . $file)) {
                $removed++;
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($base . '/' . $file, true);
                }
            }
        }
        if (!$quiet) {
            echo $removed === 0
                ? "\n  \033[33m→\033[0m  No optimize caches to remove.\n\n"
                : "\n  \033[32m✓\033[0m  Optimize caches removed ({$removed} file" . ($removed === 1 ? '' : 's') . "). The app reads .env, config/ and routes/ again.\n\n";
        }

        return $removed;
    }
}
