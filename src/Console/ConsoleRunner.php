<?php

declare(strict_types=1);

namespace App\Console;

use App\AppFactory;
use App\Command\AddUserCommand;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\Console as DBALConsole;
use Doctrine\Migrations\Configuration\EntityManager\ExistingEntityManager;
use Doctrine\Migrations\Configuration\Migration\PhpFile;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Tools\Console\Command\CurrentCommand;
use Doctrine\Migrations\Tools\Console\Command\DiffCommand;
use Doctrine\Migrations\Tools\Console\Command\DumpSchemaCommand;
use Doctrine\Migrations\Tools\Console\Command\ExecuteCommand;
use Doctrine\Migrations\Tools\Console\Command\GenerateCommand;
use Doctrine\Migrations\Tools\Console\Command\LatestCommand;
use Doctrine\Migrations\Tools\Console\Command\ListCommand;
use Doctrine\Migrations\Tools\Console\Command\MigrateCommand;
use Doctrine\Migrations\Tools\Console\Command\RollupCommand;
use Doctrine\Migrations\Tools\Console\Command\StatusCommand;
use Doctrine\Migrations\Tools\Console\Command\SyncMetadataCommand;
use Doctrine\Migrations\Tools\Console\Command\UpToDateCommand;
use Doctrine\Migrations\Tools\Console\Command\VersionCommand;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\Console\Command\ClearCache\MetadataCommand;
use Doctrine\ORM\Tools\Console\Command\ClearCache\QueryCommand;
use Doctrine\ORM\Tools\Console\Command\ClearCache\ResultCommand;
use Doctrine\ORM\Tools\Console\Command\GenerateProxiesCommand;
use Doctrine\ORM\Tools\Console\Command\InfoCommand;
use Doctrine\ORM\Tools\Console\Command\MappingDescribeCommand;
use Doctrine\ORM\Tools\Console\Command\RunDqlCommand;
use Doctrine\ORM\Tools\Console\Command\SchemaTool\CreateCommand;
use Doctrine\ORM\Tools\Console\Command\SchemaTool\DropCommand;
use Doctrine\ORM\Tools\Console\Command\SchemaTool\UpdateCommand;
use Doctrine\ORM\Tools\Console\Command\ValidateSchemaCommand;
use Doctrine\ORM\Tools\Console\EntityManagerProvider\ConnectionFromManagerProvider;
use Doctrine\ORM\Tools\Console\EntityManagerProvider\SingleManagerProvider;
use Spline\Framework\Command\ContainerDebugCommand;
use Spline\Framework\Command\ControllersDebugCommand;
use Spline\Framework\Command\EventsDebugCommand;
use Spline\Framework\Command\FirewallDebugCommand;
use Spline\Framework\Command\RouterDebugCommand;
use Spline\Framework\Command\SecurityValidateCommand;
use Spline\Framework\Core\AppInterface;
use Spline\Framework\Doctrine\OrmConfigurator;
use Spline\Framework\Routing\Loader\AttributeClassLoader;
use Spline\Framework\Routing\Router;
use Spline\Framework\Security\User\UserPasswordHasher;
use Spline\Framework\Security\User\UserProviderInterface;
use Spline\Maker\MakerFactory;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\DelegatingLoader;
use Symfony\Component\Config\Loader\LoaderResolver;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Routing\Loader\AttributeDirectoryLoader;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Validator\Validation;

final class ConsoleRunner
{
    public Application $cli;
    private Router $router;
    private ?EntityManagerInterface $entityManager = null;
    private ?AppInterface $app = null;
    /** @var array<string, string> */
    private array $fileMap = [];
    private ?string $env = null;

    /**
     * @param \Composer\Autoload\ClassLoader $classLoader
     * @param class-string                   $userClass
     */
    public function __construct(
        private $classLoader,
        private string $userClass,
        /** @var non-empty-string */
        private string $projectDir,
    ) {
        $input = new ArgvInput();
        $this->env = $this->getEnvironmentFromInput($input);

        $output = new ConsoleOutput();
        $io = new SymfonyStyle($input, $output);

        $configFile = null === $this->env
            ? $this->projectDir.'/config/doctrine.php'
            : $this->projectDir."/config/{$this->env}/doctrine.php";

        if (!file_exists($configFile)) {
            $io->error("Configuration file not found: $configFile.");
            exit(1);
        }

        $this->fileMap['doctrine'] = $configFile;
        $this->cli = $this->createApplication();
        $this->router = $this->createRouter();
    }

    public function app(): AppInterface
    {
        return $this->app ??= AppFactory::create($this->projectDir);
    }

    public function entityManager(): EntityManagerInterface
    {
        if ($this->entityManager && $this->entityManager->isOpen()) {
            return $this->entityManager;
        }

        $configurator = new OrmConfigurator();
        (require $this->fileMap['doctrine'])($configurator);

        $cache = 'dev' === $this->env || 'test' === $this->env
            ? new ArrayAdapter()
            : new FilesystemAdapter('doctrine', 0, $this->projectDir.'/var/cache');

        $config = $configurator->ormConfig;
        $config->setMetadataCache($cache);
        $config->setQueryCache($cache);
        $config->setResultCache($cache);
        $config->setProxyDir($this->projectDir.'/var/proxies');
        $config->setProxyNamespace('DoctrineProxies');
        $config->setAutoGenerateProxyClasses(true);
        $config->setMetadataDriverImpl(new AttributeDriver($configurator->entityPaths));

        return $this->entityManager = new EntityManager(
            DriverManager::getConnection($configurator->connectionParams, $configurator->dbalConfig),
            $config,
        );
    }

