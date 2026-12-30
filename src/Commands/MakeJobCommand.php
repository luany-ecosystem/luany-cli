<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Env;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Support\Portuguese;

class MakeJobCommand extends BaseCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'make:job';
    }

    public function description(): string
    {
        return 'Scaffold a job for the queue';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $name = $args[0] ?? throw CommandError::usage('make:job <Name>', 'make:job SendInvoice');
        ['subPath' => $subPath, 'className' => $className] = $this->normalizeClassPath($name, '');

        $namespace = 'App\\Jobs' . ($subPath ? '\\' . str_replace('/', '\\', $subPath) : '');
        $relative  = 'app/Jobs/' . ($subPath ? $subPath . '/' : '') . "{$className}.php";
        if (Portuguese::writes(Env::basePath(), 'Tarefa')) {
            Output::current()->createFile($relative, Portuguese::stub('job', ['namespace' => $namespace, 'class' => $className]), 'job', $className);
            return;
        }

        Output::current()->createFile($relative, <<<PHP
<?php

namespace {$namespace};

use Luany\\Framework\\Queue\\Job;

/** dispatch(new {$className}()) leaves it to a worker: luany queue:work. */
class {$className} extends Job
{
    public int \$tries = 3;
    public int \$timeout = 60;

    public function __construct()
    {
        // What it needs to know: ids, text, models. They are stored with the job.
    }

    /** Services are injected here. It may run more than once: repeating it must do no harm. */
    public function handle(): void
    {
        //
    }
}

PHP, 'job', $className);
    }
}
