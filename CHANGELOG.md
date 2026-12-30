# Changelog — luany/cli

All notable changes to this package are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).
Versioning follows [Semantic Versioning](https://semver.org/).

---

## [2.0.0] — Unreleased

### Removed
- **Portuguese in the CLI.** Projects written in Portuguese keep working with the CLI 1.x (`composer global require luany/cli:^1.26`).
  - The Portuguese names of the commands (`criar:modelo`, `migrar`…), of the field types (`texto`, `inteiro`…) and the messages in Portuguese (`LUANY_DEV_LANGUAGE`).
  - Portuguese code and views from the generators (`LUANY_SYNTAX=pt`, `luany/pt`).
  - `luany compile`, and the `.lphp` support of `luany dev`: `luany/lphp` has its own command, `vendor/bin/lphp`.

### Changed
- `luany new` asks for the kind of project: empty, or `luany/starter`, with accounts, which is in English from 2.0. `--starter` and `--no-starter` answer it. For the starter in Portuguese: `composer create-project luany/starter:^1.6 my-app`.
- `make:middleware` writes in `app/Middleware/` and `make:request` in `app/Requests/`, without the `Http` folder.
- `AGENTS.md` explains the structure and the queries of 2.0. Run `luany ai:context` after upgrading.
- `--json` uses the format `luany.cli/2`: `make:feature` has no `portuguese`, `ai:context` has no `language` nor `syntax`.

## [1.26.0] — 2026-12-30

### Added
- In a project written in Portuguese with luany/pt, `criar:tarefa`, `criar:politica`, `criar:requisicao`, `criar:middleware`, `criar:seeder` and `criar:teste` write Portuguese code and comments: a job extends `Tarefa` with `executar()`, a policy has `ver`, `criar`, `atualizar` and `apagar`. They wrote English.
- `ia:contexto` teaches the Portuguese names of luany/pt 1.3 (`autorizar`, `armazenamento`, `despachar`, `agenda`, `correio`, `autenticacao`, `lembrar`) in those projects.

### Changed
- `ai:context` no longer calls `.lphp` experimental.

## [1.25.1] — 2026-12-30

### Fixed
- The queue commands say that the database cannot be reached, instead of a PHP error.
- Without the tables of the queue, they suggest only `luany migrate` when the migration already exists, as after a `git clone`.

## [1.25.0] — 2026-12-29

### Added
- `luany new --starter` creates `luany/starter`, the project in Portuguese with accounts. `luany novo` asks which project to create.
- `luany novo` sets `LUANY_DEV_LANGUAGE=pt` in the new project.
- In a project with `luany/pt`, `criar:funcionalidade` names the views in Portuguese (`lista`, `ver`, `criar`, `editar`). With luany/pt 1.4, the addresses too: `/livros/criar` and `/livros/{id}/editar`. Features that already exist do not change.

### Fixed
- `queue:failed`, `queue:retry`, `queue:forget` and `queue:work` without the tables of the queue say which commands create them, instead of a PHP error.
- `criar:funcionalidade` without fields: "Add fields?" was in English, the summary showed `string` for `texto`, and the menu refused the English names of the types.

## [1.24.0] — 2026-12-29

### Added
- `luany help <command>` (`ajuda`), `listar` for `list`, and `luany --version`.
- A mistyped command gets a suggestion: `luany doctr` → "Did you mean: luany doctor".
- Outside a project, `luany novo` and the other Portuguese names answer in Portuguese, and so does every command when the system is in Portuguese.

### Fixed
- In a Portuguese project, about 200 texts were still in English: `sobre`, `diagnostico`, the tables of `rota:listar` and `migrar:estado`, invalid names and options, `otimizar`, `env:*`, `servir`, `dev`, `novo` and the questions of `criar:funcionalidade`.
- The usage and the hints named the English command: `luany make:controller <ControllerName>` is now `luany criar:controlador <Nome>`.

## [1.23.0] — 2026-12-29

### Added
- **Queue and scheduler** (luany/framework 1.22), in English and Portuguese:
  - `queue:table` (`fila:tabela`) creates the migration and `make:job` (`criar:tarefa`) a job.
  - `queue:work` (`fila:trabalhar`) runs the jobs; `queue:restart` (`fila:reiniciar`) after a deploy.
  - `queue:failed`, `queue:retry` and `queue:forget` (`fila:falhadas`, `fila:repetir`, `fila:esquecer`) for those that failed.
  - `schedule:run` (`agenda:correr`) for cron, `schedule:work` (`agenda:trabalhar`) for development and `schedule:list` (`agenda:listar`).
- `ai:context` also explains authorization, file storage, the queue, the scheduler and the cache, in projects with luany/framework 1.22.

### Fixed
- `make:request Request`, `make:seeder Seeder` and names that are reserved words wrote a class that PHP refuses to load. They are now refused, with a suggestion.

## [1.22.0] — 2026-12-29

### Added
- `make:policy Post` (`criar:politica`) writes `app/Policies/PostPolicy.php`, the authorization rules of a model (luany/framework 1.21).

## [1.21.0] — 2026-12-29

### Added
- `cache:clear` also forgets the values kept by `cache()` (luany/framework 1.19), in `storage/cache/data` or `CACHE_PATH`.

## [1.20.1] — 2026-12-29

### Fixed
- `make:feature`: deleting a record that others still point to gave a 500. The generated `destroy()` goes back to the list with a message, in English and in Portuguese. Controllers generated before are not changed.

## [1.20.0] — 2026-12-28

### Added
- **`make:feature` lists are paginated**: 15 rows a page, newest first, with links to the previous and next pages (it loaded the whole table).
- `make:test` writes an HTTP test (`$this->get('/')->assertOk()`) in projects with luany/framework 1.18.

### Fixed
- **`luany migrate` ran with a mistyped option**: `--pretend` migrated for real. Unknown options of `migrate`, `migrate:fresh`, `migrate:status` and `db:seed` stop the command. That includes `migrate --force`, which never did anything: remove it from deploy scripts.
- **`migrate` did not work with an encrypted environment** (`.env.production.encrypted` and no `.env`), as the deployment guide describes.
- `.env` is read as the application reads it: comments after a value, `export KEY=`, escapes inside quotes. `DB_NAME=shop.sqlite # main` created a file with that whole name.
- Names that produce broken code are refused: PHP words (`Class`, `List`, `Match`) and names the generated code uses (`Request`, `Model`). `make:feature Data` generated an edit form that always failed.
- `make:model Category` uses the table `categories` (was `categorys`), as `make:feature` does.
- Two migrations created in the same second run in the order they were created.
- Any exception in a migration or seeder is reported as an error, also with `--json` (some ended in a stack trace).
- `key:generate` said the key was set when `.env` only had `# APP_KEY=`, and wrote nothing.
- `luany serve` on a busy port says so and ends with an error (it said the server had started).

## [1.19.0] — 2026-12-27

Works with luany/framework 1.17's automatic page cache.

### Added
- **Commands that change data or code forget cached pages.**
  - `migrate`, `migrate:rollback`, `migrate:fresh` and `db:seed` write to the database without going through the application, so its stored pages could not know.
  - `optimize` runs on every deploy, when templates and code change.
  - `cache:clear` now also forgets cached pages.
  - They write a new token to the page cache's `epoch` file (`storage/cache/pages`, or `PAGE_CACHE_PATH`), and every running process stops serving the old pages at once.
  - Nothing happens in projects where the page cache never ran, or on a dry run.

## [1.18.1] — 2026-12-27

### Fixed
- **`luany serve --worker` restarted every worker on each new page.**
  - FrankenPHP's default `--watch` matches every `.php` file, including the templates Luany compiles into `storage/cache/views`, so the first render of each view rebooted all workers.
  - It now watches only `app/`, `bootstrap/`, `config/`, `routes/`, `lang/`, `.env` and `composer.lock`.
  - Template changes still show up at once: LTE recompiles a view when its source changes.

### Added
- **E2E in worker mode.**
  - `E2E_WORKER=1` runs every scenario with `luany serve --worker`.
  - The nightly workflow has a second job doing exactly that.
  - New scenario `07-worker.sh` covers two members and guests, alternating and concurrent (400 requests, 8 at a time): nobody sees another visitor's dashboard, old input or error, and after-response emails go out while the worker keeps running.
  - The scenario also fails if the workers restart, since a restart would hide a leak.
  - Mutation-checked: with `auth` as a plain singleton, or without the after-response flush, 07 fails.

## [1.18.0] — 2026-12-27

### Added
- **`luany serve --worker`**: the development server in FrankenPHP worker mode, as in production with luany/framework 1.16.
  - The app boots once and stays in memory; FrankenPHP restarts the workers when a `.php` or `.env` file changes, so saving a file is enough.
  - It runs `frankenphp php-server --worker public/index.php --watch`.
  - It needs the `frankenphp` binary on `PATH` or in `FRANKENPHP_BINARY`, and explains how to install it when missing.
  - It warns when `public/index.php` has no worker branch.
  - Without `--worker`, `luany serve` is unchanged.

## [1.17.0] — 2026-12-27

### Added
- **`luany optimize`** (`otimizar`): writes the production caches to `storage/cache/` in one step. Run it on every deploy; with luany/framework 1.15 the `/json` route of the default skeleton serves about 3.4× more requests per second than 1.14 without caches (luany-ecosystem/luany-benchmarks).
  - `env.php`: the parsed `.env`, mode 0600. Run the command as the user that serves the app.
  - `config.php`: every `config/*.php` merged. Closures in config are refused, and the key is named.
  - `routes.php`: same as `route:cache`.
  - `preload.php`: the classes a request loads, for `opcache.preload`. Optional. The command prints the php.ini lines; PHP must restart after each deploy.
  - `storage/cache/.gitignore` is created or completed so the four files stay out of git, even in projects whose `.gitignore` predates `optimize`.
  - Old caches are removed first, so a stale cache never feeds the new one.
  - With an encrypted environment and no `.env`, the env and config caches are skipped, because they would hold the secrets decrypted. `--allow-decrypted` writes them anyway. The routes and preload caches are always written.
  - Needs luany/framework 1.15 or later and says so on older versions.
- **`luany optimize:clear`** (`otimizar:limpar`): deletes the four files, so the app reads `.env`, `config/` and `routes/` again.

## [1.16.1] — 2026-12-04

### Fixed
- **`luany <command> --help` ran the command.** `luany migrate --help` applied the pending migrations, and `luany migrate:fresh --force --help` would have dropped every table. `--help` and `-h` now print the command's usage and description and exit without running anything, for every command.
- `make:feature` / `criar:funcionalidade` forms showed no validation errors and lost what was typed: after a failed submit, the page came back empty and silent. The create and edit views now show each field's first error under the field (`.form-error`) and keep the typed values with `old()`; the edit form falls back to the record's value. With `luany/pt` the generated views use `sessao()` and `valorAnterior()`.

## [1.16.0] — 2026-12-04

### Added
- **`luany ai:context`** (alias **`luany ia:contexto`**): writes `AGENTS.md` — what coding assistants (Claude Code, Copilot, Cursor, Codex…) must know about the project, so they write Luany code instead of guessing from Laravel — and a one-line `CLAUDE.md` that imports it (`@AGENTS.md`). The content is built from the project: installed `luany/*` versions, database driver, `LUANY_SYNTAX` (Portuguese directives), `luany/pt` (Portuguese PHP API), `luany/lphp` (`.lphp` rules); its language follows `LUANY_DEV_LANGUAGE`. Only the part between `<!-- luany:begin -->` and `<!-- luany:end -->` is rewritten — notes outside it, and an existing `CLAUDE.md`, are never touched. No `.env` value is ever written (only the names `DB_CONNECTION`, `LUANY_SYNTAX`, `LUANY_DEV_LANGUAGE` are read). `--dry-run` shows the diff; `--json` reports `agents` (created | updated | unchanged) and `claude` (created | kept).
- `luany new` writes `AGENTS.md` and `CLAUDE.md` in the new project.

---

## [1.15.0] — 2026-12-04

### Added
- **`--json` and `--dry-run` on the remaining commands** (luany.cli/1 envelope, coded messages in English and Portuguese):
  - `doctor --json`: `data.checks` (`group`, `name`, `status` = ok | warning | update | error | skipped, `value`), `data.healthy`, `data.in_project`.
  - `migrate`, `migrate:rollback [--step=N]`, `migrate:fresh [--seed]`: `data.migrations` and `data.count`; `--dry-run` lists what would run or be rolled back and changes nothing — it does not even create the `_migrations` table. With `--json`, `migrate:fresh` needs `--force` (it cannot ask) — `LUANY-MIGRATE-014`.
  - `db:seed [--class=…]`: `data.seeders`; `--dry-run` names the seeder without running it.
  - `compile`: `data.compiled`, or with `--check` / `--dry-run` `data.stale`; `data.hook` (installed | updated | unchanged).
- Message codes `LUANY-DB-*` (database settings and connection), `LUANY-MIGRATE-002…015`, `LUANY-SEED-*`, `LUANY-COMPILE-*`, `LUANY-DOCTOR-001`.

### Changed
- Database errors in the migration commands (no `.env`, missing driver, failed connection, a failing migration or seeder) end with a coded message instead of a PHP error, in human output too.
- `luany compile` uses the project's `luany/lphp` classes directly (same version as before: the project's own), without starting a second PHP process.

