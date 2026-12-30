<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Env;
use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Support\Portuguese;

class MakePolicyCommand extends BaseCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'make:policy';
    }

    public function description(): string
    {
        return 'Scaffold the authorization rules of a model';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $name = $args[0] ?? null;

        if (!$name) {
            throw CommandError::usage('make:policy <Model>', 'make:policy Post');
        }

        ['subPath' => $subPath, 'className' => $className] = $this->normalizeClassPath($name, 'Policy');

        $below    = $subPath ? '\\' . str_replace('/', '\\', $subPath) : '';
        $relative = 'app/Policies/' . ($subPath ? $subPath . '/' : '') . "{$className}.php";
        $model    = substr($className, 0, -strlen('Policy'));
        if ($model === '') {
            throw CommandError::usage('make:policy <Model>', 'make:policy Post');
        }

        Output::current()->createFile($relative, $this->stub($className, $below, $model, $this->userModel()), 'policy', $className);
    }

    /** The class of the users: User, or Utilizador in a project made by the Portuguese starter. */
    private function userModel(): string
    {
        $models = Env::basePath() . '/app/Models/';

        return !is_file($models . 'User.php') && is_file($models . 'Utilizador.php') ? 'Utilizador' : 'User';
    }

    private function stub(string $name, string $below, string $model, string $user): string
    {
        $pt       = Portuguese::writes(Env::basePath(), 'Permissoes');
        $variable = lcfirst($model);
        if (in_array($variable, [$pt ? 'utilizador' : 'user', 'this'], true)) {
            $variable = $pt ? 'registo' : 'record';
        }
        $imports = array_unique(["use App\\Models{$below}\\{$model};", "use App\\Models\\{$user};"]);
        sort($imports);
        $imports = implode("\n", $imports);

        if ($pt) {
            return Portuguese::stub('policy', [
                'namespace' => "App\\Policies{$below}", 'imports' => $imports, 'class' => $name,
                'model' => $model, 'variable' => $variable, 'user' => $user,
            ]);
        }

        return <<<PHP
<?php

namespace App\\Policies{$below};

{$imports}

/**
 * Who may do what with a {$model}: authorize('update', \${$variable}) asks update().
 *
 * Only true allows. Guests are refused, unless a method accepts them (?{$user} \$user).
 */
class {$name}
{
    public function view({$user} \$user, {$model} \${$variable}): bool
    {
        return false;
    }

    /** authorize('create', {$model}::class) */
    public function create({$user} \$user): bool
    {
        return false;
    }

    public function update({$user} \$user, {$model} \${$variable}): bool
    {
        return false;
    }

    public function delete({$user} \$user, {$model} \${$variable}): bool
    {
        return false;
    }
}

PHP;
    }
}
