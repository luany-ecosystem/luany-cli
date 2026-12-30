<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Env;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Support\Portuguese;

class MakeRequestCommand extends BaseCommand implements StructuredCommand
{
    private const PORTUGUESE = [
        'private Request $request' => 'private Request $requisicao',
        '$this->request->'         => '$this->requisicao->',
        "The data to validate (defaults to the full request body).\n     * Override to restrict which keys are validated."
            => "Os dados a validar: por omissão, todo o corpo do pedido.\n     * Altere-o para validar só alguns campos.",
        "Validation rules.\n     * Keys are field names; values are pipe-separated rule strings.\n     *\n     * Supported rules:\n     *   required, string, email, numeric, min:{n}, max:{n},\n     *   in:{a},{b}, confirmed, unique:{table},{column}"
            => "As regras de cada campo, separadas por |. Algumas:\n     *   obrigatorio, opcional, texto, email, numerico, min:{n}, max:{n},\n     *   em:{a},{b}, confirmado, unico:{tabela},{coluna}",
        "// 'name'  => 'required|string|min:2|max:255',"      => "// 'nome'  => 'obrigatorio|texto|min:2|max:255',",
        "// 'email' => 'required|email|unique:users,email',"  => "// 'email' => 'obrigatorio|email|unico:utilizadores,email',",
        'Whether validation passed.'                          => 'Se os dados são válidos.',
        'Whether validation failed.'                          => 'Se algum campo não é válido.',
        'Get validation error messages grouped by field.'     => 'As mensagens de erro de cada campo.',
        'Get only the data that passed validation.'           => 'Só os dados que passaram na validação.',
    ];

    public function name(): string
    {
        return 'make:request';
    }

    public function description(): string
    {
        return 'Scaffold a new form request validation class';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $name = $args[0] ?? null;

        if (!$name) {
            throw CommandError::usage('make:request <RequestName>', 'make:request StoreUserRequest');
        }

        // Normalise — append 'Request' suffix if missing
        ['subPath' => $subPath, 'className' => $className] = $this->normalizeClassPath($name, 'Request');

        $namespace = 'App\\Http\\Requests' . ($subPath ? '\\' . str_replace('/', '\\', $subPath) : '');
        $relative  = 'app/Http/Requests/' . ($subPath ? $subPath . '/' : '') . "{$className}.php";

        $stub = $this->stub($className, $namespace);
        if (Portuguese::mode(Env::basePath())['code']) {
            $stub = strtr($stub, self::PORTUGUESE);
        }

        Output::current()->createFile($relative, $stub, 'request', $className);
    }

    private function stub(string $name, string $namespace): string
    {
        return <<<PHP
<?php

namespace {$namespace};

use Luany\Core\Http\Request;
use Luany\Framework\Validation\Validator;

class {$name}
{
    private Validator \$validator;

    public function __construct(private Request \$request)
    {
        \$this->validator = Validator::make(\$this->data(), \$this->rules());
    }

    /**
     * The data to validate (defaults to the full request body).
     * Override to restrict which keys are validated.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return \$this->request->body();
    }

    /**
     * Validation rules.
     * Keys are field names; values are pipe-separated rule strings.
     *
     * Supported rules:
     *   required, string, email, numeric, min:{n}, max:{n},
     *   in:{a},{b}, confirmed, unique:{table},{column}
     *
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            // 'name'  => 'required|string|min:2|max:255',
            // 'email' => 'required|email|unique:users,email',
        ];
    }

    /**
     * Whether validation passed.
     */
    public function passes(): bool
    {
        return \$this->validator->passes();
    }

    /**
     * Whether validation failed.
     */
    public function fails(): bool
    {
        return \$this->validator->fails();
    }

    /**
     * Get validation error messages grouped by field.
     *
     * @return array<string, array<string>>
     */
    public function errors(): array
    {
        return \$this->validator->errors();
    }

    /**
     * Get only the data that passed validation.
     *
     * @return array<string, mixed>
     */
    public function validated(): array
    {
        return \$this->validator->validated();
    }
}
PHP;
    }
}