---

## [1.14.0] — 2026-12-04

### Added
- **`luany compile`** (alias **`luany compilar`**) — Luany em Português, L4 (experimental): compiles the `.lphp` files in `app/`, `routes/`, `database/` and `config/` into the `.php` next to each one, using the project's `luany/lphp`. The generated `.php` is committed; in a git project it also installs the pre-commit hook that refuses an out-of-date, empty or missing one. `--check` (for CI) only verifies and fails when one is.
- **`luany dev`** compiles every `.lphp` on start and each one when it is saved; the regenerated `.php` reloads the browser, a compile error is printed and the page is left as it was.

---

## [1.13.1] — 2026-12-03

### Fixed
- `luany dev` live reload under WSL 2 with the project on a Windows drive (`/mnt/c/…`): files saved by Windows programs (VS Code, editors) raise no inotify events there, so no change was ever seen. The watcher now polls in that case (and says so); `LDE_POLL=1` forces polling, `LDE_POLL=0` disables it.

## [1.13.0] — 2026-11-23

### Added
- **Portuguese commands** (L3b, always on): `luany criar:controlador`, `criar:modelo`, `criar:migracao`, `criar:funcionalidade`, `migrar`, `migrar:estado`, `rota:listar`, `vista:verificar`, `chave:gerar`, `env:cifrar`, `diagnostico`, `sobre`, `atualizar`… (30 aliases; the English names keep working). With `LUANY_DEV_LANGUAGE=pt`, `luany list` shows the Portuguese name, the English one and a Portuguese description.
- **Portuguese field types** for `make:feature`: `nome:texto`, `bio:texto_longo?`, `idade:inteiro`, `ativo:booleano`, `nascido:data`, `inicio:data_hora`, `papel_id:estrangeira`.
- **Portuguese generators**: with `LUANY_SYNTAX=pt` the generated views use the Portuguese directives (`@estende`, `@secao`, `@listar`…) and Portuguese texts; when `luany/pt` is also installed, the PHP is Portuguese too — `Modelo` with `$tabela`/`$preenchiveis`/`$conversoes` and `pertenceA()`, `ProdutoControlador` with `vista()`/`validar()`/`redirecionar()` and rules `obrigatorio|texto`, migrations with `Esquema`/`Tabela` (`texto`, `textoLongo`, `chaveEstrangeira()->restrita()`), routes with `Rota::recurso()`, and Portuguese plurals for tables (`autores`, `papeis`, `cancoes`). Applies to `make:feature`, `make:model`, `make:controller`, `make:migration` and `make:view`.

