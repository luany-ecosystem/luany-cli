<?php

namespace LuanyCli\Tests\Commands;

use LuanyCli\Support\Portuguese;
use PHPUnit\Framework\TestCase;

/**
 * "Luany em Português" (L3b): command aliases, Portuguese generators.
 */
class PortugueseCommandsTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/luany_cli_pt_' . bin2hex(random_bytes(4));
        mkdir($this->project . '/vendor/luany/framework', 0777, true);
        file_put_contents($this->project . '/composer.json', json_encode(['require' => ['luany/framework' => '^1.8']]));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->project));
    }

    /** @return array{int, string} */
    private function luany(string $args): array
    {
        $cmd = 'cd ' . escapeshellarg($this->project) . ' && LUANY_NO_UPDATE_CHECK=1 ' . escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg(dirname(__DIR__, 2) . '/bin/luany') . ' ' . $args . ' 2>&1';
        exec($cmd, $out, $code);

        return [$code, (string) preg_replace('/\e\[[0-9;]*m/', '', implode("\n", $out))];
    }

    private function portugueseProject(bool $package = true): void
    {
        file_put_contents($this->project . '/.env', "LUANY_SYNTAX=pt\nLUANY_DEV_LANGUAGE=pt\n");
        if ($package) {
            mkdir($this->project . '/vendor/luany/pt', 0777, true);
        }
    }

    public function test_every_alias_points_to_a_command(): void
    {
        [, $out] = $this->luany('list');
        foreach (array_unique(Portuguese::COMMANDS) as $english) {
            $this->assertStringContainsString($english, $out, "alias target [{$english}] is not a command");
        }
    }

    public function test_aliases_run_the_english_command(): void
    {
        [$code, $out] = $this->luany('criar:modelo Post --json');
        $this->assertSame(0, $code, $out);
        $this->assertSame('make:model', json_decode($out, true)['command']);
        $this->assertFileExists($this->project . '/app/Models/Post.php');
    }

    public function test_list_in_portuguese_shows_both_names(): void
    {
        $this->portugueseProject(false);
        [, $out] = $this->luany('list');

        $this->assertMatchesRegularExpression('/criar:controlador\s+make:controller\s+Criar um controlador/', $out);
        $this->assertStringContainsString('Comandos (o nome inglês também funciona):', $out);
    }

    public function test_help_version_and_list(): void
    {
        $this->portugueseProject(false);
        $this->assertSame([0, "\n  luany criar:modelo\n\n  Criar um modelo\n"], $this->luany('ajuda criar:modelo'));
        $this->assertSame($this->luany('list'), $this->luany('listar'));
        $this->assertSame($this->luany('list'), $this->luany('ajuda'));
        [$code, $out] = $this->luany('--version');
        $this->assertSame(0, $code);
        $this->assertStringStartsWith('luany/cli ', $out);
        [, $out] = $this->luany('fila:trabalhar --help');
        $this->assertStringContainsString('  luany fila:trabalhar', $out);
        $this->assertStringContainsString('--once                 uma tarefa e para', $out);
    }

    public function test_a_mistyped_command_gets_a_suggestion_in_the_language_of_the_project(): void
    {
        [$code, $out] = $this->luany('make:modle Post');
        $this->assertSame(1, $code);
        $this->assertStringContainsString("Did you mean: luany make:model", $out);
        $this->assertStringNotContainsString('route:list', $out, 'the list would hide it');

        $this->portugueseProject(false);
        foreach (['doutor' => 'diagnostico', 'criar:model' => 'criar:modelo', 'migrate:statu' => 'migrar:estado'] as $typed => $meant) {
            $this->assertStringContainsString("Queria dizer: luany {$meant}", $this->luany($typed)[1]);
        }
        $this->assertStringContainsString('rota:listar', $this->luany('xyzxyz')[1], 'nothing like it: the list');
    }

    public function test_outside_a_project_the_command_says_the_language(): void
    {
        exec('rm -rf ' . escapeshellarg($this->project) . '/*');
        putenv('LC_ALL=C');
        try {
            $this->assertStringContainsString('Usage: luany new', $this->luany('new')[1]);
            $this->assertStringContainsString('Utilização: luany novo', $this->luany('novo')[1]);
            $this->assertStringContainsString('tem de ser corrido dentro de um projeto', $this->luany('migrar')[1]);
            putenv('LC_ALL=pt_PT.UTF-8');
            $this->assertStringContainsString('Utilização: luany novo', $this->luany('new')[1]);
        } finally {
            putenv('LC_ALL');
        }
    }

    public function test_feature_in_portuguese(): void
    {
        $this->portugueseProject();
        [$code, $out] = $this->luany('criar:funcionalidade Autor nome:texto bio:texto_longo? ativo:booleano papel_id:estrangeira');
        $this->assertSame(0, $code, $out);

        $model = (string) file_get_contents($this->project . '/app/Models/Autor.php');
        $this->assertStringContainsString('class Autor extends Modelo', $model);
        $this->assertStringContainsString("protected string \$tabela = 'autores';", $model);
        $this->assertStringContainsString('protected array $conversoes', $model);
        $this->assertStringContainsString('$this->pertenceA(Papel::class', $model);

        $controller = (string) file_get_contents($this->project . '/app/Controllers/AutorControlador.php');
        $this->assertStringContainsString("'nome' => ['obrigatorio', 'texto', 'max:255']", $controller);
        $this->assertStringContainsString("'existe:papeis,id'", $controller);
        $this->assertStringContainsString('Autor::criar($validados)', $controller);

        $migration = (string) file_get_contents((string) glob($this->project . '/database/migrations/*_create_autores_table.php')[0]);
        $this->assertStringContainsString("\$t->textoLongo('bio')->anulavel();", $migration);
        $this->assertStringContainsString("\$t->chaveEstrangeira('papel_id')->restrita('papeis');", $migration);

        $this->assertStringContainsString("Rota::recurso('autores', AutorControlador::class);", (string) file_get_contents($this->project . '/routes/autores.php'));

        foreach (['app/Models/Autor.php', 'app/Controllers/AutorControlador.php', 'routes/autores.php'] as $file) {
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($this->project . '/' . $file), $lint, $lintCode);
            $this->assertSame(0, $lintCode, $file);
        }

        // Forms: errors and the previous values with luany/pt's helpers.
        $create = (string) file_get_contents($this->project . '/views/pages/autores/criar.lte');
        $this->assertStringContainsString("@php(\$errors = sessao('errors', []))", $create);
        $this->assertStringContainsString("@se(!empty(\$errors['nome']))", $create);
        $this->assertStringContainsString("value=\"{{ valorAnterior('nome') }}\"", $create);
        $this->assertStringNotContainsString("{{ old(", $create);

        // The generated views compile with the Portuguese directives.
        $engine = (new \Luany\Lte\Engine($this->project . '/views', $this->project . '/cache'))->setSyntax('pt');
        foreach (glob($this->project . '/views/pages/autores/*.lte') ?: [] as $view) {
            $source = (string) file_get_contents($view);
            $this->assertStringContainsString('@secao(', $source);
            $engine->getCompiler()->buildTree($engine->getParser()->parse($source));
        }
    }

    public function test_addresses_and_views_in_portuguese(): void
    {
        $this->portugueseProject();
        // Before luany/pt 1.4, Rota::recurso() would ignore 'caminhos'.
        $data = json_decode($this->luany('criar:funcionalidade Autor nome:texto --json')[1], true);
        $this->assertContains('/autores/create', array_column($data['data']['routes'], 'uri'));
        $this->assertStringContainsString("'/autores/' . \$id . '/edit'", (string) file_get_contents($this->project . '/app/Controllers/AutorControlador.php'));

        mkdir($this->project . '/vendor/luany/pt/src');
        file_put_contents($this->project . '/vendor/luany/pt/src/Rota.php', "<?php // \$opcoes['caminhos']");
        [$code, $out] = $this->luany('criar:funcionalidade Livro titulo:texto');
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('/livros/{id}/editar', $out);
        $this->assertSame(['criar.lte', 'editar.lte', 'lista.lte', 'ver.lte'], array_values(array_diff((array) scandir($this->project . '/views/pages/livros'), ['.', '..'])));
        $this->assertStringContainsString("Rota::recurso('livros', LivroControlador::class, ['caminhos' => ['create' => 'criar', 'edit' => 'editar']]);", (string) file_get_contents($this->project . '/routes/livros.php'));

        $controller = (string) file_get_contents($this->project . '/app/Controllers/LivroControlador.php');
        foreach (["vista('pages.livros.lista'", "vista('pages.livros.ver'", "vista('pages.livros.criar')", "vista('pages.livros.editar'", "], '/livros/criar');", "], '/livros/' . \$id . '/editar');"] as $text) {
            $this->assertStringContainsString($text, $controller);
        }
        foreach (['lista', 'ver', 'criar', 'editar'] as $view) {
            $source = (string) file_get_contents("{$this->project}/views/pages/livros/{$view}.lte");
            $this->assertDoesNotMatchRegularExpression('~/create|/edit"|\{\{(path|view)_~', $source, $view);
        }
    }

    public function test_the_questions_of_a_feature_in_portuguese(): void
    {
        $this->portugueseProject();
        $answers = implode('\\n', ['s', 'titulo', 'string', 'resumo', 'texto_longo', 'paginas:integer', '', 's', '']);
        exec('cd ' . escapeshellarg($this->project) . " && printf '{$answers}' | LUANY_NO_UPDATE_CHECK=1 " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/luany') . ' criar:funcionalidade Livro 2>&1', $lines, $code);
        $out = (string) preg_replace('/\e\[[0-9;]*m/', '', implode("\n", $lines));

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('Acrescentar campos?', $out);
        $this->assertStringNotContainsString('desconhecida', $out, 'the English name of a type is accepted');
        $this->assertMatchesRegularExpression('/titulo +texto\s+resumo +texto_longo\s+paginas +inteiro\s/', $out);
        $this->assertStringContainsString("\$t->texto('titulo')", (string) file_get_contents((string) glob($this->project . '/database/migrations/*')[0]));
    }

    public function test_views_only_without_the_package(): void
    {
        $this->portugueseProject(false);
        $this->luany('criar:funcionalidade Post title:string');

        $this->assertStringContainsString('extends Model', (string) file_get_contents($this->project . '/app/Models/Post.php'));
        $this->assertFileExists($this->project . '/app/Controllers/PostController.php');
        $this->assertStringContainsString('@listar(', (string) file_get_contents($this->project . '/views/pages/posts/index.lte'));

        // Without luany/pt the helpers stay English (sessao() would not exist).
        $create = (string) file_get_contents($this->project . '/views/pages/posts/create.lte');
        $this->assertStringContainsString("session('errors', [])", $create);
        $this->assertStringContainsString("{{ old('title') }}", $create);
        $this->assertStringContainsString("@se(!empty(\$errors['title']))", $create);
    }

    public function test_single_generators_in_portuguese(): void
    {
        $this->portugueseProject();
        $this->luany('criar:controlador Painel');
        $this->luany('criar:migracao create_cancoes_table');
        $this->luany('criar:vista pages.sobre');

        $this->assertStringContainsString("return vista('pages.home');", (string) file_get_contents($this->project . '/app/Controllers/PainelControlador.php'));
        $this->assertStringContainsString("Esquema::para(\$pdo)->criar('cancoes'", (string) file_get_contents((string) glob($this->project . '/database/migrations/*.php')[0]));
        $this->assertStringContainsString("@estende('layouts.main')", (string) file_get_contents($this->project . '/views/pages/sobre.lte'));
    }

    public function test_portuguese_plural(): void
    {
        foreach (['produto' => 'produtos', 'autor' => 'autores', 'papel' => 'papeis', 'item' => 'itens', 'cancao' => 'cancoes', 'pais' => 'paises', 'mes' => 'meses'] as $one => $many) {
            $this->assertSame($many, Portuguese::plural($one), $one);
        }
    }

    /** @return array{0: array<string, string>, 1: string} the files and the output */
    private function generate(): array
    {
        $files = [];
        $all   = '';
        foreach ([
            'criar:tarefa EnviarFatura' => 'app/Jobs/EnviarFatura.php', 'criar:politica Livro' => 'app/Policies/LivroPolicy.php',
            'criar:requisicao Livro' => 'app/Http/Requests/LivroRequest.php', 'criar:middleware Idade' => 'app/Http/Middleware/IdadeMiddleware.php',
            'criar:seeder Livro' => 'database/seeders/LivroSeeder.php', 'criar:teste Livro' => 'tests/LivroTest.php',
        ] as $command => $file) {
            [$code, $out] = $this->luany($command);
            $this->assertSame(0, $code, $out);
            $files[$command] = (string) file_get_contents("{$this->project}/{$file}");
            $all .= $out;
            exec(PHP_BINARY . ' -l ' . escapeshellarg("{$this->project}/{$file}") . ' 2>&1', $lint, $status);
            $this->assertSame(0, $status, implode("\n", $lint));
        }

        return [$files, $all];
    }

    public function test_the_other_generators_write_portuguese(): void
    {
        $this->portugueseProject();
        mkdir($this->project . '/vendor/luany/pt/src');
        touch($this->project . '/vendor/luany/pt/src/Tarefa.php');
        touch($this->project . '/vendor/luany/pt/src/Permissoes.php');
        mkdir($this->project . '/app/Models', 0777, true);
        touch($this->project . '/app/Models/Utilizador.php');
        [$files] = $this->generate();
        foreach ([
            'criar:tarefa EnviarFatura' => ['use Luany\Pt\Tarefa;', 'extends Tarefa', 'public function executar()', 'despachar(new EnviarFatura())'],
            'criar:politica Livro'      => ['public function atualizar(Utilizador $utilizador, Livro $livro): bool', 'criar(Utilizador $utilizador)', "autorizar('criar', Livro::class)"],
            'criar:requisicao Livro'    => ['private Request $requisicao', '$this->requisicao->body()', "'obrigatorio|texto|min:2|max:255'", 'Os dados a validar'],
            'criar:middleware Idade'    => ['$resposta = $seguinte($requisicao);', '// Antes'],
            'criar:seeder Livro'        => ['Utilizador::criar(['],
            'criar:teste Livro'         => ['test_exemplo'],
        ] as $command => $texts) {
            foreach ($texts as $text) {
                $this->assertStringContainsString($text, $files[$command]);
            }
        }
        // No comment is left in English, and no placeholder.
        $this->assertDoesNotMatchRegularExpression('/\b(the|with|what|whether|get|before|after|set up)\b|\{\{/i', (string) preg_replace('/^(use|namespace) .*$|->\w+\(|function \w+/m', '', implode("\n", $files)));

        $this->luany('criar:politica Utilizador');
        $this->assertStringContainsString('ver(Utilizador $utilizador, Utilizador $registo)', (string) file_get_contents($this->project . '/app/Policies/UtilizadorPolicy.php'));
    }

    public function test_an_older_luany_pt_gets_what_it_can_run(): void
    {
        $this->portugueseProject();
        [$files] = $this->generate();
        $this->assertStringContainsString('extends Job', $files['criar:tarefa EnviarFatura']);
        $this->assertStringContainsString('public function update(', $files['criar:politica Livro']);
    }

    public function test_an_english_project_keeps_english_even_with_the_portuguese_commands(): void
    {
        [$files] = $this->generate();
        $this->assertStringContainsString('extends Job', $files['criar:tarefa EnviarFatura']);
        $this->assertStringContainsString('Whether validation passed.', $files['criar:requisicao Livro']);
        $this->assertStringContainsString('// Before', $files['criar:middleware Idade']);
    }
}
