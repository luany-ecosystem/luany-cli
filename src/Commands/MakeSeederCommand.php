<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Env;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Support\Portuguese;

class MakeSeederCommand extends BaseCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'make:seeder';
    }

    public function description(): string
    {
        return 'Scaffold a new seeder class';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $name = $args[0] ?? null;

        if (!$name) {
            throw CommandError::usage('make:seeder <Name>', 'make:seeder UserSeeder');
        }

        $name = $this->normalizeName($name, 'Seeder');
        $stub = $this->stub($name);
        if (Portuguese::mode(Env::basePath())['code']) {
            $stub = strtr($stub, [
                'Portable across SQLite, MySQL and PostgreSQL. With a model:' => 'Funciona em SQLite, MySQL e PostgreSQL. Com um modelo:',
                'Or with plain SQL:' => 'Ou com SQL:',
                "Models\\User::create(['name'" => "Models\\Utilizador::criar(['nome'",
                'INTO users (name,' => 'INTO utilizadores (nome,',
                'ada@example.com'   => 'ada@exemplo.ao',
            ]);
        }

        Output::current()->createFile("database/seeders/{$name}.php", $stub, 'seeder', $name, existsIsError: true);
    }

    private function stub(string $class): string
    {
        return <<<PHP
<?php

use Luany\Database\Seeder\Seeder;

class {$class} extends Seeder
{
    public function run(\\PDO \$pdo): void
    {
        // Portable across SQLite, MySQL and PostgreSQL. With a model:
        //   \App\Models\User::create(['name' => 'Ada', 'email' => 'ada@example.com']);
        //
        // Or with plain SQL:
        //   \$pdo->prepare('INSERT INTO users (name, email) VALUES (?, ?)')
        //       ->execute(['Ada', 'ada@example.com']);
    }
}
PHP;
    }
}