### Changed
- Requires luany/lte 1.4 (directive table used by the Portuguese generators).

## [1.12.0] — 2026-11-22

### Added
- **`--json` / `--dry-run`, part 2:** `make:feature` (plan of all 8 files, `data.routes`; never prompts under `--json`), `key:generate` (the plan never carries the key), `cache:clear`, `route:clear`, `route:list` (`data.routes`), `migrate:status` (`data.migrations`), `view:check` (`data.diagnostics` with file, line, column) and `about` (`data.app`, `data.versions`).
- Their messages carry codes (`LUANY-ROUTE-*`, `LUANY-VIEW-*`, `LUANY-KEY-*`, `LUANY-CACHE-*`, `LUANY-MIGRATE-*`) and are translated (`LUANY_DEV_LANGUAGE=pt`).

### Changed
- `view:check` reports its summary ("N of M view(s) have errors") as the command error, on STDERR; with `--format=github` STDOUT carries only the annotations, as before.

## [1.11.0] — 2026-11-22

### Added
- **`--json` and `--dry-run`** (Phase S1, first part) for the generators: `make:controller`, `make:model`, `make:middleware`, `make:provider`, `make:request`, `make:seeder`, `make:test`, `make:view`, `make:migration`. `--dry-run` shows the plan with a unified diff and writes nothing; `--json` prints the `luany.cli/1` envelope (`schema`, `ok`, `command`, `cli_version`, `dry_run`, `data`, `plan`, `messages`, `error`). Other commands refuse the flags (`LUANY-CLI-002`/`003`) rather than running for real.
- **Message codes and Portuguese messages** (L3a, first part): CLI errors and generator messages carry stable codes (`LUANY-CLI-001`…, `LUANY-MAKE-002`…) and follow `LUANY_DEV_LANGUAGE` (`en` default, `pt`), read from the environment or `.env`. Catalogs in `src/Resources/messages/{en,pt}.php`.