    /**
     * @param list<\Symfony\Component\Console\Command\Command> $commands
     */
    public function addCommands(array $commands = []): self
    {
        $this->cli->addCommands($commands);

        return $this;
    }

    public function addDefaultCommands(): self
    {
        $userRepo = $this->entityManager()->getRepository($this->userClass);
        assert($userRepo instanceof UserProviderInterface);

        return $this->addCommands([
            new AddUserCommand(
                $this->entityManager(),
                new UserPasswordHasher(),
                Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator(),
                $userRepo,
            ),
            new RouterDebugCommand($this->router),
            // Reports whether every routed controller can actually be built by
            // the container, so a broken constructor is caught here rather than
            // by the first visitor to hit the page.
            new ControllersDebugCommand($this->app(), $this->router),
            // debug:container — which source answers each service id.
            new ContainerDebugCommand($this->app()),
            // debug:events — the listeners wired for each event.
            new EventsDebugCommand($this->app()),
            // debug:firewall — inspect firewalls, access-control rules and roles.
            new FirewallDebugCommand($this->app()),
            new SecurityValidateCommand($this->app()),
            // make:entity comes from spline/maker, a dev dependency: a
            // `composer install --no-dev` keeps a working console without it.
            ...$this->makerCommands(),
        ]);
    }

    public function addOrmCommands(): self
    {
        $emProvider = new SingleManagerProvider($this->entityManager());
        $connectionProvider = new ConnectionFromManagerProvider($emProvider);

        return $this->addCommands([
            new DBALConsole\Command\RunSqlCommand($connectionProvider),
            new MetadataCommand($emProvider),
            new QueryCommand($emProvider),
            new ResultCommand($emProvider),
            new CreateCommand($emProvider),
            new UpdateCommand($emProvider),
            new DropCommand($emProvider),
            new GenerateProxiesCommand($emProvider),
            new RunDqlCommand($emProvider),
            new ValidateSchemaCommand($emProvider),
            new InfoCommand($emProvider),
            new MappingDescribeCommand($emProvider),
        ]);
    }

    public function addMigrationsCommands(): self
    {
        $factory = DependencyFactory::fromEntityManager(
            new PhpFile($this->projectDir.'/config/migrations.php'),
            new ExistingEntityManager($this->entityManager()),
        );

        return $this->addCommands([
            new CurrentCommand($factory),
            new DumpSchemaCommand($factory),
            new ExecuteCommand($factory),
            new GenerateCommand($factory),
            new LatestCommand($factory),
            new MigrateCommand($factory),
            new RollupCommand($factory),
            new StatusCommand($factory),
            new VersionCommand($factory),
            new UpToDateCommand($factory),
            new SyncMetadataCommand($factory),
            new ListCommand($factory),
            new DiffCommand($factory),
        ]);
    }

    public function run(): int
    {
        return $this->cli->run();
    }

    private function createApplication(): Application
    {
        $cli = new Application('Spline Console');
        $cli->setCatchExceptions(true);

        $cli->getDefinition()->addOption(
            new InputOption('env', null, InputOption::VALUE_REQUIRED, 'The environment name', getenv('APP_ENV') ?: 'prod'),
        );
        $cli->getDefinition()->addOption(
            new InputOption('test', null, InputOption::VALUE_NONE, 'Shortcut for --env=test'),
        );

        return $cli;
    }

    private function createRouter(): Router
    {
        $locator = new FileLocator([$this->projectDir.'/config']);
        $phpFileLoader = new PhpFileLoader($locator);

        return new Router(new DelegatingLoader(new LoaderResolver([
            $phpFileLoader,
            new AttributeDirectoryLoader($locator, new AttributeClassLoader()),
        ])), 'routes.php');
    }

    /**
     * @return list<\Symfony\Component\Console\Command\Command>
     */
    private function makerCommands(): array
    {
        if (!class_exists(MakerFactory::class)) {
            return [];
        }

        return [MakerFactory::createEntityCommand(
            entityManager: $this->entityManager(),
            classLoader: $this->classLoader,
            projectDir: $this->projectDir,
            rootNamespace: 'App',
            // Per developer, from .env: "phpstorm", "vscode", … or a link
            // pattern. Unset gives plain file:// links.
            linkFormat: env()->has('IDE') ? env()->getString('IDE') : null,
        )];
    }

    private function getEnvironmentFromInput(InputInterface $input): ?string
    {
        if ($input->getParameterOption('--test')) {
            return 'test';
        }
        if ($input->hasParameterOption('--env', true)) {
            return $input->getParameterOption('--env', null);
        }

        return null;
    }
}
