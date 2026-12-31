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

class VOCommand extends Command
{
    protected ?ConnectionResolverInterface $resolver = null;

    protected ?ConfigInterface $config = null;

    protected POJO $pojo;

    public function __construct(protected ContainerInterface $container)
    {
        parent::__construct('make:vo');
        $this->setDescription('Create a new vo class .');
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
            'table'     => $table,
            'pool'      => $pool,
            'baseDir'   => $baseDir,
            'basePath'  => $basePath,
            'targetDir' => $targetDir,
            'pureTable' => $pureTable,
        ] = $this->pojo->getParams('basic.paths.vo');

        $columns = $this->pojo->getColumns($pool, $table, $pureTable);
        if (empty($columns)) {
            $this->output?->error(
                sprintf('Query columns are empty, maybe the table `%s` does not exist. You can check it in the database.', $table)
            );
            return;
        }

        $class       = Str::studly(Str::singular($pureTable));
        $description = $this->pojo->getTableComment($pool, $table, $pureTable);
        $templates   = $this->getTemplates();

        foreach ($templates as $template) {

            $stubPath = $this->getStubPath($template.'.stub');
            if ($stubPath === null || !is_file($stubPath)) {
                continue;
            }

            $dtoDir    = $targetDir.DIRECTORY_SEPARATOR.$class;
            $className = $template === 'vo' ? $class : $class.Str::studly($template);
            $dtoClass  = Str::studly($className).'VO';
            $file      = $dtoDir.DIRECTORY_SEPARATOR.$dtoClass.'.php';

            $this->pojo->mkdir($file);

            $namespace = $this->pojo->resolveNamespace($dtoDir, $basePath, $baseDir);
            [$uses, $attributes] = $template === 'vo' ? $this->buildAttributes($columns) : [[], []];

            $replace = [
                'namespace'   => $namespace,
                'dtoClass'    => $dtoClass,
                'uses'        => $uses,
                'attributes'  => $attributes,
                'description' => $description,
                'ref'         => $dtoClass.'::class'
            ];
            $codes = $this->pojo->buildClass($stubPath, $replace);

            file_put_contents($file, $codes);
            $this->output?->writeln(sprintf('<info>VO %s was created.</info>', $file));
        }
    }


    protected function configure(): void
    {
        $this->addArgument('table', InputArgument::REQUIRED, 'Which table you want to associated with the Model.');

        $this->addOption('pool', 'p', InputOption::VALUE_OPTIONAL, 'Which connection pool you want the Model use.', 'default');
        $this->addOption('prefix', 'P', InputOption::VALUE_OPTIONAL, 'What prefix that you want the Model set.');
        $this->addOption('path', null, InputOption::VALUE_OPTIONAL, 'The path that you want the Model file to be generated.');
    }


    protected function getTemplates(): array
    {
        return ['vo', 'paginate'];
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

        return __DIR__.'/../Stubs/VO'.DIRECTORY_SEPARATOR.$file;
    }

    protected function buildAttributes(array $columns): array
    {
        $uses       = [];
        $attributes = [];

        foreach ($columns as $column) {

            $name = (string)($column['column_name'] ?? '');
            if ($name === '') {
                continue;
            }

            $comment  = trim((string)($column['column_comment'] ?? ''));
            $title    = $comment === '' ? $name : $comment;
            $phpType  = $this->pojo->mapPhpType((string)($column['data_type'] ?? 'string'));

            $propertyArgs = [
                sprintf("property: '%s'", $this->pojo->escapeString($name)),
                sprintf("title: '%s'", $this->pojo->escapeString($title)),
                sprintf("type: '%s'", $this->pojo->mapSwaggerType($phpType)),
            ];

            $lines = ['#[Property('.implode(', ', $propertyArgs).')]'];

            $lines[]      = sprintf('public %s$%s;',  $phpType.' ', $name);
            $attributes[] = implode("\n    ", $lines);
        }

        if ($attributes !== []) {
            $uses[] = 'use Hyperf\Swagger\Annotation\Property;';
        }


        return [$uses, $attributes];
    }


}