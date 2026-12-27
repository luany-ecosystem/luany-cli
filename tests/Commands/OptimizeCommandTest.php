<?php

namespace LuanyCli\Tests\Commands;

use Luany\Core\Routing\Route;
use LuanyCli\Commands\OptimizeClearCommand;
use LuanyCli\Commands\OptimizeCommand;
use LuanyCli\Commands\RouteCacheCommand;
use PHPUnit\Framework\TestCase;

/**
 * Runs optimize / optimize:clear against a minimal real Luany project
 * (luany/framework from the CLI's dev dependencies, 1.15+).
 */
class OptimizeCommandTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        if (!method_exists('Luany\\Framework\\Support\\Env', 'writeCache')) {
            $this->markTestSkipped('needs luany/framework 1.15+');
        }
        $this->base = sys_get_temp_dir() . '/luany_optimize_' . uniqid();
        foreach (['vendor', 'bootstrap', 'routes', 'storage/cache', 'config', 'views', 'app'] as $dir) {
            mkdir($this->base . '/' . $dir, 0755, true);
        }
        file_put_contents($this->base . '/vendor/autoload.php', '<?php require_once ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ';');
        file_put_contents($this->base . '/bootstrap/app.php', <<<'PHP'
<?php
require __DIR__ . '/../vendor/autoload.php';
Luany\Framework\Support\Env::reset();
Luany\Framework\Support\Env::load(dirname(__DIR__));
$app = new Luany\Framework\Application(dirname(__DIR__));
$app->singleton(Luany\Framework\Http\Kernel::class, fn ($app) => new Luany\Framework\Http\Kernel($app));
return $app;
PHP);
        file_put_contents($this->base . '/.env', "OPT_APP_NAME=\"Optimized\"\n");
        file_put_contents($this->base . '/config/app.php', "<?php return ['name' => Luany\\Framework\\Support\\Env::get('OPT_APP_NAME', 'none'), 'env' => 'production'];");
        file_put_contents($this->base . '/routes/http.php', "<?php\nLuany\\Core\\Routing\\Route::get('/', ['App\\\\Controllers\\\\HomeController', 'index']);\n");
        Route::reset();
    }

    protected function tearDown(): void
    {
        if (!isset($this->base)) {
            return;
        }
        Route::reset();
        \Luany\Framework\Support\Env::reset();
        unset($_ENV['OPT_APP_NAME'], $_SERVER['OPT_APP_NAME']);
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    /** @return array{int, string} */
    private function optimize(bool $allowDecrypted = false): array
    {
        ob_start();
        $code = OptimizeCommand::run($this->base, $allowDecrypted);
        return [$code, (string) ob_get_clean()];
    }

    public function test_names(): void
    {
        $this->assertSame('optimize', (new OptimizeCommand())->name());
        $this->assertSame('optimize:clear', (new OptimizeClearCommand())->name());
    }

    public function test_writes_the_four_caches(): void
    {
        [$code, $out] = $this->optimize();

        $this->assertSame(0, $code, $out);
        $this->assertSame(['OPT_APP_NAME' => 'Optimized'], require $this->base . '/' . OptimizeCommand::ENV_FILE);
        $this->assertSame(0600, fileperms($this->base . '/' . OptimizeCommand::ENV_FILE) & 0777);
        $config = require $this->base . '/' . OptimizeCommand::CONFIG_FILE;
        $this->assertSame('Optimized', $config['app']['name']);
        $this->assertFileExists($this->base . '/' . RouteCacheCommand::DEFAULT_PATH);

        $preload = (string) file_get_contents($this->base . '/' . OptimizeCommand::PRELOAD_FILE);
        $this->assertStringContainsString("dirname(__DIR__, 2) . '/vendor/autoload.php'", $preload);
        $this->assertStringContainsString('opcache.preload', $out);
    }

    public function test_a_deploy_forgets_cached_pages(): void
    {
        [, $out] = $this->optimize();
        $this->assertStringNotContainsString('Cached pages', $out, 'no page cache yet: nothing to say');

        mkdir($this->base . '/storage/cache/pages', 0755, true);
        file_put_contents($this->base . '/storage/cache/pages/epoch', 'previous-release');
        [$code, $out] = $this->optimize();

        $this->assertSame(0, $code, $out);
        $this->assertNotSame('previous-release', file_get_contents($this->base . '/storage/cache/pages/epoch'));
        $this->assertStringContainsString('Cached pages forgotten', $out);
    }

    public function test_caches_are_kept_out_of_git(): void
    {
        file_put_contents($this->base . '/storage/cache/.gitignore', "/custom");

        $this->optimize();
        $this->assertSame("/custom\n/env.php\n/config.php\n/routes.php\n/preload.php\n", file_get_contents($this->base . '/storage/cache/.gitignore'));

        $this->assertFalse(OptimizeCommand::ignoreCaches($this->base), 'already complete');
    }

    public function test_an_old_cache_does_not_feed_the_new_one(): void
    {
        $this->optimize();
        file_put_contents($this->base . '/.env', "OPT_APP_NAME=\"Renamed\"\n");
        \Luany\Framework\Support\Env::reset();
        unset($_ENV['OPT_APP_NAME'], $_SERVER['OPT_APP_NAME']);
        Route::reset();

        [$code, $out] = $this->optimize();

        $this->assertSame(0, $code, $out);
        $config = require $this->base . '/' . OptimizeCommand::CONFIG_FILE;
        $this->assertSame('Renamed', $config['app']['name']);
    }

    public function test_encrypted_env_skips_the_secret_caches(): void
    {
        $cipher = 'Luany\\Framework\\Support\\EnvironmentCipher';
        $key = $cipher::generateKey();
        unlink($this->base . '/.env');
        file_put_contents($this->base . '/' . $cipher::fileName(), $cipher::encrypt("OPT_APP_NAME=secret\n", $key));
        putenv('LUANY_ENV_KEY=' . $key);

        try {
            [$code, $out] = $this->optimize();
            $this->assertSame(0, $code, $out);
            $this->assertStringContainsString('--allow-decrypted', $out);
            $this->assertFileDoesNotExist($this->base . '/' . OptimizeCommand::ENV_FILE);
            $this->assertFileDoesNotExist($this->base . '/' . OptimizeCommand::CONFIG_FILE);
            $this->assertFileExists($this->base . '/' . RouteCacheCommand::DEFAULT_PATH);
        } finally {
            putenv('LUANY_ENV_KEY');
        }
    }

    public function test_clear_removes_everything(): void
    {
        $this->optimize();

        ob_start();
        $removed = OptimizeClearCommand::remove($this->base);
        $out = (string) ob_get_clean();

        $this->assertSame(4, $removed);
        $this->assertStringContainsString('removed (4 files)', $out);
        foreach ([OptimizeCommand::ENV_FILE, OptimizeCommand::CONFIG_FILE, OptimizeCommand::PRELOAD_FILE, RouteCacheCommand::DEFAULT_PATH] as $file) {
            $this->assertFileDoesNotExist($this->base . '/' . $file);
        }
    }
}
