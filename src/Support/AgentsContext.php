<?php

namespace LuanyCli\Support;

/**
 * The generated part of a project's AGENTS.md: what a coding assistant
 * (Claude Code, Copilot, Cursor, Codex…) must know to write Luany code
 * instead of guessing from other frameworks.
 *
 * Built from the project itself (installed luany/* packages, LUANY_SYNTAX,
 * luany/lphp) — never from secret values: of the .env only DB_CONNECTION,
 * LUANY_SYNTAX and LUANY_DEV_LANGUAGE are read.
 */
final class AgentsContext
{
    public const BEGIN = '<!-- luany:begin -->';
    public const END   = '<!-- luany:end -->';

    public const DOCS = 'https://github.com/luany-ecosystem/docs';

    /**
     * @return array{packages: array<string, string>, syntax: string, pt: bool, lphp: bool, database: string|null, language: string, services: bool, ptServices: bool}
     */
    public static function facts(string $base): array
    {
        $packages = self::packages($base);

        return [
            'packages' => $packages,
            'syntax'   => ProjectSettings::get($base, 'LUANY_SYNTAX', 'en') === 'pt' ? 'pt' : 'en',
            'pt'       => isset($packages['luany/pt']),
            'lphp'     => isset($packages['luany/lphp']),
            'database' => isset($packages['luany/database'])
                ? strtolower(ProjectSettings::get($base, 'DB_CONNECTION', 'sqlite'))
                : null,
            'language' => ProjectSettings::devLanguage($base),
            'services' => is_dir($base . '/vendor/luany/framework/src/Queue'), // luany/framework 1.22
            'ptServices' => is_file($base . '/vendor/luany/pt/src/Tarefa.php'), // luany/pt 1.3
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
     * @param array{packages: array<string, string>, syntax: string, pt: bool, lphp: bool, database: string|null, language: string, services?: bool, ptServices?: bool} $f
     */
    public static function block(array $f): string
    {
        $body = $f['language'] === 'pt' ? self::portuguese($f) : self::english($f);

        return self::BEGIN . "\n" . trim($body) . "\n" . self::END;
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

    /** @param array{packages: array<string, string>, syntax: string, pt: bool, lphp: bool, database: string|null, language: string, services?: bool, ptServices?: bool} $f */
    private static function english(array $f): string
    {
        $ptCode = $f['syntax'] === 'pt' && $f['pt'];
        $out    = [];

        $out[] = "# Luany project — notes for coding assistants\n";
        $out[] = 'This is a **Luany** PHP application (not Laravel or Symfony). Luany has its own APIs: do not use Eloquent, Blade, Artisan or Laravel facades. When unsure, read the code in `vendor/luany/` or the docs: ' . self::DOCS . "\n";
        $out[] = "## Project\n";
        $out[] = self::packageLines($f['packages'], 'Packages');
        if ($f['database'] !== null) {
            $out[] = "- Database: `{$f['database']}` (DB_CONNECTION)";
        }
        $out[] = '- Language for code and views: ' . ($f['syntax'] === 'pt'
            ? '**Portuguese** (`LUANY_SYNTAX=pt`)' . ($f['pt'] ? ' — PHP with `luany/pt`' : ' — views only (`luany/pt` is not installed)')
            : 'English');
        $out[] = '';
        $out[] = "## Structure\n";
        $out[] = "| Path | Contents |\n|---|---|";
        $out[] = '| `app/Controllers/` | Controllers (`App\\Controllers`), extending `App\\Controllers\\Controller` |';
        $out[] = '| `app/Models/` | Models |';
        $out[] = '| `app/Http/Middleware/` | Middleware |';
        $out[] = '| `routes/*.php` | Routes (`routes/http.php` first, then the others alphabetically) |';
        $out[] = '| `views/` | LTE templates (`.lte`): `pages.home` → `views/pages/home.lte` |';
        $out[] = '| `database/migrations/`, `database/seeders/` | Migrations and seeders |';
        $out[] = '| `config/*.php` | Configuration, read with `config(\'file.key\')` |';
        $out[] = '| `tests/` | PHPUnit tests |';
        $out[] = '';
        $out[] = "## Conventions\n";
        if ($ptCode) {
            $out[] = '- Write PHP with the Portuguese API of `luany/pt` (English names still work, but keep one style per file):';
            $out[] = '  - Routes: `use Luany\\Pt\\Rota;` — `Rota::get(\'/produtos\', [ProdutoControlador::class, \'index\'])->nome(\'produtos.index\');`';
            $out[] = '  - Controllers: `ProdutoControlador`; helpers `vista()`, `redirecionar()`, `validar()`, `sessao()`, `abortar()`, `traduzir()`.';
            $out[] = '  - Models extend `Luany\\Pt\\Modelo`: `protected string $tabela = \'produtos\';`, `protected array $preenchiveis = [...]`; `Produto::encontrar($id)`, `Produto::criar([...])`, `->guardar()`, `Produto::consulta()->onde(\'preco\', \'<\', 10)->obter()`.';
            $out[] = '  - Migrations: `Esquema::para($pdo)->criar(\'produtos\', function (Tabela $t) { $t->id(); $t->texto(\'nome\'); $t->marcasTempo(); });`';
        } else {
            $out[] = '- Routes: `use Luany\\Core\\Routing\\Route;` — `Route::get(\'/posts\', [PostController::class, \'index\']);`, `Route::resource(\'posts\', PostController::class);`';
            $out[] = '- Controllers return `view(\'pages.posts.index\', [...])`, `redirect(\'/posts\')`, a string, or an array (JSON).';
            $out[] = '- Validation: `$data = validate($request->body(), [\'title\' => \'required|string|max:255\']);` — returns only the validated fields; on failure it redirects back with errors.';
            $out[] = '- Models extend `Luany\\Database\\Model` and **always set** `protected string $table` (it is not inferred) and `protected array $fillable`.';
            $out[] = '- Queries: `Post::find($id) ?? abort(404)` (a missing model is not a 404 by itself). `Post::where(\'active = ?\', [1])` takes **raw SQL with bindings**; the fluent builder is `Post::query()->where(\'active\', \'=\', 1)->get()`. Never interpolate input into SQL.';
        }
        $out[] = $f['syntax'] === 'pt'
            ? '- Views: LTE with Portuguese directives — `@se`/`@senao`/`@fimse`, `@paracada`/`@fimparacada`, `@estende`, `@secao`/`@fimsecao`, `@incluir`. Do not mix them with English directives in the same file.'
            : '- Views: LTE — `{{ $x }}` (escaped), `{!! $html !!}` (raw, trusted only), `@if`/`@foreach`, `@extends(\'layouts.main\')`, `@section`/`@endsection`, `@include`.';
        $out[] = '- Forms: every POST/PUT/PATCH/DELETE form needs `@csrf` (field `_token`; AJAX: header `X-CSRF-TOKEN`, with the token in a `<meta>` pushed to the `head` stack of that page, never in the layout: `csrf_token()` opens a session).';
        $out[] = '- Validation rules ' . ($f['syntax'] === 'pt' ? 'may be written in Portuguese: `obrigatorio|texto|max:150`.' : 'use names like `required|string|email|max:255`.');
        if ($ptCode && ($f['services'] ?? false) && ($f['ptServices'] ?? false)) {
            $out[] = '- Who may do what: `autorizar(\'atualizar\', $produto)` (403) and `pode(\'atualizar\', $produto)` ask `App\\Policies\\ProdutoPolicy::atualizar($utilizador, $produto)`. Check it in the controller, not only in the view.';
            $out[] = '- Uploads: `$caminho = armazenamento(\'public\')->guardarEnviado(\'avatares\', $dados[\'avatar\'])` after validating; `armazenamento(\'public\')->url($caminho)`. `armazenamento()` is private: send with `armazenamento()->descarregar($caminho)`. Never use `move_uploaded_file()` or the name the visitor gave.';
            $out[] = '- Slow work: a class in `app/Jobs/` that extends `Luany\\Pt\\Tarefa`, with `executar()`, then `despachar(new EnviarFatura($fatura))`. It may run twice. Tasks at set times go in `bootstrap/schedule.php`: `agenda()->tarefa(new EnviarRelatorio())->diariamente(\'08:00\');`.';
            $out[] = '- Email: `correio($email)->assunto(\'…\')->enviar(\'emails.fatura\', [...])`. Signed-in user: `autenticacao()->utilizador()`. Cache: `lembrar(\'chave\', 600, fn () => …)`. API clients: `chavesApi()` and the `AuthenticateToken` middleware.';
        } elseif ($f['services'] ?? false) {
            $out[] = '- Who may do what: `authorize(\'update\', $post)` (403) and `can(\'update\', $post)` ask `App\\Policies\\PostPolicy::update($user, $post)`. Check it in the controller, not only in the view.';
            $out[] = '- Uploads: `$path = storage(\'public\')->putUpload(\'avatars\', $data[\'avatar\'])` after validating; `storage(\'public\')->url($path)`. `storage()` is private: send with `storage()->download($path)`. Never use `move_uploaded_file()` or the name the visitor gave.';
            $out[] = '- Slow work: a class in `app/Jobs/` that extends `Luany\\Framework\\Queue\\Job`, then `dispatch(new SendInvoice($invoice))`. It may run twice. Tasks at set times go in `bootstrap/schedule.php`.';
            $out[] = '- Cache: `cache()->remember(\'key\', 600, fn () => …)`. API clients: `apiTokens()` and the `AuthenticateToken` middleware.';
        }
        if ($f['lphp']) {
            $out[] = '';
            $out[] = "## .lphp files (PHP with Portuguese keywords)\n";
            $out[] = '- Edit the `.lphp` file, **never the `.php` next to it**: that file is generated (line 1 says so) and overwritten on the next compilation.';
            $out[] = '- Keywords: `se`/`senao` (if/else), `paracada … como` (foreach … as), `retornar`, `funcao`, `classe … estende`, `publico`/`privado`/`protegido`, `novo`, `estatico`, `__construtor`.';
            $out[] = '- After editing, run `luany compile` and commit the `.lphp` **and** the generated `.php`.';
        }
        $out[] = '';
        $out[] = "## Commands\n";
        $out[] = '- Generate code with the CLI, and preview first: `luany make:controller Post --dry-run`, then without `--dry-run`. Also `make:model`, `make:migration`, `make:feature Post title:string body:text` (model + migration + controller + views + routes).';
        $out[] = '- Check: `luany view:check` (template errors), `luany route:list`, `luany migrate:status`, `vendor/bin/phpunit`' . ($f['lphp'] ? ', `luany compile --check`' : '') . '.';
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

    /** @param array{packages: array<string, string>, syntax: string, pt: bool, lphp: bool, database: string|null, language: string, services?: bool, ptServices?: bool} $f */
    private static function portuguese(array $f): string
    {
        $ptCode = $f['syntax'] === 'pt' && $f['pt'];
        $out    = [];

        $out[] = "# Projeto Luany — notas para assistentes de código\n";
        $out[] = 'Esta é uma aplicação PHP **Luany** (não é Laravel nem Symfony). O Luany tem APIs próprias: não use Eloquent, Blade, Artisan nem facades do Laravel. Em caso de dúvida, leia o código em `vendor/luany/` ou a documentação: ' . self::DOCS . "\n";
        $out[] = "## Projeto\n";
        $out[] = self::packageLines($f['packages'], 'Pacotes');
        if ($f['database'] !== null) {
            $out[] = "- Base de dados: `{$f['database']}` (DB_CONNECTION)";
        }
        $out[] = '- Língua do código e das vistas: ' . ($f['syntax'] === 'pt'
            ? '**português** (`LUANY_SYNTAX=pt`)' . ($f['pt'] ? ' — PHP com o `luany/pt`' : ' — só as vistas (o `luany/pt` não está instalado)')
            : 'inglês');
        $out[] = '';
        $out[] = "## Estrutura\n";
        $out[] = "| Pasta | Conteúdo |\n|---|---|";
        $out[] = '| `app/Controllers/` | Controladores (`App\\Controllers`), que estendem `App\\Controllers\\Controller` |';
        $out[] = '| `app/Models/` | Modelos |';
        $out[] = '| `app/Http/Middleware/` | Middleware |';
        $out[] = '| `routes/*.php` | Rotas (`routes/http.php` primeiro, depois os outros por ordem alfabética) |';
        $out[] = '| `views/` | Templates LTE (`.lte`): `pages.inicio` → `views/pages/inicio.lte` |';
        $out[] = '| `database/migrations/`, `database/seeders/` | Migrações e seeders |';
        $out[] = '| `config/*.php` | Configuração, lida com `config(\'ficheiro.chave\')` |';
        $out[] = '| `tests/` | Testes PHPUnit |';
        $out[] = '';
        $out[] = "## Convenções\n";
        if ($ptCode) {
            $out[] = '- Escreva o PHP com a API portuguesa do `luany/pt` (os nomes ingleses também funcionam, mas mantenha um estilo por ficheiro):';
            $out[] = '  - Rotas: `use Luany\\Pt\\Rota;` — `Rota::get(\'/produtos\', [ProdutoControlador::class, \'index\'])->nome(\'produtos.index\');`';
            $out[] = '  - Controladores: `ProdutoControlador`; helpers `vista()`, `redirecionar()`, `validar()`, `sessao()`, `abortar()`, `traduzir()`.';
            $out[] = '  - Modelos estendem `Luany\\Pt\\Modelo`: `protected string $tabela = \'produtos\';`, `protected array $preenchiveis = [...]`; `Produto::encontrar($id)`, `Produto::criar([...])`, `->guardar()`, `Produto::consulta()->onde(\'preco\', \'<\', 10)->obter()`.';
            $out[] = '  - Migrações: `Esquema::para($pdo)->criar(\'produtos\', function (Tabela $t) { $t->id(); $t->texto(\'nome\'); $t->marcasTempo(); });`';
        } else {
            $out[] = '- Rotas: `use Luany\\Core\\Routing\\Route;` — `Route::get(\'/posts\', [PostController::class, \'index\']);`, `Route::resource(\'posts\', PostController::class);`';
            $out[] = '- Os controladores devolvem `view(\'pages.posts.index\', [...])`, `redirect(\'/posts\')`, uma string ou um array (JSON).';
            $out[] = '- Validação: `$data = validate($request->body(), [\'title\' => \'required|string|max:255\']);` — devolve só os campos validados; se falhar, volta atrás com os erros.';
            $out[] = '- Os modelos estendem `Luany\\Database\\Model` e **definem sempre** `protected string $table` (não é deduzido) e `protected array $fillable`.';
            $out[] = '- Consultas: `Post::find($id) ?? abort(404)` (um modelo em falta não dá 404 sozinho). `Post::where(\'active = ?\', [1])` recebe **SQL com parâmetros**; o construtor fluente é `Post::query()->where(\'active\', \'=\', 1)->get()`. Nunca interpole input no SQL.';
        }
        $out[] = $f['syntax'] === 'pt'
            ? '- Vistas: LTE com diretivas em português — `@se`/`@senao`/`@fimse`, `@paracada`/`@fimparacada`, `@estende`, `@secao`/`@fimsecao`, `@incluir`. Não as misture com diretivas inglesas no mesmo ficheiro.'
            : '- Vistas: LTE — `{{ $x }}` (escapado), `{!! $html !!}` (sem escape, só conteúdo de confiança), `@if`/`@foreach`, `@extends(\'layouts.main\')`, `@section`/`@endsection`, `@include`.';
        $out[] = '- Formulários: todo o formulário POST/PUT/PATCH/DELETE precisa de `@csrf` (campo `_token`; AJAX: cabeçalho `X-CSRF-TOKEN`, com o token num `<meta>` posto na stack `head` dessa página, nunca no layout: `csrf_token()` abre uma sessão).';
        $out[] = '- Regras de validação ' . ($f['syntax'] === 'pt' ? 'podem ser escritas em português: `obrigatorio|texto|max:150`.' : 'com nomes como `required|string|email|max:255`.');
        if ($ptCode && ($f['services'] ?? false) && ($f['ptServices'] ?? false)) {
            $out[] = '- Quem pode fazer o quê: `autorizar(\'atualizar\', $produto)` (403) e `pode(\'atualizar\', $produto)` perguntam a `App\\Policies\\ProdutoPolicy::atualizar($utilizador, $produto)`. Verifique no controlador, não só na vista.';
            $out[] = '- Uploads: `$caminho = armazenamento(\'public\')->guardarEnviado(\'avatares\', $dados[\'avatar\'])` depois de validar; `armazenamento(\'public\')->url($caminho)`. `armazenamento()` é privado: envie com `armazenamento()->descarregar($caminho)`. Nunca use `move_uploaded_file()` nem o nome dado pelo visitante.';
            $out[] = '- Trabalho demorado: uma classe em `app/Jobs/` que estende `Luany\\Pt\\Tarefa`, com `executar()`, e `despachar(new EnviarFatura($fatura))`. Pode correr duas vezes. Tarefas a horas certas ficam em `bootstrap/schedule.php`: `agenda()->tarefa(new EnviarRelatorio())->diariamente(\'08:00\');`.';
            $out[] = '- Email: `correio($email)->assunto(\'…\')->enviar(\'emails.fatura\', [...])`. Quem iniciou sessão: `autenticacao()->utilizador()`. Cache: `lembrar(\'chave\', 600, fn () => …)`. Clientes de API: `chavesApi()` e o middleware `AuthenticateToken`.';
        } elseif ($f['services'] ?? false) {
            $out[] = '- Quem pode fazer o quê: `authorize(\'update\', $post)` (403) e `can(\'update\', $post)` perguntam a `App\\Policies\\PostPolicy::update($user, $post)`. Verifique no controlador, não só na vista.';
            $out[] = '- Uploads: `$path = storage(\'public\')->putUpload(\'avatars\', $data[\'avatar\'])` depois de validar; `storage(\'public\')->url($path)`. `storage()` é privado: envie com `storage()->download($path)`. Nunca use `move_uploaded_file()` nem o nome dado pelo visitante.';
            $out[] = '- Trabalho demorado: uma classe em `app/Jobs/` que estende `Luany\\Framework\\Queue\\Job`, e `dispatch(new SendInvoice($invoice))`. Pode correr duas vezes. Tarefas a horas certas ficam em `bootstrap/schedule.php`.';
            $out[] = '- Cache: `cache()->remember(\'chave\', 600, fn () => …)`. Clientes de API: `apiTokens()` e o middleware `AuthenticateToken`.';
        }
        if ($f['lphp']) {
            $out[] = '';
            $out[] = "## Ficheiros .lphp (PHP com palavras-chave em português)\n";
            $out[] = '- Edite o `.lphp`, **nunca o `.php` ao lado**: esse ficheiro é gerado (a linha 1 di-lo) e é reescrito na compilação seguinte.';
            $out[] = '- Palavras-chave: `se`/`senao` (if/else), `paracada … como` (foreach … as), `retornar`, `funcao`, `classe … estende`, `publico`/`privado`/`protegido`, `novo`, `estatico`, `__construtor`.';
            $out[] = '- Depois de editar, corra `luany compilar` e faça commit do `.lphp` **e** do `.php` gerado.';
        }
        $out[] = '';
        $out[] = "## Comandos\n";
        $out[] = '- Gere código com a CLI e veja primeiro o plano: `luany criar:controlador Produto --dry-run`, depois sem `--dry-run`. Também `criar:modelo`, `criar:migracao`, `criar:funcionalidade Produto nome:texto preco:decimal` (modelo + migração + controlador + vistas + rotas).';
        $out[] = '- Verificar: `luany vista:verificar` (erros nos templates), `luany rota:listar`, `luany migrar:estado`, `vendor/bin/phpunit`' . ($f['lphp'] ? ', `luany compilar --check`' : '') . '.';
        $out[] = '- Saída para máquinas: junte `--json` à maioria dos comandos.';
        $out[] = '';
        $out[] = "## Nunca\n";
        $out[] = '- Ler, mostrar ou copiar valores do `.env` / `.env.*` (segredos). Use o `.env.example` para saber os nomes das variáveis.';
        $out[] = '- Correr `luany migrar:recriar` ou `migrar:reverter` sem perguntar: apagam dados.';
        $out[] = '- Editar `vendor/` ou `storage/cache/`, ou pôr ficheiros `.php` em `views/`.';
        $out[] = '';
        $out[] = '_Gerado pelo `luany ia:contexto` — a parte entre os marcadores luany é reescrita por esse comando; escreva as suas notas fora dela._';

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
