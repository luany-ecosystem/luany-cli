<?php

namespace LuanyCli\Support;

/**
 * "Luany em Português" names for the CLI (layer L3b).
 *
 * Command aliases are always on (`luany criar:controlador`); field types
 * accept Portuguese names (`nome:texto preco:decimal`).
 */
final class Portuguese
{
    /** Portuguese command => English command. */
    public const COMMANDS = [
        'novo'                 => 'new',
        'listar'               => 'list',
        'servir'               => 'serve',
        'criar:controlador'    => 'make:controller',
        'criar:modelo'         => 'make:model',
        'criar:migracao'       => 'make:migration',
        'criar:seeder'         => 'make:seeder',
        'criar:middleware'     => 'make:middleware',
        'criar:provedor'       => 'make:provider',
        'criar:vista'          => 'make:view',
        'criar:politica'       => 'make:policy',
        'criar:requisicao'     => 'make:request',
        'criar:tarefa'         => 'make:job',
        'criar:teste'          => 'make:test',
        'criar:funcionalidade' => 'make:feature',
        'migrar'               => 'migrate',
        'migrar:reverter'      => 'migrate:rollback',
        'migrar:estado'        => 'migrate:status',
        'migrar:recriar'       => 'migrate:fresh',
        'bd:semear'            => 'db:seed',
        'fila:trabalhar'       => 'queue:work',
        'fila:reiniciar'       => 'queue:restart',
        'fila:falhadas'        => 'queue:failed',
        'fila:repetir'         => 'queue:retry',
        'fila:esquecer'        => 'queue:forget',
        'fila:tabela'          => 'queue:table',
        'agenda:correr'        => 'schedule:run',
        'agenda:trabalhar'     => 'schedule:work',
        'agenda:listar'        => 'schedule:list',
        'rota:listar'          => 'route:list',
        'rota:cache'           => 'route:cache',
        'rota:limpar'          => 'route:clear',
        'otimizar'             => 'optimize',
        'otimizar:limpar'      => 'optimize:clear',
        'vista:verificar'      => 'view:check',
        'chave:gerar'          => 'key:generate',
        'cache:limpar'         => 'cache:clear',
        'env:cifrar'           => 'env:encrypt',
        'env:decifrar'         => 'env:decrypt',
        'env:editar'           => 'env:edit',
        'env:definir'          => 'env:set',
        'diagnostico'          => 'doctor',
        'sobre'                => 'about',
        'atualizar'            => 'self-update',
        'compilar'             => 'compile',
        'ia:contexto'          => 'ai:context',
    ];

    /** Portuguese field type => English field type (make:feature). */
    public const FIELD_TYPES = [
        'texto'        => 'string',
        'texto_longo'  => 'text',
        'textolongo'   => 'text',
        'inteiro'      => 'integer',
        'booleano'     => 'boolean',
        'data'         => 'date',
        'data_hora'    => 'datetime',
        'datahora'     => 'datetime',
        'estrangeira'  => 'foreign',
        'chave'        => 'foreign',
    ];

    /** What the usage of a command calls its arguments. */
    private const ARGUMENTS = [
        '<ControllerName>' => '<Nome>', '<ModelName>' => '<Nome>', '<MiddlewareName>' => '<Nome>', '<ProviderName>' => '<Nome>',
        '<RequestName>' => '<Nome>', '<TestName>' => '<Nome>', '<FeatureName>' => '<Nome>', '<Name>' => '<Nome>', '<name>' => '<nome>',
        '<Model>' => '<Modelo>', '<migration_name>' => '<nome_da_migracao>', '[field:type …]' => '[campo:tipo …]',
        '<id|all>' => '<id|todos>', 'title:string body:text?' => 'titulo:texto resumo:texto_longo?',
    ];

    /** "luany make:model <ModelName>" → "luany criar:modelo <Nome>" in a text for the developer. */
    public static function commands(string $text): string
    {
        $text = (string) preg_replace_callback(
            '/\bluany ([a-z]+(?:[:-][a-z]+)?)(?![\w:\/-])/',
            static fn (array $m): string => 'luany ' . (self::commandAlias($m[1]) ?? $m[1]),
            $text,
        );

        return strtr($text, self::ARGUMENTS);
    }

    /**
     * The field types to choose from, with their names in the project's language.
     *
     * @return array<string, string> name => what it is for
     */
    public static function fieldTypeChoices(): array
    {
        $choices = [];
        foreach (FieldParser::TYPE_DESCRIPTIONS as $type => $description) {
            $choices[self::shownType($type)] = Text::t($description);
        }

        return $choices;
    }

    /** "string" as the developer writes it: "texto" in a Portuguese project. */
    public static function shownType(string $type): string
    {
        $pt = \LuanyCli\Output\Output::current()->text->language === 'pt';

        return $pt ? (array_search($type, self::FIELD_TYPES, true) ?: $type) : $type;
    }

    public static function fieldTypes(): string
    {
        return implode(', ', array_map(self::shownType(...), FieldParser::TYPES));
    }

    /** The Portuguese alias of an English command, or null. */
    public static function commandAlias(string $english): ?string
    {
        $alias = array_search($english, self::COMMANDS, true);

        return $alias === false ? null : $alias;
    }

    public static function fieldType(string $type): string
    {
        return self::FIELD_TYPES[strtolower($type)] ?? $type;
    }

