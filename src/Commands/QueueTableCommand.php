<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Env;
use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Support\MigrationFinder;

class QueueTableCommand extends BaseCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'queue:table';
    }

    public function description(): string
    {
        return 'Create the migration of the tables of the queue';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        self::rejectUnknownOptions($args);
        $dir = Env::basePath() . '/database/migrations';
        if (MigrationFinder::find($dir, 'create_jobs_table') !== null) {
            throw new CommandError('LUANY-QUEUE-015');
        }
        $file = MigrationFinder::nextTimestamp($dir) . '_create_jobs_table.php';
        Output::current()->createFile("database/migrations/{$file}", <<<'PHP'
<?php

use Luany\Database\Migration\Migration;
use Luany\Framework\Queue\DatabaseQueue;

/** The jobs waiting (jobs) and those that failed (failed_jobs). */
return new class extends Migration
{
    public function up(\PDO $pdo): void
    {
        DatabaseQueue::createTables($pdo);
    }

    public function down(\PDO $pdo): void
    {
        DatabaseQueue::dropTables($pdo);
    }
};

PHP, 'migration', $file);
    }
}
