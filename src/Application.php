<?php

namespace LuanyCli;

use LuanyCli\Commands\AboutCommand;
use LuanyCli\Commands\CacheClearCommand;
use LuanyCli\Commands\ViewCheckCommand;
use LuanyCli\Commands\DevCommand;
use LuanyCli\Commands\DoctorCommand;
use LuanyCli\Commands\KeyGenerateCommand;
use LuanyCli\Commands\ListCommand;
use LuanyCli\Commands\MakeControllerCommand;
use LuanyCli\Commands\MakeFeatureCommand;
use LuanyCli\Commands\MakeMiddlewareCommand;
use LuanyCli\Commands\MakeMigrationCommand;
use LuanyCli\Commands\MakeModelCommand;
use LuanyCli\Commands\MakePolicyCommand;
use LuanyCli\Commands\MakeProviderCommand;
use LuanyCli\Commands\MakeRequestCommand;
use LuanyCli\Commands\MakeTestCommand;
use LuanyCli\Commands\MakeViewCommand;
use LuanyCli\Commands\MigrateCommand;
use LuanyCli\Commands\MigrateFreshCommand;
use LuanyCli\Commands\MigrateRollbackCommand;
use LuanyCli\Commands\MigrateStatusCommand;
use LuanyCli\Commands\NewCommand;
use LuanyCli\Commands\OptimizeClearCommand;
use LuanyCli\Commands\OptimizeCommand;
use LuanyCli\Commands\RouteCacheCommand;
use LuanyCli\Commands\RouteClearCommand;
use LuanyCli\Commands\Env\EnvDecryptCommand;
use LuanyCli\Commands\Env\EnvEditCommand;
use LuanyCli\Commands\Env\EnvEncryptCommand;
use LuanyCli\Commands\Env\EnvSetCommand;
use LuanyCli\Commands\RouteListCommand;
use LuanyCli\Commands\SelfUpdateCommand;
use LuanyCli\Commands\DbSeedCommand;
use LuanyCli\Commands\MakeSeederCommand;
use LuanyCli\Commands\ServeCommand;
use LuanyCli\Output\CommandError;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Support\ProjectFinder;
use LuanyCli\Support\Portuguese;
use LuanyCli\Support\ProjectSettings;
use LuanyCli\Support\Text;

class Application
{
    /** @param array<int, string> $argv */
    public static function run(array $argv): void
    {
        $registry = new CommandRegistry();

        self::registerCommands($registry);

        $commandName = $argv[1] ?? null;
        $args        = array_slice($argv, 2);

        // Global flags: --json (luany.cli/1 envelope) and --dry-run (plan only).
        $json   = in_array('--json', $args, true);
        $dryRun = in_array('--dry-run', $args, true);
        $args   = array_values(array_filter($args, fn (string $a): bool => $a !== '--json' && $a !== '--dry-run'));

        if (in_array($commandName, ['--version', '-V'], true)) {
            echo 'luany/cli ' . WelcomeMessage::resolveVersion() . "\n";
            exit(0);
        }

        $language = self::language($commandName);
        if (!$commandName || $commandName === '--help' || $commandName === '-h') {
            Output::begin(new Output(language: $language));
            WelcomeMessage::print();
            $registry->get('list')->handle([]);
            exit(0);
        }

        // luany help make:model = luany make:model --help
        if (in_array($commandName, ['help', 'ajuda'], true)) {
            $commandName = $args[0] ?? 'list';
            $args        = isset($args[0]) ? ['--help'] : [];
        }

        $command = $registry->get($commandName);
        $output  = Output::begin(new Output(
            command:  $command?->name() ?? $commandName,
            json:     $json,
            dryRun:   $dryRun,
            language: $language,
        ));

        if (!$command) {
            $near = $registry->nearest($commandName);
            self::finish(
                $output,
                new CommandError('LUANY-CLI-004', ['command' => $commandName], $near === null ? null : Text::t('Did you mean: {command}', ['command' => "luany {$near}"])),
                $near !== null ? null : static fn () => $registry->get('list')?->handle([]),
            );
        }

        // A command that does not report through Output yet must never run
        // for real when a dry run (or machine-readable output) was asked for.
        if (($json || $dryRun) && !$command instanceof StructuredCommand) {
            self::finish($output, new CommandError($json ? 'LUANY-CLI-002' : 'LUANY-CLI-003', ['command' => $command->name()]));
        }

        // `luany <command> --help` explains the command and never runs it:
        // `migrate:fresh --help` must not drop the database.
        if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
            echo method_exists($command, 'help')
                ? $command->help()
                : "\n  " . $output->text->commands("luany {$command->name()}") . "\n\n  " . $output->text->describe($command) . "\n\n";
            exit(0);
        }

        if ($command->requiresProject()) {
            self::assertInsideLuanyProject();
        }

        if ($json) {
            ob_start(); // stray echo must not break the envelope
        }

