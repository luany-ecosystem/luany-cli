<?php

namespace LuanyCli\Commands;

use LuanyCli\Support\PageCache;
use LuanyCli\BaseCommand;
use LuanyCli\Env;
use LuanyCli\Support\Text;

/**
 * optimize — production caches in storage/cache/:
 *
 *   env.php      the parsed .env (mode 0600)
 *   config.php   every config/*.php merged
 *   routes.php   the route table (same as route:cache)
 *   preload.php  the classes a request loads, for opcache.preload
 *
 * Needs luany/framework 1.15+ for the env and config caches. Outside
 * production the framework ignores a cache older than .env or config/;
 * with APP_ENV=production it trusts it, so run this on every deploy.
 *
 * With an encrypted environment (no .env) the env and config caches would
 * hold the secrets decrypted, so they are skipped unless --allow-decrypted.
 */
class OptimizeCommand extends BaseCommand
{
    public const ENV_FILE     = 'storage/cache/env.php';
    public const CONFIG_FILE  = 'storage/cache/config.php';
    public const PRELOAD_FILE = 'storage/cache/preload.php';

    public function name(): string
    {
        return 'optimize';
    }

    public function description(): string
    {
        return 'Cache env, config, routes and a preload list for production (--allow-decrypted)';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $code = self::run(Env::basePath(), in_array('--allow-decrypted', $args, true));
        if ($code !== 0) {
            exit($code);
        }
    }

    public static function run(string $base, bool $allowDecrypted = false): int
    {
        $base = rtrim($base, '/\\');

        if (!is_file($base . '/vendor/autoload.php')) {
            echo "\n  \033[31m✗\033[0m  " . Text::t('vendor/autoload.php not found. Run: composer install') . "\n\n";
            return 1;
        }
        if (!is_file($base . '/bootstrap/app.php')) {
            echo "\n  \033[31m✗\033[0m  " . Text::t('bootstrap/app.php not found — is this a Luany project?') . "\n\n";
            return 1;
        }

        require_once $base . '/vendor/autoload.php';
        $envClass    = 'Luany\\Framework\\Support\\Env';
        $configClass = 'Luany\\Framework\\Support\\Config';
        // The project's framework, not the CLI's dev dependency, decides this.
        // @phpstan-ignore function.alreadyNarrowedType, function.alreadyNarrowedType
        if (!method_exists($envClass, 'writeCache') || !method_exists($configClass, 'writeCache')) {
            echo "\n  \033[31m✗\033[0m  " . Text::t('optimize needs luany/framework 1.15 or later (composer update luany/framework).') . "\n\n";
            return 1;
        }

        // Start from the real files: an old cache must not feed the new one.
        OptimizeClearCommand::remove($base, quiet: true);

        echo "\n";
        $failed = false;

        // A deploy changes code and templates: pages stored by the old release must go.
        if (PageCache::forget($base)) {
            echo "  \033[32m✓\033[0m  " . Text::t('Cached pages forgotten (new page cache epoch)') . "\n";
        }

        // env.php holds secrets: keep every cache out of git, even in projects
        // whose .gitignore predates optimize.
        if (self::ignoreCaches($base)) {
            echo "  \033[32m✓\033[0m  " . Text::t('storage/cache/.gitignore keeps the caches out of git') . "\n";
        }

        try {
            $encrypted = $envClass::fileValues($base)['encrypted'];
        } catch (\Throwable $e) {
            echo "  \033[31m✗\033[0m  " . Text::t('Could not read the environment: {error}', ['error' => $e->getMessage()]) . "\n\n";
            return 1;
        }
        $skipSecrets = $encrypted && !$allowDecrypted;

        if ($skipSecrets) {
            echo "  \033[33m→\033[0m  " . Text::t('Env and config not cached: the environment is encrypted and the caches would hold the secrets decrypted.') . "\n"
                . "     " . Text::t("Pass \033[36m--allow-decrypted\033[0m to cache them anyway.") . "\n";
        } else {
            $count = $envClass::writeCache($base, $allowDecrypted);
            echo "  \033[32m✓\033[0m  " . Text::t($count === 1 ? 'Env cached (1 variable)' : 'Env cached ({count} variables)', ['count' => $count]) . ' → ' . self::ENV_FILE . "\n";

            $level = ob_get_level();
            ob_start();
            try {
                $app    = (static fn (string $file) => require $file)($base . '/bootstrap/app.php');
                $kernel = is_object($app) && method_exists($app, 'make') ? $app->make('Luany\\Framework\\Http\\Kernel') : null;
                $path   = is_object($kernel) && method_exists($kernel, 'configCachePath') ? $kernel->configCachePath() : null;
                $count  = $path === null ? null : $configClass::writeCache($app->configPath(), $path);
                self::endBuffers($level);
                echo $count === null
                    ? "  \033[33m→\033[0m  " . Text::t("Config not cached: the config cache is disabled in your HTTP Kernel (\$configCacheFile = '').") . "\n"
                    : "  \033[32m✓\033[0m  " . Text::t($count === 1 ? 'Config cached (1 file)' : 'Config cached ({count} files)', ['count' => $count]) . ' → ' . self::CONFIG_FILE . "\n";
            } catch (\Throwable $e) {
                self::endBuffers($level);
                echo "  \033[31m✗\033[0m  " . Text::t('Config not cached: {error}', ['error' => $e->getMessage()]) . "\n";
                $failed = true;
            }
        }

        $level = ob_get_level();
        ob_start();
        $routes = RouteCacheCommand::run($base);
        $routeOutput = trim((string) ob_get_clean());
        self::endBuffers($level);
        echo '  ' . preg_replace('/^\s+/m', '  ', $routeOutput) . "\n";
        $failed = $failed || $routes !== 0;

        $classes = self::writePreload($base);
        echo "  \033[32m✓\033[0m  " . Text::t('Preload list ({classes} classes)', ['classes' => $classes]) . " → " . self::PRELOAD_FILE . "\n"
            . "     " . Text::t('Used only when php.ini has') . " \033[36mopcache.preload={$base}/" . self::PRELOAD_FILE . "\033[0m\n"
            . "     " . Text::t('(and opcache.preload_user); restart PHP after each deploy.') . "\n\n"
            . "     " . Text::t("Run \033[36mluany optimize:clear\033[0m to go back to reading the files.") . "\n\n";

        return $failed ? 1 : 0;
    }