    /**
     * Portuguese plural of a lowercase word: produto → produtos, autor →
     * autores, papel → papeis, item → itens, cancao → cancoes. Same rule as
     * luany/pt's ChaveEstrangeira::tabelaPt().
     */
    public static function plural(string $word): string
    {
        return match (true) {
            (bool) preg_match('/(r|z|s)$/', $word) => $word . 'es',
            (bool) preg_match('/(a|e|i|o|u)l$/', $word) => substr($word, 0, -1) . 'is',
            (bool) preg_match('/m$/', $word) => substr($word, 0, -1) . 'ns',
            (bool) preg_match('/ão$/u', $word) => substr($word, 0, -strlen('ão')) . 'ões',
            str_ends_with($word, 'ao') => substr($word, 0, -2) . 'oes',
            default => $word . 's',
        };
    }

    // ── Generators (syntax = pt) ────────────────────────────────────────────

    /**
     * What the generators write in Portuguese for this project:
     *   views → LUANY_SYNTAX=pt (diretivas @se, @paracada…)
     *   code  → also luany/pt installed (Modelo, Esquema, Rota, validar()…)
     *
     * @return array{views: bool, code: bool}
     */
    public static function mode(string $base): array
    {
        $views = ProjectSettings::get($base, 'LUANY_SYNTAX', 'en') === 'pt';

        return ['views' => $views, 'code' => $views && self::hasPackage($base)];
    }

    /**
     * Whether to write Portuguese PHP with luany/pt's class $class, which
     * its first versions may not have (Tarefa and Permissoes: luany/pt 1.3).
     */
    public static function writes(string $base, string $class): bool
    {
        return self::mode($base)['code'] && is_file("{$base}/vendor/luany/pt/src/{$class}.php");
    }

    /** @param array<string, string> $values */
    public static function stub(string $name, array $values): string
    {
        $code = (string) file_get_contents(dirname(__DIR__, 2) . "/stubs/pt/{$name}.stub");
        foreach ($values as $key => $value) {
            $code = str_replace('{{' . $key . '}}', $value, $code);
        }

        return $code;
    }

    public static function hasPackage(string $base): bool
    {
        if (is_dir($base . '/vendor/luany/pt')) {
            return true;
        }
        $composer = json_decode((string) @file_get_contents($base . '/composer.json'), true);

        return is_array($composer) && isset($composer['require']['luany/pt']);
    }

    /** $table->string('nome')->nullable() → $t->texto('nome')->anulavel() */
    public static function schemaColumns(string $code): string
    {
        $code = str_replace('$table->', '$t->', $code);
        $code = (string) preg_replace_callback('/\$t->(\w+)\(/', fn (array $m): string => '$t->' . ([
            'string' => 'texto', 'text' => 'textoLongo', 'integer' => 'inteiro', 'boolean' => 'booleano',
            'date' => 'data', 'dateTime' => 'dataHora', 'foreignId' => 'chaveEstrangeira',
        ][$m[1]] ?? $m[1]) . '(', $code);

        return strtr($code, [
            '->nullable()'  => '->anulavel()',
            '->default('    => '->padrao(',
            '->unique()'    => '->unico()',
            '->constrained(' => '->restrita(',
        ]);
    }

    /** 'required', 'string', 'max:255' → 'obrigatorio', 'texto', 'max:255' */
    public static function rules(string $code): string
    {
        $code = (string) preg_replace_callback("/'(required|nullable|string|integer|numeric|boolean|date)'/", fn (array $m): string => "'" . [
            'required' => 'obrigatorio', 'nullable' => 'opcional', 'string' => 'texto', 'integer' => 'inteiro',
            'numeric' => 'numerico', 'boolean' => 'booleano', 'date' => 'data',
        ][$m[1]] . "'", $code);

        return strtr($code, ["'unique:" => "'unico:", "'exists:" => "'existe:"]);
    }

    /** Model properties and relations of luany/pt's Modelo. */
    public static function model(string $code): string
    {
        return strtr($code, [
            'protected array $casts' => 'protected array $conversoes',
            '$this->belongsTo('      => '$this->pertenceA(',
        ]);
    }

    /** Helpers of the generated forms → luany/pt names (only with luany/pt installed). */
    public static function viewHelpers(string $code): string
    {
        return strtr($code, ["session('errors'" => "sessao('errors'", "{{ old('" => "{{ valorAnterior('", "{{ old(" => "{{ valorAnterior("]);
    }

    /** Texts of the generated form and detail fields. */
    public static function viewFields(string $code): string
    {
        return strtr($code, [
            'placeholder="Enter '             => 'placeholder="Indique ',
            "? 'Yes' : 'No'"                  => "? 'Sim' : 'Não'",
            '{{-- Add form fields here --}}'  => '{{-- Acrescente aqui os campos --}}',
            '{{-- Add fields here --}}'       => '{{-- Acrescente aqui os campos --}}',
        ]);
    }

    /**
     * English LTE directives → their Portuguese names (luany/lte's table);
     * directives without an alias (@style, @push, @csrf…) are kept.
     */
    public static function directives(string $lte): string
    {
        if (!class_exists(\Luany\Lte\Aliases::class)) {
            return $lte;
        }
        $aliases = \Luany\Lte\Aliases::for('pt');

        return (string) preg_replace_callback(
            '/(?<![\w@])@([a-z]+)\b/',
            fn (array $m): string => '@' . $aliases->canonical($m[1]),
            $lte
        );
    }
}