### Changed
- Usage errors print a usage line plus an example hint; an existing file is a warning (exit 0), except for seeders (error, as before).

## [1.10.1] — 2026-11-22

### Fixed
- CI: PHPStan flagged the LTE 1.4 compatibility checks in `view:check` as always true once luany/lte 1.4 was installed; they now use `is_callable()` (still needed for projects on older LTE).

## [1.10.0] — 2026-11-22

### Added
- `luany view:check` follows the project's template syntax: with `syntax = pt` (LTE 1.4) the Portuguese directives (`@se`, `@paracada`, …) are validated and errors use the written names. The booted app's engine is used; with `--no-app` (or when the app cannot boot) `LUANY_SYNTAX` comes from the environment or `.env`.

## [1.9.1] — 2026-11-22

### Security
- `luany env:edit`: the temporary plaintext is created under a 0077 umask (no window with wider permissions, refuses a pre-existing file or symlink), and the whole temporary directory is overwritten and removed afterwards — including editor swap and backup files (`.swp`, `~`) that previously survived.

---

## [1.9.0] — 2026-11-20

### Added
- **Encrypted environment files** (needs luany/framework 1.6, whose `EnvironmentCipher` does the cryptography — the CLI never implements it):
  - `luany env:encrypt [--env=production] [--key=…] [--force]` — `.env.{env}` (or `.env`) → `.env.{env}.encrypted`; generates and prints a key once when none is given.
  - `luany env:decrypt [--env=…] [--key=…] [--force]` — writes the plain file back (never overwrites without `--force`).
  - `luany env:edit [--env=…]` — opens the decrypted content in `$VISUAL` / `$EDITOR` from a private temporary file, encrypts it again and removes the temporary file.
  - `luany env:set KEY=VALUE … [--env=…]` — changes values without ever writing the plain file; values are quoted so phpdotenv reads them back literally.
  - The key comes from `--key`, else `LUANY_ENV_KEY_{ENV}`, else `LUANY_ENV_KEY`.

