# Testes ponta a ponta do Luany

Cobrem o ecossistema inteiro (CLI, esqueleto, framework, starter, `luany/pt`, `luany/lphp`). Correm no GitHub (workflow E2E) e à mão antes de um release; não fazem parte do pacote (`export-ignore`) nem do PHPUnit.

Instalações reais (Packagist), servidor HTTP real (`luany serve`) e `curl`. Cada script imprime ✓/✗ e termina com código ≠ 0 se algo falhar.

| Script | Cenário |
|---|---|
| `01-blog.sh <projeto>` | `luany new` + `make:feature Post`: páginas, 404, CSRF, validação, CRUD, escape, `_method`, cookie de sessão |
| `02-ops.sh <projeto>` | `doctor`, `--dry-run`, cache de rotas, `.env` encriptado em produção, páginas de erro, log |
| `03-loja.sh <projeto>` | Projeto em português (`LUANY_SYNTAX=pt`, `luany/pt`, `pt_AO`) + `criar:funcionalidade Produto` |
| `04-starter.sh <projeto>` | `luany/starter`: registo, verificação do email, entrar/sair, recuperação da palavra-passe, limite de tentativas |
| `05-lphp.sh <starter> <cópia>` | L4: `.lphp` no starter, compilação, linhas, `--check`, hook de pre-commit, erros, HTTP |
| `06-db.sh <mysql\|pgsql> <blog> <starter> <loja> <pasta>` | 01, 03 e 04 outra vez sobre MySQL / PostgreSQL, mais migrações |
| `07-worker.sh <starter>` | Modo worker (FrankenPHP): dois membros e visitantes alternados e em simultâneo; ninguém vê a sessão, o nome, o input antigo ou a mensagem flash de outro; emails pós-resposta saem logo |

## Correr

```bash
bash e2e/prepare.sh ~/luany-e2e                          # blog, loja e starter, a partir do Packagist
bash e2e/run-all.sh ~/luany-e2e                          # 01–05
E2E_DB="mysql pgsql" bash e2e/run-all.sh ~/luany-e2e     # e o 06 (precisa dos servidores abaixo)
bash e2e/04-starter.sh ~/luany-e2e/starter               # um cenário só
E2E_WORKER=1 bash e2e/run-all.sh ~/luany-e2e             # todos com `luany serve --worker` (precisa do frankenphp)
```

Precisam de `luany` no PATH, `curl`, `fuser` (psmisc), `git` e o PHP com `pdo_sqlite`, `pdo_mysql`, `pdo_pgsql` e `sodium`.

Com `E2E_WORKER=1`, cada servidor arranca com `luany serve --worker`: a aplicação fica em memória e serve todos os pedidos, por isso uma fuga de estado entre visitantes faz falhar os cenários. O 07 corre sempre em modo worker e é saltado sem o binário `frankenphp` (`curl https://frankenphp.dev/install.sh | sh`, ou `FRANKENPHP_BINARY`).

No GitHub, o workflow **E2E** (`.github/workflows/e2e.yml`) corre tudo todas as noites (num segundo job, outra vez em modo worker), em cada push para a `main` e nos PRs que mexem na CLI. Usa a CLI do próprio checkout e as versões publicadas de todos os outros pacotes, por isso apanha também um release de outro pacote que estrague um projeto.

## Bases de dados (só para o 06)

No GitHub são serviços do workflow. Localmente, contentores próprios:

```bash
docker run -d --name luany-e2e-mysql -p 127.0.0.1:3319:3306 -e MYSQL_ROOT_PASSWORD=e2e-root \
  -e MYSQL_DATABASE=luany_e2e -e MYSQL_USER=luany -e MYSQL_PASSWORD=e2e-pass mysql:8.4
docker run -d --name luany-e2e-pgsql -p 127.0.0.1:5439:5432 -e POSTGRES_USER=luany \
  -e POSTGRES_PASSWORD=e2e-pass -e POSTGRES_DB=luany_e2e postgres:16-alpine
# no fim: docker rm -f luany-e2e-mysql luany-e2e-pgsql
```

No Ubuntu: `sudo apt install php8.3-mysql php8.3-pgsql psmisc`.
