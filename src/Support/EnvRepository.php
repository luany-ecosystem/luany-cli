<?php

namespace LuanyCli\Support;

/**
 * EnvRepository
 *
 * Resolves configuration the same way the application does
 * (luany/framework loads .env with Dotenv::createImmutable):
 *
 *   1. real environment variables ($_ENV, $_SERVER, getenv()) win
 *   2. values from the project's .env file fill the gaps
 *
 * So Docker, CI and PaaS deployments that inject DB_* variables make the CLI
 * talk to the same database as the app.
 *
 * An .env file that exists but cannot be read is an error — never a silent
 * fallback to defaults.
 */
final class EnvRepository
{
    /** @var array<string, string> */
    private array $values;

    /**
     * @param array<string, string> $fileValues
     */
    private function __construct(array $fileValues, private readonly bool $hasFile)
    {
        $this->values = $fileValues;
    }

    /**
     * @throws EnvException When .env exists but is not readable.
     */
    public static function load(string $basePath): self
    {
        $file = rtrim($basePath, '/\\') . '/.env';

        if (!file_exists($file)) {
            return self::encrypted(rtrim($basePath, '/\\')) ?? new self([], false);
        }

        if (!is_file($file) || !is_readable($file)) {
            throw new EnvException(
                Text::t(".env exists but cannot be read: {file}\n     Check its permissions (e.g. chmod 640 .env and make sure your user can read it).", ['file' => $file])
            );
        }

        return new self(EnvParser::parse($file), true);
    }

    /**
     * Deployed with .env.{environment}.encrypted and no .env: the framework
     * decrypts it, as it does for the application. Null when there is none.
     *
     * @throws EnvException When there is one that cannot be read (no key, wrong key)
     */
    private static function encrypted(string $basePath): ?self
    {
        if ((glob($basePath . '/.env*.encrypted') ?: []) === [] || !is_file($basePath . '/vendor/autoload.php')) {
            return null;
        }
        require_once $basePath . '/vendor/autoload.php';

        $read = self::reader('Luany\\Framework\\Support\\Env');
        if ($read === null) {
            return null;
        }
        try {
            /** @var array{values: array<string, string>, encrypted: bool} $file */
            $file = $read($basePath);
        } catch (\Throwable $e) {
            throw new EnvException($e->getMessage(), 0, $e);
        }

        return $file['encrypted'] ? new self($file['values'], true) : null;
    }

    /** Env::fileValues(), in the frameworks that have it. */
    private static function reader(string $class): ?callable
    {
        $read = [$class, 'fileValues'];

        return is_callable($read) ? $read : null;
    }

    public function hasFile(): bool
    {
        return $this->hasFile;
    }

    /**
     * Value of $key: real environment first, then .env, then $default.
     */
    public function get(string $key, ?string $default = null): ?string
    {
        $real = self::fromProcess($key);

        if ($real !== null) {
            return $real;
        }

        return $this->values[$key] ?? $default;
    }

    /**
     * Whether $key is defined in the real environment or in .env.
     */
    public function has(string $key): bool
    {
        return self::fromProcess($key) !== null || array_key_exists($key, $this->values);
    }

    /**
     * Whether $key comes from the real environment (not from .env).
     */
    public function isFromEnvironment(string $key): bool
    {
        return self::fromProcess($key) !== null;
    }

    private static function fromProcess(string $key): ?string
    {
        foreach ([$_ENV[$key] ?? null, $_SERVER[$key] ?? null] as $value) {
            if (is_scalar($value)) {
                return (string) $value;
            }
        }

        $value = getenv($key);

        return $value === false ? null : $value;
    }
}