    /**
     * Write storage/cache/preload.php from the classes loaded so far (the
     * route:cache boot), limited to the project's app/ and vendor/.
     */
    private static function writePreload(string $base): int
    {
        $skip = ['/vendor/composer/', '/vendor/luany/cli/', '/vendor/phpunit/', '/vendor/phpstan/'];
        $classes = [];
        foreach (array_merge(get_declared_interfaces(), get_declared_traits(), get_declared_classes()) as $name) {
            $file = (new \ReflectionClass($name))->getFileName();
            if ($file === false || !str_starts_with($file, $base . '/')) {
                continue;
            }
            $relative = substr($file, strlen($base));
            if (!str_starts_with($relative, '/vendor/') && !str_starts_with($relative, '/app/')) {
                continue;
            }
            foreach ($skip as $prefix) {
                if (str_starts_with($relative, $prefix)) {
                    continue 2;
                }
            }
            $classes[] = $name;
        }
        sort($classes);

        $php = "<?php\n\n// Written by `luany optimize` for opcache.preload. Run `luany optimize:clear` to remove it.\n"
            . "// Loads each class through Composer, so parents and interfaces are linked in the right order.\n\n"
            . "require dirname(__DIR__, 2) . '/vendor/autoload.php';\n\n"
            . "foreach (" . var_export($classes, true) . " as \$class) {\n"
            . "    class_exists(\$class) || interface_exists(\$class) || trait_exists(\$class);\n"
            . "}\n";
        $file = $base . '/' . self::PRELOAD_FILE;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }
        file_put_contents($file, $php, LOCK_EX);

        return count($classes);
    }

    /**
     * Make sure storage/cache/.gitignore lists the four cache files.
     *
     * @return bool whether the file was created or changed
     */
    public static function ignoreCaches(string $base): bool
    {
        $file    = $base . '/storage/cache/.gitignore';
        $current = is_file($file) ? (string) file_get_contents($file) : '';
        $lines   = array_map('trim', explode("\n", $current));
        $missing = array_values(array_diff(['/env.php', '/config.php', '/routes.php', '/preload.php'], $lines));
        if ($missing === []) {
            return false;
        }
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }
        $prefix = $current === '' ? "# Written by `luany optimize`: env.php holds secrets.\n" : (str_ends_with($current, "\n") ? '' : "\n");
        file_put_contents($file, $current . $prefix . implode("\n", $missing) . "\n");

        return true;
    }

        private static function endBuffers(int $level): void
    {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    }
}
