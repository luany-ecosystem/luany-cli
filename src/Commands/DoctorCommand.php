<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Support\ProjectFinder;
use LuanyCli\Env;
use LuanyCli\Support\Text;

class DoctorCommand extends BaseCommand implements StructuredCommand
{
    /** @var list<array{group: string, name: string, status: string, value: string}> */
    private array $checks = [];

    private string $group = 'environment';

    private const ICONS = [
        'ok'      => "\033[32m✓\033[0m",
        'warning' => "\033[33m⚠\033[0m",
        'update'  => "\033[33m!\033[0m",
        'error'   => "\033[31m✗\033[0m",
        'skipped' => "\033[90m–\033[0m",
    ];

    public function name(): string
    {
        return 'doctor';
    }

    public function description(): string
    {
        return 'Check the Luany environment and project health';
    }

    public function requiresProject(): bool
    {
        return false;
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $out = Output::current();
        $this->checks = [];
        $this->group  = 'environment';
        $out->line("\n  \033[33m" . Text::t('Luany Environment Check') . "\033[0m");
        $out->line("  " . str_repeat('─', 50) . "\n");

        // ── Global checks ─────────────────────────────────────────────────────

        $this->check('PHP version', PHP_VERSION, version_compare(PHP_VERSION, '8.2.0', '>='));
        $this->checkExtension('pdo');
        $this->checkDriverExtension();
        $this->checkExtension('mbstring');
        $this->checkExtension('openssl');
        $this->checkExtension('json');
        $this->checkComposer();
        $this->checkCli();

        // ── Project checks ────────────────────────────────────────────────────

        $base = \LuanyCli\Env::basePath();

        if (!ProjectFinder::isLuanyProject($base)) {
            $this->report(false);
            $out->say('LUANY-DOCTOR-001', [], 'info');
            return;
        }

        $this->group = 'project';
        $out->line("\n  \033[33m" . Text::t('Project Health') . "\033[0m");
        $out->line("  " . str_repeat('─', 50) . "\n");

        $this->checkFile('.env',            $base . '/.env');
        $this->checkDir('vendor',           $base . '/vendor');
        $this->checkDir('vendor/luany/framework', $base . '/vendor/luany/framework');
        $usesDatabase = self::usesDatabase($base);
        if ($usesDatabase) {
            $this->checkDir('database/migrations', $base . '/database/migrations');
        }
        // APP_KEY (real environment first, then .env — like the app)
        try {
            $appKey = (string) \LuanyCli\Support\EnvRepository::load($base)->get('APP_KEY', '');
        } catch (\LuanyCli\Support\EnvException $e) {
            $this->row('.env', 'error', Text::t('not readable — check permissions'));
            $appKey = '';
        }
        $keyOk = !empty($appKey);
        // Recommended, not required: nothing in the framework reads APP_KEY yet.
        $this->row('APP_KEY', $keyOk ? 'ok' : 'warning', $keyOk ? Text::t('configured') : Text::t('not set — recommended: luany key:generate'));

        $this->checkFile('bootstrap/app.php',  $base . '/bootstrap/app.php');
        $this->checkFile('public/index.php',   $base . '/public/index.php');
        $this->checkFile('config/app.php',     $base . '/config/app.php');

        // Storage writability
        $this->checkWritable('storage/cache/views', $base . '/storage/cache/views');
        $this->checkWritable('storage/logs',        $base . '/storage/logs');        

        if ($usesDatabase) {
            $this->checkDatabase($base);
        } else {
            $this->row('database', 'skipped', Text::t('not used (luany/database not installed)'));
        }

        $this->report(true);
        $out->line();
    }

    /** One check: printed as a row, and kept for --json. */
    private function row(string $name, string $status, string $value): void
    {
        $this->checks[] = ['group' => $this->group, 'name' => $name, 'status' => $status, 'value' => $value];
        Output::current()->line('  ' . self::ICONS[$status] . '  ' . Text::pad(Text::t($name), 30) . ' ' . $value);
    }