## [1.8.1] — 2026-11-19

### Fixed
- `doctor` reported `database/migrations missing` and a missing `_migrations` table in projects that don't use a database. luany/database is optional: without it the database checks are skipped (`database — not used`).
- `doctor` showed a missing `APP_KEY` as an error; nothing in the framework reads it yet, so it is now a recommendation (⚠).

## [1.8.0] — 2026-11-19

### Added
- **Update notice** — `luany` and `luany doctor` say when a newer luany/cli is on Packagist. Checked at most once a day (cached in `~/.luany/update-check.json`) with a 2-second timeout; a network failure never affects the command. Off in CI or with `LUANY_NO_UPDATE_CHECK=1`.
- **`luany self-update`** — updates the global CLI with `composer global update luany/cli`; when the CLI is installed in a project's `vendor/`, prints `composer update luany/cli` instead.

## [1.7.0] — 2026-11-19

### Added
- **`luany route:cache`** — boots the application like a request (providers, every file in `routes/`) and writes the route table to the Kernel's cache path (`storage/cache/routes.php`), which luany/framework ≥ 1.4 loads instead of the route files. A stale cache is rebuilt from the route files; closure routes fail with the list of offending routes. Run it on every deploy.
- **`luany route:clear`** — deletes the route cache.

## [1.6.1] — 2026-11-19

### Fixed
- `luany serve` and `luany dev` start PHP's built-in server with a router (`resources/server.php`). Without it the built-in server answered 404 itself for any URI with an extension that is not a file, so routes such as `/sitemap.xml` or `/api/users.json` never reached the application. Static files in `public/` are still served directly, and nothing outside `public/` is.

## [1.6.0] — 2026-11-16

### Added
- `migrate:rollback --step=N` rolls back the last N migrations (newest first, across batches) instead of the last batch; `migrate:rollback --help`. Needs luany/database with `MigrationRunner::rollbackLast()`.

### Changed
- `DB_CONNECTION` defaults to `sqlite` (with `DB_NAME` defaulting to `database/database.sqlite`) in `migrate*`, `db:seed` and `doctor`, like the skeleton — projects on MySQL / PostgreSQL must set `DB_CONNECTION` in `.env` (as the app already requires). SQLite connections enable `PRAGMA foreign_keys = ON`, like the app.

