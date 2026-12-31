<?php
declare(strict_types=1);

/**
 * This file is part of Kooditorm/hyperf-basic.
 *
 * @link     https://github.com/Kooditorm/hyperf-basic
 * @contact  oswin.hu@gmail.com
 * @license  https://github.com/Kooditorm/hyperf-basic/blob/master/LICENSE
 */

namespace Kooditorm\Hyperf\Basic\Command\Generator;

use Hyperf\Command\Command;
use Hyperf\Contract\ConfigInterface;
use Hyperf\Contract\ContainerInterface;
use Hyperf\Database\ConnectionResolverInterface;
use Hyperf\Stringable\Str;
use Kooditorm\Hyperf\Basic\Tools\POJO;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ServiceCommand extends Command
{
    protected ?ConnectionResolverInterface $resolver = null;

    protected ?ConfigInterface $config = null;

    protected POJO $pojo;

    public function __construct(protected ContainerInterface $container)
    {
        parent::__construct('make:service');
        $this->setDescription('Create a new service class.');
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        $this->resolver = $this->container->get(ConnectionResolverInterface::class);
        $this->config   = $this->container->get(ConfigInterface::class);
        $this->pojo     = new POJO($this->container, $input, $output);
        return parent::run($input, $output);
    }

    public function handle(): void
    {
        ['baseDir'    => $baseDir,
         'basePath'   => $basePath,
         'targetDir'  => $targetDir,
         'pureTable'  => $pureTable,
         'repository' => $repositoryOption
        ] = $this->pojo->getParams('basic.paths.service');

        $stubPath = $this->getStubPath('service.stub');
        if ($stubPath === null || !is_file($stubPath)) {
            $this->output?->error(sprintf('Service stub [%s] was not found.', $stubPath ?? ''));
            return;
        }

        $class = Str::studly(Str::singular($pureTable));
        [$repositoryNamespace, $repositoryClass] = $this->resolveRepository($class, (string)($repositoryOption ?: ''));

        $serviceClass = $class.'Service';
        $file         = $targetDir.DIRECTORY_SEPARATOR.$serviceClass.'.php';
        $codes        = $this->pojo->buildClass($stubPath, [
            'namespace'        => $this->pojo->resolveNamespace($targetDir, $basePath, $baseDir),
            'dtoClass'         => $serviceClass,
            '%REPOSITORY%'     => $repositoryClass,
            '%REPOSITORY_VAR%' => '$'.Str::camel($repositoryClass),
            '%REPOSITORY_USE%' => 'use '.$repositoryNamespace.'\\'.$repositoryClass.';',
        ]);

        $this->pojo->mkdir($file);
        file_put_contents($file, $codes);
        $this->output?->writeln(sprintf('<info>Service %s was created.</info>', $file));
    }

    protected function configure(): void
    {
        $this->addArgument('table', InputArgument::REQUIRED, 'Which table you want to associated with the Service.');

        $this->addOption('path', null, InputOption::VALUE_OPTIONAL, 'The path that you want the Service file to be generated.');
        $this->addOption('repository', 'r', InputOption::VALUE_OPTIONAL, 'The repository class associated with the Service.');
    }

    protected function resolveRepository(string $class, string $option = ''): array
    {
        $option = trim($option);
        if ($option !== '') {
            $repositoryClass = Str::afterLast($option, '\\');
            $namespace       = Str::contains($option, '\\')
                ? trim(Str::beforeLast($option, '\\'), '\\')
                : $this->resolveRepositoryNamespace();

            return [$namespace, $repositoryClass];
        }

        return [$this->resolveRepositoryNamespace(), $class.'Repository'];
    }

    protected function resolveRepositoryNamespace(): string
    {
        $baseDir  = $this->pojo->getBaseDir();
        $basePath = $this->pojo->absolutePath((string)$this->config->get('basic.basePath', 'app'), $baseDir);
        $dir      = $this->pojo->resolveTargetDir(null, $basePath, $baseDir, 'basic.paths.repository');

        return $this->pojo->resolveNamespace($dir, $basePath, $baseDir);
    }

    public function getStubPath(string $file): ?string
    {
        if ($file === '') {
            return null;
        }

        $file = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $file);
        if ($file[0] === DIRECTORY_SEPARATOR || (strlen($file) > 1 && $file[1] === ':')) {
            return $file;
        }

        return __DIR__.'/../Stubs/service'.DIRECTORY_SEPARATOR.$file;
    }
}
