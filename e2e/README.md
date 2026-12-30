# Luany end-to-end tests

They cover the whole ecosystem (CLI, skeleton, framework, starter). They run on GitHub (E2E workflow) and by hand before a release; they are not part of the package (`export-ignore`) nor of PHPUnit.

Real installs (Packagist), a real HTTP server (`luany serve`) and `curl`. Each script prints ✓/✗ and exits with a non-zero code when something fails.

| Script | Scenario |
|---|---|
| `01-blog.sh <project>` | `luany new` + `make:feature Post`: pages, 404, CSRF, validation, CRUD, escaping, `_method`, session cookie |
| `02-ops.sh <project>` | `doctor`, `--dry-run`, route cache, encrypted `.env` in production, error pages, log |
| `04-starter.sh <project>` | `luany new --starter`: sign-up, email verification, sign-in and out, password recovery, throttling |
| `06-db.sh <mysql\|pgsql> <blog> <starter> <dir>` | 01 and 04 again on MySQL / PostgreSQL, plus migrations |
| `07-worker.sh <starter>` | Worker mode (FrankenPHP): two members and guests, in turns and at the same time; nobody sees the session, name, old input or flash message of another; emails sent after the response leave at once |

## Run

```bash
bash e2e/prepare.sh ~/luany-e2e                          # blog and starter, from Packagist
bash e2e/run-all.sh ~/luany-e2e                          # 01, 02, 04 and 07
E2E_DB="mysql pgsql" bash e2e/run-all.sh ~/luany-e2e     # and 06 (needs the servers below)
bash e2e/04-starter.sh ~/luany-e2e/starter               # one scenario
E2E_WORKER=1 bash e2e/run-all.sh ~/luany-e2e             # all with `luany serve --worker` (needs frankenphp)
```

They need `luany` on the PATH, `curl`, `fuser` (psmisc), `git` and PHP with `pdo_sqlite`, `pdo_mysql`, `pdo_pgsql` and `sodium`.

With `E2E_WORKER=1`, every server starts with `luany serve --worker`: the application stays in memory and serves every request, so state that leaks between visitors makes the scenarios fail. 07 always runs in worker mode and is skipped without the `frankenphp` binary (`curl https://frankenphp.dev/install.sh | sh`, or `FRANKENPHP_BINARY`).

On GitHub, the **E2E** workflow (`.github/workflows/e2e.yml`) runs everything every night (in a second job, again in worker mode), on every push to `main` and `2.x` and on the PRs that touch the CLI. It uses the CLI of the checkout and the published versions of every other package, so it also catches a release of another package that breaks a project.

## Databases (only for 06)

On GitHub they are services of the workflow. Locally, containers of their own:

```bash
docker run -d --name luany-e2e-mysql -p 127.0.0.1:3319:3306 -e MYSQL_ROOT_PASSWORD=e2e-root \
  -e MYSQL_DATABASE=luany_e2e -e MYSQL_USER=luany -e MYSQL_PASSWORD=e2e-pass mysql:8.4
docker run -d --name luany-e2e-pgsql -p 127.0.0.1:5439:5432 -e POSTGRES_USER=luany \
  -e POSTGRES_PASSWORD=e2e-pass -e POSTGRES_DB=luany_e2e postgres:16-alpine
# at the end: docker rm -f luany-e2e-mysql luany-e2e-pgsql
```

On Ubuntu: `sudo apt install php8.3-mysql php8.3-pgsql psmisc`.
