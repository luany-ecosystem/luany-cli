<?php

namespace LuanyCli\Tests\Commands;

use LuanyCli\Commands\MakeFeatureCommand;
use LuanyCli\Env;
use PHPUnit\Framework\TestCase;

class MakeFeatureCommandTest extends TestCase
{
    private string $baseDir;

    protected function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/luany_feature_test_' . uniqid();
        mkdir($this->baseDir . '/app/Controllers', 0755, true);
        mkdir($this->baseDir . '/app/Models',      0755, true);
        mkdir($this->baseDir . '/database/migrations', 0755, true);
        mkdir($this->baseDir . '/views/layouts',   0755, true);
        mkdir($this->baseDir . '/routes',           0755, true);

        file_put_contents($this->baseDir . '/views/layouts/main.lte', '');
        // routes/ directory is created by make:feature automatically
        // No need to pre-create routes/http.php — each feature gets its own routes file

        Env::setBasePath($this->baseDir);
    }

    protected function tearDown(): void
    {
        Env::reset();
        $this->removeDir($this->baseDir);
    }

    // -- Helpers ---------------------------------------------------------------

    /**
     * Returns a testable command with predefined fields,
     * bypassing STDIN interaction.
     *
     * @param array<array{name: string, type: string}> $fields
     */
    private function makeCommand(array $fields = []): MakeFeatureCommand
    {
        return new class($fields) extends MakeFeatureCommand {
            protected function console(): \LuanyCli\Support\Console { return new \LuanyCli\Support\Console(fopen('php://memory', 'r'), false); }
            public function __construct(private array $testFields) {}
            protected function collectFields(): array { return $this->testFields; }
        };
    }

    // -- Metadata --------------------------------------------------------------

    public function test_name_is_make_feature(): void
    {
        $this->assertSame('make:feature', (new class([]) extends MakeFeatureCommand {
            protected function console(): \LuanyCli\Support\Console { return new \LuanyCli\Support\Console(fopen('php://memory', 'r'), false); }
            protected function collectFields(): array { return []; }
        })->name());
    }

    public function test_requires_project_returns_true(): void
    {
        $this->assertTrue($this->makeCommand()->requiresProject());
    }

    public function test_description_is_not_empty(): void
    {
        $this->assertNotEmpty($this->makeCommand()->description());
    }

    // -- File generation without fields ----------------------------------------

    public function test_generates_model_without_fields(): void
    {
        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        $path = $this->baseDir . '/app/Models/Post.php';
        $this->assertFileExists($path);
        $this->assertStringContainsString('class Post extends Model', file_get_contents($path));
        $this->assertStringContainsString("protected string \$table = 'posts'", file_get_contents($path));
    }

    public function test_generates_controller_without_fields(): void
    {
        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        $path = $this->baseDir . '/app/Controllers/PostController.php';
        $this->assertFileExists($path);
        $this->assertStringContainsString('class PostController', file_get_contents($path));
        $this->assertStringContainsString("view('pages.posts.index'", file_get_contents($path));
    }

    public function test_generates_migration_without_fields(): void
    {
        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        $files = glob($this->baseDir . '/database/migrations/*_create_posts_table.php');
        $this->assertCount(1, $files);
        $this->assertStringContainsString('return new class extends Migration', file_get_contents($files[0]));
        $this->assertStringContainsString("create('posts', function (Blueprint \$table)", file_get_contents($files[0]));
    }

    public function test_generates_views_without_fields(): void
    {
        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        $this->assertFileExists($this->baseDir . '/views/pages/posts/index.lte');
        $this->assertFileExists($this->baseDir . '/views/pages/posts/show.lte');
        $this->assertFileExists($this->baseDir . '/views/pages/posts/create.lte');
    }

    public function test_views_use_detected_layout(): void
    {
        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        $index = file_get_contents($this->baseDir . '/views/pages/posts/index.lte');
        $this->assertStringContainsString("@extends('layouts.main')", $index);
    }

    public function test_creates_routes_file(): void
    {
        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        // Each feature generates its own routes file
        $routesFile = $this->baseDir . '/routes/posts.php';
        $this->assertFileExists($routesFile);

        $routes = file_get_contents($routesFile);
        $this->assertStringContainsString("Route::resource('posts'", $routes);
        $this->assertStringContainsString('PostController::class', $routes);
        $this->assertStringContainsString('use App\Controllers\PostController;', $routes);
    }

    // -- File generation with fields -------------------------------------------

    public function test_generates_model_with_fillable_fields(): void
    {
        $fields = [
            ['name' => 'title',     'type' => 'string'],
            ['name' => 'body',      'type' => 'text'],
            ['name' => 'published', 'type' => 'boolean'],
        ];

        ob_start();
        $this->makeCommand($fields)->handle(['Post']);
        ob_end_clean();

        $model = file_get_contents($this->baseDir . '/app/Models/Post.php');
        $this->assertStringContainsString("'title'",     $model);
        $this->assertStringContainsString("'body'",      $model);
        $this->assertStringContainsString("'published'", $model);
    }

    public function test_generates_model_with_casts(): void
    {
        $fields = [
            ['name' => 'published', 'type' => 'boolean'],
            ['name' => 'score',     'type' => 'integer'],
        ];

        ob_start();
        $this->makeCommand($fields)->handle(['Post']);
        ob_end_clean();

        $model = file_get_contents($this->baseDir . '/app/Models/Post.php');
        $this->assertStringContainsString('protected array $casts', $model);
        $this->assertStringContainsString("'published' => 'bool'", $model);
        $this->assertStringContainsString("'score' => 'int'",      $model);
    }

    public function test_generates_migration_with_columns(): void
    {
        $fields = [
            ['name' => 'title', 'type' => 'string'],
            ['name' => 'body',  'type' => 'text'],
        ];

        ob_start();
        $this->makeCommand($fields)->handle(['Post']);
        ob_end_clean();

        $files     = glob($this->baseDir . '/database/migrations/*_create_posts_table.php');
        $migration = file_get_contents($files[0]);
        $this->assertStringContainsString("\$table->string('title');", $migration);
        $this->assertStringContainsString("\$table->text('body');",    $migration);
    }

    public function test_create_view_has_form_fields(): void
    {
        $fields = [
            ['name' => 'title', 'type' => 'string'],
            ['name' => 'body',  'type' => 'text'],
        ];

        ob_start();
        $this->makeCommand($fields)->handle(['Post']);
        ob_end_clean();

        $create = file_get_contents($this->baseDir . '/views/pages/posts/create.lte');
        $this->assertStringContainsString('@csrf',                       $create);
        $this->assertStringContainsString('name="title"',                $create);
        $this->assertStringContainsString('<textarea name="body"',       $create);
    }

    public function test_create_view_has_checkbox_for_boolean_field(): void
    {
        $fields = [['name' => 'published', 'type' => 'boolean']];

        ob_start();
        $this->makeCommand($fields)->handle(['Post']);
        ob_end_clean();

        $create = file_get_contents($this->baseDir . '/views/pages/posts/create.lte');
        $this->assertStringContainsString('type="checkbox"', $create);
        $this->assertStringContainsString('name="published"', $create);
    }

    public function test_show_view_has_field_values(): void
    {
        $fields = [['name' => 'title', 'type' => 'string']];

        ob_start();
        $this->makeCommand($fields)->handle(['Post']);
        ob_end_clean();

        $show = file_get_contents($this->baseDir . '/views/pages/posts/show.lte');
        $this->assertStringContainsString('$post->title', $show);
    }

    public function test_index_view_has_table_headers(): void
    {
        $fields = [
            ['name' => 'title',  'type' => 'string'],
            ['name' => 'body',   'type' => 'text'],
        ];

        ob_start();
        $this->makeCommand($fields)->handle(['Post']);
        ob_end_clean();

        $index = file_get_contents($this->baseDir . '/views/pages/posts/index.lte');
        $this->assertStringContainsString('<th>Title</th>', $index);
        $this->assertStringContainsString('<th>Body</th>',  $index);
    }

    // -- Idempotency -----------------------------------------------------------

    public function test_does_not_duplicate_routes_on_second_run(): void
    {
        ob_start();
        $this->makeCommand()->handle(['Post']);
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        // The dedicated routes file is not overwritten on second run
        $routesFile = $this->baseDir . '/routes/posts.php';
        $this->assertFileExists($routesFile);
        $routes = file_get_contents($routesFile);
        $this->assertSame(1, substr_count($routes, "Route::resource('posts'"));
    }

    public function test_skips_existing_model_without_overwriting(): void
    {
        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        $path          = $this->baseDir . '/app/Models/Post.php';
        $originalTime  = filemtime($path);
        sleep(1);

        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        $this->assertSame($originalTime, filemtime($path));
    }

    // -- Helpers ---------------------------------------------------------------

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }

    public function test_generates_edit_view(): void
    {
        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        $this->assertFileExists($this->baseDir . '/views/pages/posts/edit.lte');
    }

    public function test_edit_view_has_prefilled_values(): void
    {
        $fields = [['name' => 'title', 'type' => 'string']];

        ob_start();
        $this->makeCommand($fields)->handle(['Post']);
        ob_end_clean();

        $edit = file_get_contents($this->baseDir . '/views/pages/posts/edit.lte');
        $this->assertStringContainsString('$post->title', $edit);
        $this->assertStringContainsString("@method('PUT')", $edit);
    }

    public function test_controller_has_edit_update_destroy(): void
    {
        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        $controller = file_get_contents($this->baseDir . '/app/Controllers/PostController.php');
        $this->assertStringContainsString('public function edit', $controller);
        $this->assertStringContainsString('public function update', $controller);
        $this->assertStringContainsString('public function destroy', $controller);
    }

    public function test_inline_fields_skips_interactive(): void
    {
        $command = new class extends MakeFeatureCommand {
            protected function console(): \LuanyCli\Support\Console { return new \LuanyCli\Support\Console(fopen('php://memory', 'r'), false); }
            protected function collectFields(): array {
                throw new \RuntimeException('Should not be called');
            }
        };

        ob_start();
        $command->handle(['Post', 'title:string', 'price:decimal']);
        ob_end_clean();

        $model = file_get_contents($this->baseDir . '/app/Models/Post.php');
        $this->assertStringContainsString("'title'", $model);
        $this->assertStringContainsString("'price'", $model);
    }

    public function test_gitkeep_removed_when_model_generated(): void
    {
        file_put_contents($this->baseDir . '/app/Models/.gitkeep', '');

        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        $this->assertFileDoesNotExist($this->baseDir . '/app/Models/.gitkeep');
    }

    // -- Name validation (#1) --------------------------------------------------

    /** Snapshot of every file under the temp project (relative paths). */
    private function projectFiles(): array
    {
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->baseDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $files[] = substr($file->getPathname(), strlen($this->baseDir));
        }
        sort($files);
        return $files;
    }

    private function assertRejected(array $args, string $messagePattern): void
    {
        $before  = $this->projectFiles();
        $command = new class extends MakeFeatureCommand {
            protected function console(): \LuanyCli\Support\Console { return new \LuanyCli\Support\Console(fopen('php://memory', 'r'), false); }
            protected function collectFields(): array {
                throw new \RuntimeException('Should not be called');
            }
        };

        ob_start();
        try {
            $command->handle($args);
            $this->fail('Expected InvalidNameException');
        } catch (\LuanyCli\Support\InvalidNameException $e) {
            $this->assertMatchesRegularExpression($messagePattern, $e->getMessage());
        } finally {
            ob_end_clean();
        }

        $this->assertSame($before, $this->projectFiles(), 'No file may be written when validation fails');
    }

    public function test_rejects_php_injection_in_inline_field_name(): void
    {
        $this->assertRejected(['Post', "x'];system('id');//:string"], '/Invalid field name/');
    }

    public function test_rejects_sql_injection_in_inline_field_name(): void
    {
        $this->assertRejected(['Post', 'x` TEXT); DROP TABLE users; --:string'], '/Invalid field name/');
    }

    public function test_rejects_unknown_inline_field_type(): void
    {
        $this->assertRejected(['Post', 'title:varchar'], '/Unknown field type \[varchar\]/');
    }

    public function test_rejects_inline_field_without_type(): void
    {
        $this->assertRejected(['Post', 'title'], '/expected name:type/');
    }

    public function test_rejects_duplicate_inline_fields(): void
    {
        $this->assertRejected(['Post', 'title:string', 'title:text'], '/Duplicate field name/');
    }

    public function test_rejects_reserved_inline_field(): void
    {
        $this->assertRejected(['Post', 'id:integer'], '/reserved/');
    }

    public function test_rejects_path_traversal_in_feature_name(): void
    {
        $this->assertRejected(['../../x'], '/Invalid feature name/');
    }

    public function test_rejects_invalid_feature_name(): void
    {
        $this->assertRejected(['Foo Bar'], '/Invalid feature name/');
    }

    public function test_kebab_case_feature_name_is_converted(): void
    {
        ob_start();
        $this->makeCommand()->handle(['blog-post']);
        ob_end_clean();

        $this->assertFileExists($this->baseDir . '/app/Models/BlogPost.php');
        $this->assertFileExists($this->baseDir . '/app/Controllers/BlogPostController.php');
    }

    public function test_fields_from_interactive_source_are_validated(): void
    {
        $this->expectException(\LuanyCli\Support\InvalidNameException::class);

        ob_start();
        try {
            $this->makeCommand([['name' => "x'", 'type' => 'string']])->handle(['Post']);
        } finally {
            ob_end_clean();
        }
    }

    // -- Duplicate migration (#2) ----------------------------------------------

    public function test_does_not_create_second_migration_on_rerun(): void
    {
        ob_start();
        $this->makeCommand()->handle(['Post']);
        sleep(1); // a second run would otherwise use a different timestamp
        $this->makeCommand()->handle(['Post']);
        $output = (string) ob_get_clean();

        $files = glob($this->baseDir . '/database/migrations/*_create_posts_table.php');
        $this->assertCount(1, $files);
        $this->assertStringContainsString('Migration already exists', $output);
    }

    public function test_skips_migration_created_by_make_migration(): void
    {
        $existing = $this->baseDir . '/database/migrations/2020_01_01_000000_create_posts_table.php';
        file_put_contents($existing, '<?php // existing');

        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        $this->assertSame([$existing], glob($this->baseDir . '/database/migrations/*.php'));
        $this->assertSame('<?php // existing', file_get_contents($existing));
    }

    public function test_unrelated_migration_does_not_block_generation(): void
    {
        file_put_contents($this->baseDir . '/database/migrations/2020_01_01_000000_create_blog_posts_table.php', '<?php');

        ob_start();
        $this->makeCommand()->handle(['Post']);
        ob_end_clean();

        $this->assertCount(1, glob($this->baseDir . '/database/migrations/*_create_posts_table.php') ?: []);
        $this->assertCount(2, glob($this->baseDir . '/database/migrations/*.php') ?: []);
    }

    // -- ORM-aware generation ---------------------------------------------------

    private function generate(array $args): void
    {
        $command = new class extends MakeFeatureCommand {
            protected function console(): \LuanyCli\Support\Console { return new \LuanyCli\Support\Console(fopen('php://memory', 'r'), false); }
            protected function collectFields(): array { return []; }
        };
        ob_start();
        try {
            $command->handle($args);
        } finally {
            ob_end_clean();
        }
    }

    private function assertValidPhp(string $file): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
    }

    public function test_generated_php_is_valid_for_every_field_type(): void
    {
        $this->generate([
            'Product', 'name:string', 'body:text', 'qty:integer', 'price:decimal', 'active:boolean',
            'contact:email', 'released_on:date', 'published_at:datetime', 'category_id:foreign',
        ]);

        $this->assertValidPhp($this->baseDir . '/app/Models/Product.php');
        $this->assertValidPhp($this->baseDir . '/app/Controllers/ProductController.php');
        foreach (glob($this->baseDir . '/database/migrations/*.php') as $migration) {
            $this->assertValidPhp($migration);
        }
    }

    public function test_deleting_a_record_that_is_still_in_use_goes_back_with_a_message(): void
    {
        $this->generate(['Category', 'name:string']);
        $script = $this->baseDir . '/delete.php';
        file_put_contents($script, '<?php
            namespace App\Controllers { class Controller {} }
            namespace {
                require ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ';
                require __DIR__ . "/app/Models/Category.php";
                require __DIR__ . "/app/Controllers/CategoryController.php";
                $app = new Luany\Framework\Application(__DIR__);
                $app->instance("session", new Luany\Framework\Testing\ArraySession());
                $_SESSION = [];
                $db = Luany\Database\Connection::make(["driver" => "sqlite", "database" => ":memory:"]);
                Luany\Database\Model::setConnection($db);
                $db->getPdo()->exec("CREATE TABLE categories (id INTEGER PRIMARY KEY, name TEXT);
                    CREATE TABLE products (id INTEGER PRIMARY KEY, category_id INTEGER REFERENCES categories (id));
                    INSERT INTO categories VALUES (1, \'used\'), (2, \'free\');
                    INSERT INTO products VALUES (1, 1)");
                foreach ([1, 2] as $id) {
                    $response = (new App\Controllers\CategoryController())->destroy(new Luany\Core\Http\Request("DELETE", "/categories/{$id}"), $id);
                    $flash = get_flash();
                    echo $response->getStatusCode(), " ", $response->getHeaders()["Location"], " ", $flash["type"], ": ", $flash["message"], "\n";
                }
                echo implode(",", $db->getPdo()->query("SELECT name FROM categories")->fetchAll(PDO::FETCH_COLUMN)), "\n";
                $db->getPdo()->exec("DROP TABLE products; CREATE TRIGGER t BEFORE DELETE ON categories BEGIN SELECT no_such_function(); END");
                try {
                    (new App\Controllers\CategoryController())->destroy(new Luany\Core\Http\Request("DELETE", "/categories/1"), 1);
                } catch (PDOException) {
                    echo "other errors are not hidden\n";
                }
            }');
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $out);

        $this->assertSame([
            '302 /categories error: Category cannot be deleted: other records still use it.',
            '302 /categories success: Category deleted successfully.',
            'used',
            'other errors are not hidden',
        ], $out);
    }

    public function test_model_gets_timestamps_casts_and_belongs_to(): void
    {
        $this->generate(['Product', 'price:decimal', 'published_at:datetime', 'category_id:foreign']);

        $model = file_get_contents($this->baseDir . '/app/Models/Product.php');
        $this->assertStringContainsString('protected bool $timestamps = true;', $model);
        $this->assertStringContainsString("'price' => 'decimal:2'", $model);
        $this->assertStringContainsString("'published_at' => 'datetime'", $model);
        $this->assertStringContainsString("'category_id' => 'int'", $model);
        $this->assertStringContainsString('use Luany\\Database\\Relations\\BelongsTo;', $model);
        $this->assertStringContainsString('public function category(): BelongsTo', $model);
        $this->assertStringContainsString("return \$this->belongsTo(Category::class, 'category_id');", $model);
    }

    public function test_migration_uses_schema_builder_for_unique_email_and_foreign_key(): void
    {
        $this->generate(['Order', 'contact:email', 'category_id:foreign']);

        $migration = file_get_contents(glob($this->baseDir . '/database/migrations/*.php')[0]);
        $this->assertStringContainsString("\$table->string('contact', 150)->unique();", $migration);
        $this->assertStringContainsString("\$table->foreignId('category_id')->constrained('categories');", $migration);
    }

    public function test_controller_rules_unique_ignores_current_record_and_exists_for_foreign(): void
    {
        $this->generate(['Order', 'contact:email', 'category_id:foreign']);

        $controller = file_get_contents($this->baseDir . '/app/Controllers/OrderController.php');
        $this->assertStringContainsString("'unique:orders,contact']", $controller);
        $this->assertStringContainsString("'unique:orders,contact,' . \$id]", $controller);
        $this->assertStringContainsString("'exists:categories,id'", $controller);
        $this->assertStringContainsString('$order->update($validated);', $controller);
    }

    public function test_views_format_dates_and_booleans(): void
    {
        $this->generate(['Event', 'starts_at:datetime', 'day:date', 'public:boolean']);

        $show = file_get_contents($this->baseDir . '/views/pages/events/show.lte');
        $this->assertStringContainsString("{{ \$event->starts_at?->format('Y-m-d H:i') }}", $show);
        $this->assertStringContainsString("{{ \$event->day?->format('Y-m-d') }}", $show);
        $this->assertStringContainsString("{{ \$event->public ? 'Yes' : 'No' }}", $show);

        $edit = file_get_contents($this->baseDir . '/views/pages/events/edit.lte');
        $this->assertStringContainsString("value=\"{{ old('starts_at', \$event->starts_at?->format('Y-m-d\\TH:i')) }}\"", $edit);
        $this->assertStringContainsString('type="datetime-local"', $edit);
    }

    public function test_forms_show_validation_errors_and_keep_what_was_typed(): void
    {
        $this->generate(['Post', 'title:string', 'body:text', 'published:boolean']);

        foreach (['create', 'edit'] as $view) {
            $lte = (string) file_get_contents($this->baseDir . "/views/pages/posts/{$view}.lte");
            $this->assertStringContainsString("@php(\$errors = session('errors', []))", $lte, $view);
            $this->assertStringContainsString("@if(!empty(\$errors['title']))", $lte, $view);
            $this->assertStringContainsString("<p class=\"form-error\">{{ \$errors['body'][0] }}</p>", $lte, $view);
            $this->assertStringContainsString('.form-error {', $lte, $view);
        }

        $create = (string) file_get_contents($this->baseDir . '/views/pages/posts/create.lte');
        $this->assertStringContainsString("value=\"{{ old('title') }}\"", $create);
        $this->assertStringContainsString("{{ old('body') }}</textarea>", $create);
        $this->assertStringContainsString("{{ old('published') ? 'checked' : '' }}", $create);

        $edit = (string) file_get_contents($this->baseDir . '/views/pages/posts/edit.lte');
        $this->assertStringContainsString("value=\"{{ old('title', \$post->title) }}\"", $edit);
    }

    public function test_foreign_field_must_end_in_id(): void
    {
        $this->expectException(\LuanyCli\Support\InvalidNameException::class);
        $this->generate(['Order', 'category:foreign']);
    }

    public function test_pluralize_referenced_tables(): void
    {
        $this->assertSame('categories', \LuanyCli\Support\FieldParser::referencedTable('category_id'));
        $this->assertSame('users', \LuanyCli\Support\FieldParser::referencedTable('user_id'));
        $this->assertSame('addresses', \LuanyCli\Support\FieldParser::referencedTable('address_id'));
        $this->assertSame('keys', \LuanyCli\Support\FieldParser::referencedTable('key_id'));
    }

    // -- Interactive mode --------------------------------------------------------

    private function interactive(string $input): MakeFeatureCommand
    {
        return new class ($input) extends MakeFeatureCommand {
            /** @var resource|null */
            private $stream = null;
            public function __construct(private string $input) {}
            protected function console(): \LuanyCli\Support\Console
            {
                if ($this->stream === null) {
                    $this->stream = fopen('php://memory', 'r+');
                    fwrite($this->stream, $this->input);
                    rewind($this->stream);
                }
                return new \LuanyCli\Support\Console($this->stream, false);
            }
        };
    }

    public function test_interactive_fields_types_by_number_shortcuts_and_optional(): void
    {
        // Add fields? (Enter = yes) | title → type menu "1" (string) | price:decimal | bio:text? |
        // bad name → error, retry | category_id (type defaults to foreign) | finish | confirm
        $input = "\ntitle\n1\nprice:decimal\nbio:text?\n1bad\ncategory_id\n\n\n\n";

        ob_start();
        try {
            $this->interactive($input)->handle(['Product']);
        } finally {
            $out = ob_get_clean();
        }

        $this->assertStringContainsString('optional', $out);
        $migration = file_get_contents(glob($this->baseDir . '/database/migrations/*_create_products_table.php')[0]);
        $this->assertStringContainsString("\$table->string('title');", $migration);
        $this->assertStringContainsString("\$table->decimal('price', 10, 2)->default(0);", $migration);
        $this->assertStringContainsString("\$table->text('bio')->nullable();", $migration);
        $this->assertStringContainsString("\$table->foreignId('category_id')->constrained('categories');", $migration);
    }

    public function test_interactive_summary_can_abort(): void
    {
        ob_start();
        try {
            $this->interactive("y\ntitle:string\n\nn\n")->handle(['Note']);
        } finally {
            $out = ob_get_clean();
        }

        $this->assertStringContainsString('Aborted', $out);
        $this->assertFileDoesNotExist($this->baseDir . '/app/Models/Note.php');
    }

    public function test_inline_optional_field(): void
    {
        $this->generate(['Profile', 'bio:text?', 'age:integer?']);

        $controller = file_get_contents($this->baseDir . '/app/Controllers/ProfileController.php');
        $this->assertStringContainsString("'bio' => ['nullable', 'string']", $controller);
        $this->assertStringContainsString("'age' => ['nullable', 'integer']", $controller);
    }
    public function test_multi_word_feature_uses_snake_table_and_kebab_slug(): void
    {
        $this->generate(['BlogPost', 'title:string']);

        $model = file_get_contents($this->baseDir . '/app/Models/BlogPost.php');
        $this->assertStringContainsString("protected string \$table = 'blog_posts';", $model);

        $migrations = glob($this->baseDir . '/database/migrations/*_create_blog_posts_table.php');
        $this->assertCount(1, $migrations);
        $this->assertStringContainsString("create('blog_posts'", file_get_contents($migrations[0]));

        $routes = file_get_contents($this->baseDir . '/routes/blog-posts.php');
        $this->assertStringContainsString("Route::resource('blog-posts', BlogPostController::class);", $routes);

        $controller = file_get_contents($this->baseDir . '/app/Controllers/BlogPostController.php');
        $this->assertStringContainsString("view('pages.blog-posts.index'", $controller);
        $this->assertStringContainsString("redirect('/blog-posts')", $controller);

        foreach (['index', 'show', 'create', 'edit'] as $view) {
            $this->assertFileExists($this->baseDir . "/views/pages/blog-posts/{$view}.lte");
        }
        $this->assertStringContainsString('action="/blog-posts"', file_get_contents($this->baseDir . '/views/pages/blog-posts/create.lte'));
    }

    public function test_single_word_feature_names_are_unchanged(): void
    {
        $this->generate(['Category', 'name:string']);

        $this->assertFileExists($this->baseDir . '/routes/categories.php');
        $this->assertStringContainsString("'categories'", file_get_contents($this->baseDir . '/app/Models/Category.php'));
    }

}