    private function report(bool $inProject): void
    {
        Output::current()->data([
            'in_project' => $inProject,
            'healthy'    => !in_array('error', array_column($this->checks, 'status'), true),
            'checks'     => $this->checks,
        ]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** luany/database is optional: projects without it get no database checks. */
    public static function usesDatabase(string $base): bool
    {
        return is_dir($base . '/vendor/luany/database');
    }

    private function check(string $label, string $value, bool $ok): void
    {
        $this->row($label, $ok ? 'ok' : 'error', $value);
    }

    private function checkExtension(string $ext): void
    {
        $loaded = extension_loaded($ext);
        $this->row("ext/{$ext}", $loaded ? 'ok' : 'error', $loaded ? Text::t('loaded') : Text::t('missing'));
    }

    /**
     * PDO extension of the project's DB_CONNECTION (SQLite by default, like
     * the skeleton) — not always pdo_mysql.
     */
    private function checkDriverExtension(): void
    {
        try {
            $driver = \LuanyCli\Commands\MigrateBaseCommand::driver(\LuanyCli\Support\EnvRepository::load(Env::basePath()));
        } catch (\LuanyCli\Support\EnvException) {
            $driver = \LuanyCli\Commands\MigrateBaseCommand::DEFAULT_DRIVER; // reported in the project checks
        }

        $extension = \LuanyCli\Support\DriverCheck::extension($driver);
        if ($extension !== null) {
            $this->checkExtension($extension);
        }
    }

    private function checkFile(string $label, string $path): void
    {
        $exists = file_exists($path);
        $this->row($label, $exists ? 'ok' : 'error', $exists ? Text::t('found') : Text::t('missing'));
    }

    private function checkDir(string $label, string $path): void
    {
        $exists = is_dir($path);
        $this->row($label, $exists ? 'ok' : 'error', $exists ? Text::t('found') : Text::t('missing'));
    }

    private function checkComposer(): void
    {
        exec('composer --version 2>&1', $output, $code);
        $ok    = $code === 0;
        $value = $ok ? trim((string) preg_replace('/^Composer version /', '', $output[0] ?? '')) : Text::t('not found');
        $this->row('Composer', $ok ? 'ok' : 'error', $value);
    }

    private function checkCli(): void
    {
        $version = 'unknown';
        if (class_exists(\Composer\InstalledVersions::class)) {
            $v = \Composer\InstalledVersions::getPrettyVersion('luany/cli');
            if ($v !== null) {
                $version = preg_replace('/\+.+$/', '', $v);
            }
        }
        $latest = \LuanyCli\Support\UpdateChecker::newerThan((string) $version);
        if ($latest !== null) {
            $this->row('luany/cli', 'update', Text::t('{version} → {latest} available (luany self-update)', ['version' => $version, 'latest' => $latest]));
            return;
        }
        $this->row('luany/cli', 'ok', (string) $version);
    }

    private function checkDatabase(string $base): void
    {
        try {
            $env = \LuanyCli\Support\EnvRepository::load($base);
        } catch (\LuanyCli\Support\EnvException $e) {
            $this->row('database connection', 'error', Text::t('.env exists but is not readable'));
            return;
        }

        if (!$env->hasFile() && !$env->has('DB_HOST') && !$env->has('DB_NAME') && !$env->has('DB_CONNECTION')) {
            $this->row('database connection', 'error', Text::t('.env not found and no DB_* environment variables'));
            return;
        }

        $source = $env->isFromEnvironment('DB_HOST') || $env->isFromEnvironment('DB_NAME')
            ? Text::t(' (from environment)')
            : '';

        $driver  = \LuanyCli\Commands\MigrateBaseCommand::driver($env);
        $problem = \LuanyCli\Support\DriverCheck::problem($driver);
        if ($problem !== null) {
            $this->row('database driver', 'error', $problem);
            return;
        }

        try {
            $pdo    = \LuanyCli\Commands\MigrateBaseCommand::connect($env, $base);
            $driver = (string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
            $this->row('database connection', 'ok', "ok ({$driver}){$source}");

            try {
                $pdo->query('SELECT 1 FROM _migrations LIMIT 1');
                $exists = true;
            } catch (\PDOException) {
                $exists = false;
            }
            $this->row('_migrations table', $exists ? 'ok' : 'warning', $exists ? Text::t('found') : Text::t('not found — run: luany migrate'));

        } catch (\PDOException $e) {
            $this->row('database connection', 'error', $e->getMessage());
        }
    }

    private function checkWritable(string $label, string $path): void
    {
        $ok = is_dir($path) && is_writable($path);
        $this->row($label, $ok ? 'ok' : 'error', $ok ? Text::t('writable') : Text::t('not writable'));
    }
}