### Fixed
- `make:controller Admin/Post` imports `App\Controllers\Controller` in nested namespaces (was "class not found").
- `db:seed`, `migrate*`: models used in seeders / migrations work — the CLI calls `Model::setConnection()` with its connection when luany/database's `Model` is available.
- `doctor` checks the PDO extension of the configured `DB_CONNECTION` (`pdo_sqlite` by default) instead of always `pdo_mysql`.
- `about` resolves `APP_*` like the framework's `env()`: real environment variables win over `.env`.
- `dev` no longer warns when `APP_ENV=local` (the live-reload middleware accepts `development` and `local`); `APP_ENV` from the real environment is honoured.
- `make:seeder` stub is driver-neutral (model or plain `INSERT` example) instead of MySQL-only `INSERT IGNORE`.
- `make:feature BlogPost` uses table `blog_posts` (model, migration, validation rules) and slug `blog-posts` (routes, URLs, views directory) instead of `blogposts`.
- `view:check --path=X` checks files under `X` even when the app boots (files are parsed by path with the app's compiler, keeping custom directives) — they were reported "not found" because the app's engine resolved names against its own `views/`.

---

## [1.5.1] — 2026-11-11

### Fixed
- A missing PDO extension (e.g. `pdo_sqlite` on Ubuntu, where it is a separate package) is explained with the install command for each platform instead of PDO's "could not find driver" — in `migrate*`, `db:seed`, `doctor` and `luany new`. `luany new` marks unavailable databases in its menu, skips the automatic migration and keeps `luany migrate` in the next steps.
- `luany new` no longer prints the next steps twice (the skeleton's post-install script defers to the CLI via `LUANY_CLI`).

---

## [1.5.0] — 2026-11-11

### Added
- **`luany new`** asks for the database (SQLite / MySQL / PostgreSQL) and git before composer runs; writes the `DB_*` settings to `.env`; with SQLite creates the database file and runs the migrations. Options `--database=`, `--git` / `--no-git`, `--no-migrate`, `-n`.
- **Optional fields** in `make:feature`: `bio:text?` (inline or interactive) → `->nullable()`, `nullable` rule, non-required input.
- `DB_CONNECTION=sqlite|mysql|pgsql` for `migrate`, `migrate:*`, `db:seed` and `doctor` (SQLite path relative to the project; default stays `mysql` for older projects).
- `migrate:fresh --force`.
- `Support\Console` (prompts with defaults, numbered choices, EOF-safe) and `Support\EnvWriter`.

### Changed
- **Portable migrations**: `make:feature` and `make:migration` generate anonymous-class migrations with the schema builder (luany/database ≥ 1.7) instead of MySQL SQL. `make:migration` picks a template: `create_X_table` → `create()`, `add_…_to_X_table` / `…_from_X_table` → `table()`, otherwise an empty migration.
- **Interactive `make:feature`**: Enter = yes, fields as `name`, `name:type` or `name:type?`, numbered type menu with descriptions (`*_id` defaults to `foreign`), errors re-prompt instead of aborting, summary + confirmation before writing files; numbered layout menu.
- `migrate:fresh` confirmation defaults to **No** and accepts y/yes.
- `doctor` checks the `_migrations` table in a driver-independent way and shows the driver.

---

## [1.4.0] — 2026-11-11

### Added
- **`luany view:check`** — validates every `.lte` view without rendering (luany/lte ≥ 1.2): block structure, branch placement, required arguments and PHP syntax, reported as `file:line:column`. Boots the application so provider-registered directives are known (`--no-app` to skip), `--path=` for another directory, `--format=github` for GitHub Actions annotations; exits 1 on errors.

---

## [1.3.0] — 2026-11-11

### Added
- `make:feature` field types **`datetime`** and **`foreign`** (`category_id:foreign` → `INT UNSIGNED` column, foreign key to `categories(id)`, `exists:categories,id` rule, `category(): BelongsTo` relation, warning when the referenced table has no migration yet).
- `email` fields get a unique index and a `unique:{table},{column}` rule; the update rule ignores the record being edited.
- Generated models enable `$timestamps` (luany/database ≥ 1.3).

### Changed
- `decimal` fields cast to `decimal:2` instead of `float` (no precision loss); `date` fields cast to `date`.
- Views format `date` / `datetime` values and show booleans as Yes/No (casted dates are objects).
- Generated `update()` uses `$model->update($data)`.
- Edit forms pre-fill date inputs in the format the browser expects.

### Fixed
- Corrupted (double-encoded UTF-8) comments in `FieldParser`.

---

## [1.2.1] — 2026-11-10

### Fixed
- `migrate`, `migrate:rollback`, `migrate:status`, `migrate:fresh`, `db:seed` and `doctor` resolve DB settings like the application: real environment variables win over `.env` (Docker, CI, PaaS). They also work with no `.env` when `DB_*` variables are set. (#9)
- An `.env` that exists but cannot be read now fails with a clear message instead of silently connecting to `127.0.0.1` as `root`. (#9)

### Added
- `LuanyCli\Support\EnvRepository` and `EnvException`.

---

## [1.2.0] — 2026-11-10

### Security

- **Generators no longer inject unvalidated names into generated code or paths** (#1). New `Support\NameValidator` is applied to every `make:*` command:
  - class names must be StudlyCase (`^[A-Z][A-Za-z0-9]*$`); `snake_case`, `kebab-case` and `camelCase` input is converted (`blog-post` → `BlogPost`), anything else is rejected;
  - field/column names must match `^[a-z_][a-z0-9_]*$`; `id`, `created_at`, `updated_at` are reserved; duplicate fields are rejected;
  - sub-directory segments (`make:controller Auth/Login`, etc.) reject `..`, empty segments and separators;
  - migration names must be `snake_case`; view names dot-separated `[A-Za-z0-9_-]` segments.
  - `make:feature` validates the feature name and all fields (inline and interactive) before writing any file.
- `serve` builds the server command with `PHP_BINARY` and `escapeshellarg()`; host and port are validated (#3).
- `new` validates the project name and passes `--` before composer's positional arguments, so names like `--repository=…` can no longer be injected as options (#3).
- LDE watcher rejects WebSocket handshakes whose `Origin` is not a loopback host or the host passed to `luany dev` (#5).

### Fixed

- `make:feature` no longer writes a second `Create{X}Table` migration when one already exists for the table; `make:migration` refuses to create a duplicate migration name (#2).
- `luany dev` no longer creates a stray `nul` file on Linux/macOS — `where … 2>nul` is only used on Windows (#4).
- LDE watcher (#5):
  - globs use forward slashes, so files are watched on Windows;
  - hidden-file ignore is evaluated relative to the project root (projects under dotted directories now reload);
  - only the top-level `vendor/` directory is ignored (e.g. `public/assets/vendor` is watched);
  - every CSS file changed within the debounce window is injected (previously only the first);
  - deleting a watched file triggers a reload.
- `ProcessManager` (#6): the CLI exits with the failing child's exit code (or 1) when the PHP server or watcher stops unexpectedly; ports are validated (1–65535, distinct) instead of `(int)`-cast; duplicated `putenv` removed; Ctrl+C on Windows is handled via `sapi_windows_set_ctrl_handler()`.
- `composer.json`: removed the `post-install-cmd` that referenced the non-existent `bin/luany-welcome`, which broke development installs (#7).

### Changed

- Unknown field types in `make:feature` are now an error (with the list of valid types) instead of silently defaulting to `string`. Pressing Enter at the interactive type prompt still defaults to `string`.
- Invalid names/arguments are reported as `✗ <message>` with exit code 1.
- `NodeRunner::spawn()` accepts the dev host and forwards it to `watcher.js` (used by the Origin check). Watcher helpers moved to `Resources/dev/watcher-lib.js`, covered by `node:test` unit tests (`tests/js/`), executed from PHPUnit when Node is available.

**Tests: 185 → 336. All green. PHPStan level 6: no errors.**

## [1.1.0] — 2026-04-11

### Added

- `db:seed` — run database seeders. Defaults to `DatabaseSeeder` as entry point. Supports `--class=SeederName` (both `--class=Name` and `--class Name` forms) to run a specific seeder. Fails gracefully if `database/seeders/` does not exist.
- `make:seeder <Name>` — scaffold a new seeder class in `database/seeders/`. Appends `Seeder` suffix if missing. Guards against overwriting existing files.
- `migrate:fresh --seed` — after dropping all tables and re-running migrations, automatically runs `DatabaseSeeder`. Skips seeding gracefully if `database/seeders/` does not exist. No additional confirmation prompt — `fresh` is already a destructive operation the developer invokes consciously.
- `tests/Commands/MakeSeederCommandTest.php` — 7 tests: file creation, suffix normalisation, no duplicate suffix, `extends Seeder`, `run()` method present, command name, `requiresProject()`.

### Fixed

- `make:migration` — generated migration stub used hardcoded table name `example` instead of deriving it from the migration name. Now extracts the table name via `create_{table}_table` pattern. Falls back to the full migration name for non-standard patterns (e.g. `add_status_to_orders`).
- `MigrateFreshCommand` — missing `use LuanyCli\Env` import caused fatal error when `--seed` flag was used.
- `DbSeedCommand` — missing `use LuanyCli\Env` import caused fatal error on execution.
- `phpstan.neon` — added `Luany\\Database\\Seeder\\SeederRunner` to `ignoreErrors` (same runtime dependency pattern as `MigrationRunner` — resolved via project's own `vendor/autoload.php` at runtime).

### Changed

- `tests/Commands/MakeMigrationCommandTest.php` — added two tests: `test_table_name_derived_from_migration_name` and `test_table_name_for_non_standard_name`.

**Tests: 176 → 185. Assertions: 236 → 246. All green.**

## [1.0.3] - 2026-03-29

### Fixed
- Fix LDE client script resolution for global CLI installations by exposing `LDE_CLIENT_PATH` via environment variables.

## [1.0.2] — 2026-03-28

### Added
- `dev` — start the Luany Dev Engine (LDE v1): PHP built-in server + Node.js file watcher with WebSocket live reload. Replaces BrowserSync entirely.
  - `src/Commands/DevCommand.php` — `luany dev` command. Validates `APP_ENV=development`, prints banner with correct WebSocket port, delegates to `ProcessManager`.
  - `src/Dev/NodeRunner.php` — spawns and validates the Node.js watcher process. Verifies `node` binary, `chokidar`, `ws` packages, and `watcher.js` script.
  - `src/Dev/ProcessManager.php` — orchestrates PHP server + Node watcher via `proc_open()`. Tick loop detects unexpected child exits. Clean shutdown on `SIGINT`/`SIGTERM` with cascade kill (SIGTERM → SIGKILL).
  - `src/Resources/dev/watcher.js` — Chokidar watcher + WebSocket server (port 35729). Debounce 40ms. Strategy: CSS → `inject-css`, `.lte`/`.php`/`.js`/`routes/`/`config/` → `reload`. Ignores `node_modules`, `vendor`, `storage/cache`, `storage/logs`.
  - `src/Resources/dev/client.js` — browser WebSocket client. Injected via `DevMiddleware`. CSS inject updates `<link>` href with cache-buster. Full reload for PHP/LTE/JS changes. Exponential back-off reconnect. Reads WebSocket port from `window.__LDE_WS_PORT__`.

### Changed
- Development architecture: removed BrowserSync proxy layer. Browser connects directly to PHP server; WebSocket carries only reload signals — eliminates request loops, port conflicts, and session state corruption.

### Fixed
- `NodeRunner::spawn()` — command passed as array instead of string, preventing failures on paths with spaces or special characters.
- `NodeRunner::spawn()` — environment variable propagation to Node child process now uses `getenv()` as fallback when `$_ENV` is empty (common with restrictive `variables_order` in `php.ini`).
- `NodeRunner::spawn()` — removed redundant `is_array()` guard on `$pipes`; with inherited STDIN/STDOUT/STDERR descriptors `$pipes` is always `[]`.
- `ProcessManager::kill()` — fresh `proc_get_status()` call after `usleep()` before SIGKILL, preventing stale status from blocking force-termination.
- `ProcessManager::kill()` — added `@param-out null $process` annotation to satisfy PHPStan by-ref type narrowing.
- `ProcessManager::isAlive()` and `kill()` — removed `!== false` checks on `proc_get_status()` return value; PHPStan level 6 confirms the function always returns array.
- `DevCommand::printBanner()` — WebSocket port in banner now reflects the actual `$wsPort` argument instead of always showing `35729`.
- `phpstan.neon` — added `reportUnmatchedIgnoredErrors: false` to prevent CI failures when `pcntl_*` ignore patterns are unmatched on Windows environments.

## [1.0.1] — 2026-03-23

### Changed
fix: update view stubs to use consistent @section inline syntax

## [1.0.0] — 2026-03-23

### Added
- `make:request` — scaffold a form request validation class in `app/Http/Requests/`. Generated class wraps `Validator::make()` with `rules()`, `data()`, `passes()`, `fails()`, `validated()`, `errors()`. Supports subdirectory notation (`Auth/LoginRequest`).
- `make:test` — scaffold a PHPUnit test class in `tests/`. Generated class extends `TestCase` with `setUp()`, `tearDown()`, and a placeholder `test_example()`. Supports subdirectory notation (`Feature/UserControllerTest`).
- `route:list` — display all registered application routes in a colour-coded table (GET=green, POST=yellow, PUT/PATCH=blue, DELETE=red). Loads `vendor/autoload.php` and `routes/http.php` in isolation.

### Changed
- `MakeFeatureCommand` — generates a dedicated `routes/{slug}.php` file per feature instead of appending to `routes/http.php`. Works with `Kernel` route auto-discovery. Each feature is isolated in its own routes file.
- `MakeFeatureCommand` — controller stub now uses `validate()` helper (zero boilerplate) and `abort(404)` for not-found guards. Requires `luany/framework >= 0.4`.
- `MakeFeatureCommand` — passes `validation_rules` variable to the controller stub renderer, generating correct rules per field type.
- `MakeControllerCommand` — inline stub now imports `Response` alongside `Request`.
- `MakeModelCommand` — inline stub now includes relation hints in comments (`hasMany`, `hasOne`, `belongsTo`).
- `Application` — registers `MakeRequestCommand`, `MakeTestCommand`, `RouteListCommand`.

### Breaking Changes
- None. All changes are additive or affect generated code only.

---

## [0.2.1] — Phase 5 / Phase 6 baseline

### Added
- `make:feature` — interactive CRUD scaffold. Generates model, controller, migration, 4 LTE views (index, show, create, edit), and route registration. Supports inline field definitions (`name:string price:decimal`) to skip prompts.
- `FieldParser` — converts field definitions into migration columns, fillable arrays, casts, form inputs (with `required` + `placeholder`), edit fields (with `placeholder`, no `required`), show fields, index headers/rows, and validation rules.
- `StubRenderer` — renders stub files by replacing `{{placeholder}}` variables.
- `EnvParser` — robust `.env` file parser (handles quotes, base64 values, `=` in values).
- `ProjectFinder` — detects Luany project root by scanning `composer.json` for `luany/framework` or `luany/core` dependency.
- `DoctorCommand` — environment health check. PHP version, required extensions, Composer version, project health (`.env`, `vendor`, migrations directory, `APP_KEY`, database connection).

### Fixed
- `FieldParser::toFormFields()` — applies `required` attribute and `placeholder` to all non-boolean inputs.
- `FieldParser::toEditFields()` — applies `placeholder` without `required` (pre-filled edit forms).

---

## [0.2.0] — Initial implementation

### Added
- `make:controller` — scaffold controller in `app/Controllers/`. Appends `Controller` suffix, supports subdirectory.
- `make:model` — scaffold model in `app/Models/`. Auto-derives snake_case table name from class name.
- `make:migration` — generate timestamped migration file in `database/migrations/`.
- `make:middleware` — scaffold middleware implementing `MiddlewareInterface` in `app/Http/Middleware/`.
- `make:provider` — scaffold service provider extending `ServiceProvider` in `app/Providers/`.
- `make:view` — generate LTE view file. Types: `page` (extends layout), `component` (standalone with `@style`), `layout` (yields `content`). Dot notation maps to directory structure.
- `migrate` — run all pending migrations via `MigrationRunner`.
- `migrate:rollback` — roll back the last migration batch.
- `migrate:fresh` — drop all tables and re-run all migrations.
- `migrate:status` — show migration status and batch numbers.
- `key:generate` — generate `APP_KEY` (base64-encoded 32 bytes) and write to `.env`. Creates `.env` from `.env.example` if missing.
- `cache:clear` — delete all compiled view files from `storage/cache/views/`.
- `serve` — start PHP built-in development server (`php -S host:port -t public`).
- `about` — display PHP version, framework version, app name, environment, debug mode.
- `list` — display all available commands with descriptions.
- `new` — create a new Luany project via `composer create-project`.
- Project detection — CLI auto-detects Luany projects by reading `composer.json`. No `vendor/` required for detection.
- Global vs project commands — commands that require a project fail gracefully with a clear message when run outside one.