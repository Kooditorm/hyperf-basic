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

class RepositoryCommand extends Command
{
    protected ?ConnectionResolverInterface $resolver = null;

    protected ?ConfigInterface $config = null;

    protected POJO $pojo;

    public function __construct(protected ContainerInterface $container)
    {
        parent::__construct('make:repository');
        $this->setDescription('Create a new repository class.');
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
        [
            'baseDir'   => $baseDir,
            'basePath'  => $basePath,
            'targetDir' => $targetDir,
            'pureTable' => $pureTable,
            'model'     => $modelOption,
        ] = $this->pojo->getParams('basic.paths.repository');

        $stubPath = $this->getStubPath('repository.stub');
        if ($stubPath === null || !is_file($stubPath)) {
            $this->output?->error(sprintf('Repository stub [%s] was not found.', $stubPath ?? ''));
            return;
        }

        $class = Str::studly(Str::singular($pureTable));
        [$modelNamespace, $modelClass] = $this->resolveModel($class, (string)($modelOption ?: ''));

        $repositoryClass = $class.'Repository';
        $file            = $targetDir.DIRECTORY_SEPARATOR.$repositoryClass.'.php';
        $codes           = $this->pojo->buildClass($stubPath, [
            'namespace'   => $this->pojo->resolveNamespace($targetDir, $basePath, $baseDir),
            'dtoClass'    => $repositoryClass,
            '%MODEL%'     => $modelClass,
            '%MODEL_USE%' => 'use '.$modelNamespace.'\\'.$modelClass.';',
        ]);

        $this->pojo->mkdir($file);
        file_put_contents($file, $codes);
        $this->output?->writeln(sprintf('<info>Repository %s was created.</info>', $file));
    }

    protected function configure(): void
    {
        $this->addArgument('table', InputArgument::REQUIRED, 'Which table you want to associated with the Repository.');

        $this->addOption('path', null, InputOption::VALUE_OPTIONAL, 'The path that you want the Repository file to be generated.');
        $this->addOption('model', 'm', InputOption::VALUE_OPTIONAL, 'The model class associated with the Repository.');
    }

    protected function resolveModel(string $class, string $modelOption = ''): array
    {
        $modelOption = trim($modelOption);
        if ($modelOption !== '') {
            $modelClass     = Str::afterLast($modelOption, '\\');
            $modelNamespace = Str::contains($modelOption, '\\')
                ? trim(Str::beforeLast($modelOption, '\\'), '\\')
                : $this->resolveModelNamespace();

            return [$modelNamespace, $modelClass];
        }

        return [$this->resolveModelNamespace(), $class];
    }

    protected function resolveModelNamespace(): string
    {
        $baseDir  = $this->pojo->getBaseDir();
        $basePath = $this->pojo->absolutePath((string)$this->config->get('basic.basePath', 'app'), $baseDir);
        $dir      = $this->pojo->resolveTargetDir(null, $basePath, $baseDir, 'basic.paths.models');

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

        return __DIR__.'/../Stubs/repository'.DIRECTORY_SEPARATOR.$file;
    }
}