        try {
            $command->handle($args);
            self::finish($output, null);
        } catch (CommandError $e) {
            self::finish($output, $e);
        } catch (\InvalidArgumentException $e) {
            // InvalidNameException and other user-input validation errors.
            self::finish($output, new CommandError('LUANY-CLI-001', ['message' => $e->getMessage()]));
        }
    }

    /**
     * Print the result (the error line, or the JSON envelope) and exit.
     */
    private static function finish(Output $output, ?CommandError $error, ?\Closure $afterError = null): never
    {
        if ($output->json) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            echo json_encode($output->envelope(self::version(), $error), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
            exit($error === null ? 0 : $error->exitCode);
        }

        if ($error !== null) {
            fwrite(STDERR, "\n  \033[31m✗\033[0m  " . $output->text->text($error->messageCode, $error->params) . "\n");
            if ($error->hint !== null) {
                fwrite(STDERR, "     \033[2m" . $output->text->commands($error->hint) . "\033[0m\n");
            }
            fwrite(STDERR, "\n");
            if ($afterError !== null) {
                $afterError();
            }
            exit($error->exitCode);
        }

        exit(0);
    }

    /**
     * The project's LUANY_DEV_LANGUAGE. Outside a project nothing says it:
     * Portuguese when the command (luany novo) or the system is.
     */
    private static function language(?string $command): string
    {
        $base = BASE_DIR; // @phpstan-ignore constant.notFound
        if (ProjectFinder::isLuanyProject($base) || (string) getenv('LUANY_DEV_LANGUAGE') !== '') {
            return ProjectSettings::devLanguage($base);
        }
        $locale = (string) (getenv('LC_ALL') ?: getenv('LC_MESSAGES') ?: getenv('LANG'));

        return $command === 'ajuda' || isset(Portuguese::COMMANDS[$command ?? '']) || str_starts_with(strtolower($locale), 'pt') ? 'pt' : 'en';
    }

    public static function version(): string
    {
        if (class_exists(\Composer\InstalledVersions::class) && \Composer\InstalledVersions::isInstalled('luany/cli')) {
            return (string) \Composer\InstalledVersions::getPrettyVersion('luany/cli');
        }

        return 'dev';
    }

    /**
     * Abort with a clear, educative message if the command requires
     * a Luany project but the current directory is not one.
     */
    private static function assertInsideLuanyProject(): void
    {
        $base = BASE_DIR; // @phpstan-ignore constant.notFound

        if (!ProjectFinder::isLuanyProject($base)) {
            fwrite(STDERR, "\n  \033[31m✗\033[0m  " . Text::t('This command must be run inside a Luany project.') . "\n\n");
            exit(1);
        }

        if (!is_dir($base . '/vendor/luany/framework')) {
            fwrite(STDERR, "\n  \033[33m⚠\033[0m  " . Text::t('Luany project detected, but dependencies are not installed.') . "\n");
            fwrite(STDERR, '     ' . Text::t("Run: \033[36mcomposer install\033[0m") . "\n\n");
            exit(1);
        }
    }

    private static function registerCommands(CommandRegistry $registry): void
    {
        $registry->register(new ServeCommand());
        $registry->register(new DevCommand());
        $registry->register(new MakeControllerCommand());
        $registry->register(new MakeModelCommand());
        $registry->register(new MakeMigrationCommand());
        $registry->register(new MakeSeederCommand());
        $registry->register(new MakeMiddlewareCommand());
        $registry->register(new MakeProviderCommand());
        $registry->register(new MakeViewCommand());
        $registry->register(new MakePolicyCommand());
        $registry->register(new MakeRequestCommand());
        $registry->register(new MakeTestCommand());
        $registry->register(new MigrateCommand());
        $registry->register(new MigrateRollbackCommand());
        $registry->register(new MigrateStatusCommand());
        $registry->register(new MigrateFreshCommand());
        $registry->register(new DbSeedCommand());
        $registry->register(new \LuanyCli\Commands\MakeJobCommand());
        $registry->register(new \LuanyCli\Commands\QueueWorkCommand());
        $registry->register(new \LuanyCli\Commands\QueueRestartCommand());
        $registry->register(new \LuanyCli\Commands\QueueFailedCommand());
        $registry->register(new \LuanyCli\Commands\QueueRetryCommand());
        $registry->register(new \LuanyCli\Commands\QueueForgetCommand());
        $registry->register(new \LuanyCli\Commands\QueueTableCommand());
        $registry->register(new \LuanyCli\Commands\ScheduleRunCommand());
        $registry->register(new \LuanyCli\Commands\ScheduleWorkCommand());
        $registry->register(new \LuanyCli\Commands\ScheduleListCommand());
        $registry->register(new RouteListCommand());
        $registry->register(new RouteCacheCommand());
        $registry->register(new RouteClearCommand());
        $registry->register(new OptimizeCommand());
        $registry->register(new OptimizeClearCommand());
        $registry->register(new KeyGenerateCommand());
        $registry->register(new EnvEncryptCommand());
        $registry->register(new EnvDecryptCommand());
        $registry->register(new EnvEditCommand());
        $registry->register(new EnvSetCommand());
        $registry->register(new CacheClearCommand());
        $registry->register(new ViewCheckCommand());
        $registry->register(new AboutCommand());
        $registry->register(new ListCommand($registry));
        $registry->register(new NewCommand());
        $registry->register(new DoctorCommand());
        $registry->register(new SelfUpdateCommand());
        $registry->register(new MakeFeatureCommand());
        $registry->register(new \LuanyCli\Commands\CompileCommand());
        $registry->register(new \LuanyCli\Commands\AiContextCommand());

        // "Luany em Português": luany criar:controlador, luany migrar, … (always on).
        foreach (Portuguese::COMMANDS as $alias => $name) {
            $registry->alias($alias, $name);
        }
    }
}