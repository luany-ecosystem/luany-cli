<?php

namespace LuanyCli\Support;

/**
 * The generated part of a project's AGENTS.md: what a coding assistant
 * (Claude Code, Copilot, Cursor, Codex…) must know to write Luany code
 * instead of guessing from other frameworks.
 *
 * Built from the project itself (installed luany/* packages), never from
 * secret values: of the .env only DB_CONNECTION is read.
 */
final class AgentsContext
{
    public const BEGIN = '<!-- luany:begin -->';
    public const END   = '<!-- luany:end -->';

    public const DOCS = 'https://github.com/luany-ecosystem/docs';

    /**
     * @return array{packages: array<string, string>, database: string|null, services: bool}
     */
    public static function facts(string $base): array
    {
        $packages = self::packages($base);

        return [
            'packages' => $packages,
            'database' => isset($packages['luany/database'])
                ? strtolower(ProjectSettings::get($base, 'DB_CONNECTION', 'sqlite'))
                : null,
            'services' => is_dir($base . '/vendor/luany/framework/src/Queue'), // luany/framework 1.22
        ];
    }

    /**
     * luany/* packages → installed version (vendor/composer/installed.json),
     * or the composer.json constraint when nothing is installed yet.
     *
     * @return array<string, string>
     */
    public static function packages(string $base): array
    {
        $found = [];

        $installed = json_decode((string) @file_get_contents($base . '/vendor/composer/installed.json'), true);
        foreach ((is_array($installed) ? ($installed['packages'] ?? $installed) : []) as $package) {
            if (is_array($package) && str_starts_with((string) ($package['name'] ?? ''), 'luany/')) {
                $found[(string) $package['name']] = ltrim((string) ($package['version'] ?? ''), 'v');
            }
        }

        if ($found === []) {
            $composer = json_decode((string) @file_get_contents($base . '/composer.json'), true);
            foreach (['require', 'require-dev'] as $section) {
                foreach ((is_array($composer) ? ($composer[$section] ?? []) : []) as $name => $constraint) {
                    if (str_starts_with((string) $name, 'luany/')) {
                        $found[(string) $name] = (string) $constraint;
                    }
                }
            }
        }

        unset($found['luany/cli']);
        ksort($found);

        return $found;
    }

    /**
     * The block between the markers.
     *
     * @param array{packages: array<string, string>, database: string|null, services?: bool} $f
     */
    public static function block(array $f): string
    {
        return self::BEGIN . "\n" . trim(self::content($f)) . "\n" . self::END;
    }

    /**
     * The new AGENTS.md: $current with its block replaced (or the block
     * appended); text outside the markers is never touched.
     */
    public static function merge(?string $current, string $block): string
    {
        if ($current === null || trim($current) === '') {
            return $block . "\n";
        }

        $start = strpos($current, self::BEGIN);
        $end   = $start === false ? false : strpos($current, self::END, $start);

        if ($start === false || $end === false) {
            return rtrim($current) . "\n\n" . $block . "\n";
        }

        return substr($current, 0, $start) . $block . substr($current, $end + strlen(self::END));
    }

    // ── Content ─────────────────────────────────────────────────────────────

