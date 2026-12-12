# Testes ponta a ponta do Luany

Cobrem o ecossistema inteiro (CLI, esqueleto, framework, starter, `luany/pt`, `luany/lphp`). Correm-se antes de um release; não fazem parte do pacote (`export-ignore`) nem do PHPUnit.

Instalações reais (Packagist), servidor HTTP real (`luany serve`) e `curl`. Cada script imprime ✓/✗ e termina com código ≠ 0 se algo falhar.

| Script | Cenário |
|---|---|
| `01-blog.sh <projeto>` | `luany new` + `make:feature Post`: páginas, 404, CSRF, validação, CRUD, escape, `_method`, cookie de sessão |
| `02-ops.sh <projeto>` | `doctor`, `--dry-run`, cache de rotas, `.env` encriptado em produção, páginas de erro, log |
| `03-loja.sh <projeto>` | Projeto em português (`LUANY_SYNTAX=pt`, `luany/pt`, `pt_AO`) + `criar:funcionalidade Produto` |
| `04-starter.sh <projeto>` | `luany/starter`: registo, verificação do email, entrar/sair, recuperação da palavra-passe, limite de tentativas |
| `05-lphp.sh <starter> <cópia>` | L4: `.lphp` no starter, compilação, linhas, `--check`, hook de pre-commit, erros, HTTP |
| `06-db.sh <mysql\|pgsql> <blog> <starter> <loja> <pasta>` | 01, 03 e 04 outra vez sobre MySQL / PostgreSQL, mais migrações |

## Correr

```bash
bash e2e/01-blog.sh ~/luany-e2e/blog
bash e2e/06-db.sh pgsql ~/luany-e2e/blog ~/luany-e2e/starter ~/luany-e2e/loja ~/luany-e2e/db
```

Precisam de `luany` no PATH, `curl`, `fuser` (psmisc), `git` e, para o 06, Docker.

## Preparar

```bash
mkdir -p ~/luany-e2e && cd ~/luany-e2e
luany new blog && (cd blog && luany make:feature Post title:string body:text published:boolean && luany migrate)
luany novo loja   # .env: LUANY_SYNTAX=pt, LUANY_DEV_LANGUAGE=pt, APP_LOCALE=pt_AO; composer require luany/pt
                  # luany criar:funcionalidade Produto nome:texto preco:decimal descricao:texto_longo? ativo:booleano; luany migrar
composer create-project luany/starter starter
```

## Bases de dados (contentores só para estes testes)

```bash
docker run -d --name luany-e2e-mysql -p 127.0.0.1:3319:3306 -e MYSQL_ROOT_PASSWORD=e2e-root \
  -e MYSQL_DATABASE=luany_e2e -e MYSQL_USER=luany -e MYSQL_PASSWORD=e2e-pass mysql:8.4
docker run -d --name luany-e2e-pgsql -p 127.0.0.1:5439:5432 -e POSTGRES_USER=luany \
  -e POSTGRES_PASSWORD=e2e-pass -e POSTGRES_DB=luany_e2e postgres:16-alpine
# no fim: docker rm -f luany-e2e-mysql luany-e2e-pgsql
```

O PHP precisa de `pdo_mysql` e `pdo_pgsql` (`sudo apt install php8.3-mysql php8.3-pgsql`).