    /** @param array{packages: array<string, string>, database: string|null, services?: bool} $f */
    private static function content(array $f): string
    {
        $out = [];

        $out[] = "# Luany project — notes for coding assistants\n";
        $out[] = 'This is a **Luany** PHP application (not Laravel or Symfony). Luany has its own APIs: do not use Eloquent, Blade, Artisan or Laravel facades. When unsure, read the code in `vendor/luany/` or the docs: ' . self::DOCS . "\n";
        $out[] = "## Project\n";
        $out[] = self::packageLines($f['packages'], 'Packages');
        if ($f['database'] !== null) {
            $out[] = "- Database: `{$f['database']}` (DB_CONNECTION)";
        }
        $out[] = '';
        $out[] = "## Structure\n";
        $out[] = "| Path | Contents |\n|---|---|";
        $out[] = '| `app/Controllers/` | Controllers (`App\\Controllers`), extending `App\\Controllers\\Controller` |';
        $out[] = '| `app/Models/` | Models |';
        $out[] = '| `app/Middleware/` | Middleware (`App\\Middleware`): on a route with `->middleware(...)`, or on every request in `bootstrap/app.php` |';
        $out[] = '| `bootstrap/app.php` | The application: providers and global middleware |';
        $out[] = '| `routes/*.php` | Routes (`routes/http.php` first, then the others alphabetically) |';
        $out[] = '| `views/` | LTE templates (`.lte`): `pages.home` → `views/pages/home.lte`; error pages: `views/errors/{status}.lte` |';
        $out[] = '| `database/migrations/`, `database/seeders/` | Migrations and seeders |';
        $out[] = '| `config/*.php` | Configuration, read with `config(\'file.key\')` |';
        $out[] = '| `tests/` | PHPUnit tests |';
        $out[] = '';
        $out[] = "## Conventions\n";
        $out[] = '- Routes: `use Luany\\Core\\Routing\\Route;` — `Route::get(\'/posts\', [PostController::class, \'index\']);`, `Route::resource(\'posts\', PostController::class);`';
        $out[] = '- Controllers return `view(\'pages.posts.index\', [...])`, `redirect(\'/posts\')`, a string, or an array (JSON).';
        $out[] = '- Validation: `$data = validate($request->body(), [\'title\' => \'required|string|max:255\']);` — returns only the validated fields; on failure it redirects back with errors.';
        $out[] = '- Models extend `Luany\\Database\\Model` and **always set** `protected string $table` (it is not inferred) and `protected array $fillable`.';
        $out[] = '- Queries: `Post::find($id) ?? abort(404)` (a missing model is not a 404 by itself). `Post::where(\'active\', 1)->orderBy(\'title\')->get()`, `Post::firstWhere(\'slug\', $slug)`; conditions in SQL: `Post::whereRaw(\'LOWER(title) = ?\', [$title])`. Never interpolate input into SQL.';
        $out[] = '- Views: LTE — `{{ $x }}` (escaped), `{!! $html !!}` (raw, trusted only), `@if`/`@foreach`, `@extends(\'layouts.main\')`, `@section`/`@endsection`, `@include`.';
        $out[] = '- Forms: every POST/PUT/PATCH/DELETE form needs `@csrf` (field `_token`; AJAX: header `X-CSRF-TOKEN`, with the token in a `<meta>` pushed to the `head` stack of that page, never in the layout: `csrf_token()` opens a session).';
        $out[] = '- Validation rules use names like `required|string|email|max:255`.';
        if ($f['services'] ?? false) {
            $out[] = '- Who may do what: `authorize(\'update\', $post)` (403) and `can(\'update\', $post)` ask `App\\Policies\\PostPolicy::update($user, $post)`. Check it in the controller, not only in the view.';
            $out[] = '- Uploads: `$path = storage(\'public\')->putUpload(\'avatars\', $data[\'avatar\'])` after validating; `storage(\'public\')->url($path)`. `storage()` is private: send with `storage()->download($path)`. Never use `move_uploaded_file()` or the name the visitor gave.';
            $out[] = '- Slow work: a class in `app/Jobs/` that extends `Luany\\Framework\\Queue\\Job`, then `dispatch(new SendInvoice($invoice))`. It may run twice. Tasks at set times go in `bootstrap/schedule.php`.';
            $out[] = '- Cache: `cache()->remember(\'key\', 600, fn () => …)`. API clients: `apiTokens()` and the `AuthenticateToken` middleware.';
        }
        $out[] = '';
        $out[] = "## Commands\n";
        $out[] = '- Generate code with the CLI, and preview first: `luany make:controller Post --dry-run`, then without `--dry-run`. Also `make:model`, `make:migration`, `make:feature Post title:string body:text` (model + migration + controller + views + routes).';
        $out[] = '- Check: `luany view:check` (template errors), `luany route:list`, `luany migrate:status`, `vendor/bin/phpunit`.';
        $out[] = '- Machine-readable output: add `--json` to most commands.';
        $out[] = '';
        $out[] = "## Never\n";
        $out[] = '- Read, print or copy `.env` / `.env.*` values (secrets). Use `.env.example` to learn the variable names.';
        $out[] = '- Run `luany migrate:fresh` or `migrate:rollback` without asking: they delete data.';
        $out[] = '- Edit `vendor/` or `storage/cache/`, or put `.php` files in `views/`.';
        $out[] = '';
        $out[] = '_Generated by `luany ai:context` — the part between the luany markers is rewritten by that command; write your own notes outside it._';

        return implode("\n", $out);
    }

    /** @param array<string, string> $packages */
    private static function packageLines(array $packages, string $label): string
    {
        if ($packages === []) {
            return "- {$label}: `luany/framework` (composer.json)";
        }

        return "- {$label}: " . implode(', ', array_map(
            fn (string $name, string $version): string => "`{$name}` {$version}",
            array_keys($packages),
            $packages
        ));
    }
}
