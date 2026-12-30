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

use Hyperf\Database\Commands\Ast\ModelRewriteConnectionVisitor;
use Hyperf\Database\Commands\Ast\ModelUpdateVisitor;
use Hyperf\Database\Commands\ModelCommand as HyperfModelCommand;
use Hyperf\Database\Commands\ModelData;
use Hyperf\Database\Commands\ModelOption;
use Hyperf\Stringable\Str;
use Kooditorm\Hyperf\Basic\Tools\POJO;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use function Hyperf\Support\make;

class ModelCommand extends HyperfModelCommand
{
    protected POJO $pojo;

    protected bool $auth = false;

    public function __construct(protected ContainerInterface $container)
    {
        parent::__construct($container);
        $this->setName('make:model');
        $this->setDescription('Create a new model class according to basic config.');
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        $this->pojo = new POJO($this->container, $input, $output);
        return parent::run($input, $output);
    }

    public function handle()
    {
        $table = $this->input->getArgument('table');
        if ($table === null || $table === '') {
            throw new InvalidArgumentException('The table argument is required.');
        }

        $pool   = (string)($this->input->getOption('pool') ?: 'default');
        $option = $this->buildOption($pool);

        $this->createModel((string)$table, $option);
    }

    protected function configure()
    {
        parent::configure();

        $arguments = $this->getDefinition()->getArguments();
        $arguments['table'] = new InputArgument('table', InputArgument::REQUIRED, 'Which table you want to associated with the Model.');
        $this->getDefinition()->setArguments($arguments);

        $this->addOption('auth', 'a', InputOption::VALUE_NONE, 'Whether the model extends AuthEntity.');
    }

    protected function buildOption(string $pool): ModelOption
    {
        $this->auth = (bool)$this->input->getOption('auth');

        $inheritance = (string)($this->input->getOption('inheritance') ?: '');
        if ($inheritance === '') {
            $key = $this->auth ? 'basic.model.auth_inheritance' : 'basic.model.inheritance';
            $inheritance = (string)$this->config->get($key, '');
        }
        if ($inheritance === '') {
            $inheritance = $this->auth ? 'AuthEntity' : 'AbstractBaseEntity';
        }

        $uses = (string)($this->input->getOption('uses') ?: '');
        if ($uses === '') {
            $uses = (string)$this->config->get('basic.model.uses', '');
        }

        // 默认按表结构刷新 $fillable，避免新增字段后 mass assignment 报 Add [xxx] to fillable property
        $refreshFillable = $this->config->get('basic.model.refresh_fillable');
        if ($refreshFillable === null) {
            $refreshFillable = $this->getOption('refresh-fillable', 'commands.gen:model.refresh_fillable', $pool, true);
        }

        $option = new ModelOption();
        $option->setPool($pool)
            ->setPath($this->resolveModelDir())
            ->setPrefix((string)$this->getOption('prefix', 'prefix', $pool, ''))
            ->setInheritance($inheritance)
            ->setUses($uses)
            ->setForceCasts((bool)$this->getOption('force-casts', 'commands.gen:model.force_casts', $pool, false))
            ->setRefreshFillable((bool)$refreshFillable)
            ->setTableMapping((array)$this->getOption('table-mapping', 'commands.gen:model.table_mapping', $pool, []))
            ->setIgnoreTables((array)$this->getOption('ignore-tables', 'commands.gen:model.ignore_tables', $pool, []))
            ->setWithComments((bool)$this->getOption('with-comments', 'commands.gen:model.with_comments', $pool, false))
            ->setWithIde((bool)$this->getOption('with-ide', 'commands.gen:model.with_ide', $pool, false))
            ->setVisitors((array)$this->getOption('visitors', 'commands.gen:model.visitors', $pool, []))
            ->setPropertyCase($this->getOption('property-case', 'commands.gen:model.property_case', $pool));

        return $option;
    }

    /**
     * 兼容新旧 basic.paths 配置键名（如 models / entities）
     */
    protected function resolvePathKey(array $candidates, string $default): string
    {
        foreach ($candidates as $name) {
            $value = $this->config->get('basic.paths.'.$name);
            if (is_string($value) && $value !== '') {
                return 'basic.paths.'.$name;
            }
        }

        return 'basic.paths.'.$default;
    }

    protected function resolveModelDir(): string
    {
        $baseDir    = $this->pojo->getBaseDir();
        $basePath   = $this->pojo->absolutePath((string)$this->config->get('basic.basePath', 'app'), $baseDir);
        $pathOption = $this->input->getOption('path');

        if (is_string($pathOption) && $pathOption !== '') {
            return rtrim($this->pojo->absolutePath($pathOption, $baseDir), DIRECTORY_SEPARATOR);
        }

        $key = $this->resolvePathKey(['models', 'entities', 'model', 'entity'], 'models');

        return rtrim($this->pojo->resolveTargetDir(null, $basePath, $baseDir, $key), DIRECTORY_SEPARATOR);
    }

    protected function createModel(string $table, ModelOption $option): void
    {
        $builder      = $this->getSchemaBuilder($option->getPool());
        $table        = Str::replaceFirst($option->getPrefix(), '', $table);
        $pureTable    = Str::after($table, '.');
        $databaseName = Str::contains($table, '.') ? Str::before($table, '.') : null;
        $driver       = $this->resolver->connection($option->getPool())->getConfig('driver');
        $columns      = match ($driver) {
            'pgsql' => $this->formatColumns($builder->getColumnTypeListing($table, $databaseName)),
            default => $this->formatColumns($builder->getColumnTypeListing($pureTable, $databaseName)),
        };

        if (empty($columns)) {
            $this->output?->error(
                sprintf('Query columns are empty, maybe the table `%s` does not exist. You can check it in the database.', $table)
            );
            return;
        }

        $targetDir = rtrim($this->pojo->absolutePath($option->getPath(), $this->pojo->getBaseDir()), DIRECTORY_SEPARATOR);
        $baseDir   = $this->pojo->getBaseDir();
        $basePath  = $this->pojo->absolutePath((string)$this->config->get('basic.basePath', 'app'), $baseDir);
        $namespace = $this->pojo->resolveNamespace($targetDir, $basePath, $baseDir);
        $shortName = $option->getTableMapping()[$table] ?? Str::studly(Str::singular($pureTable));
        $class     = $namespace.'\\'.$shortName;
        $path      = $targetDir.DIRECTORY_SEPARATOR.$shortName.'.php';

        if (!file_exists($path)) {
            $this->mkdir($path);
            file_put_contents($path, $this->buildClass($table, $class, $option));
        }

        $columns   = $this->getColumns($class, $columns, $option->isForceCasts());
        $traverser = new NodeTraverser();
        $traverser->addVisitor(make(ModelUpdateVisitor::class, [
            'class'   => $class,
            'columns' => $columns,
            'option'  => $option,
        ]));
        $traverser->addVisitor(make(ModelRewriteConnectionVisitor::class, [$class, $option->getPool()]));
        $data = make(ModelData::class, ['class' => $class, 'columns' => $columns]);
        foreach ($option->getVisitors() as $visitorClass) {
            $traverser->addVisitor(make($visitorClass, [$option, $data]));
        }
        $traverser->addVisitor(new CloningVisitor());

        $originStmts  = $this->astParser->parse(file_get_contents($path));
        $originTokens = $this->lexer->getTokens();
        $newStmts     = $traverser->traverse($originStmts);
        $code         = $this->printer->printFormatPreserving($newStmts, $originStmts, $originTokens);

        file_put_contents($path, $code);
        $this->output->writeln(sprintf('<info>Model %s was created.</info>', $class));

        if ($option->isWithIde()) {
            $this->generateIDE($code, $option, $data);
        }
    }

    protected function buildClass(string $table, string $name, ModelOption $option): string
    {
        $stubPath = $this->getStubPath();
        $stub     = file_get_contents($stubPath);
        if ($stub === false) {
            throw new RuntimeException(sprintf('Model stub [%s] was not found.', $stubPath));
        }

        $inheritance = $option->getInheritance();
        if (str_contains($inheritance, '\\')) {
            $inheritanceUse = 'use '.$inheritance.';';
            $inheritance    = Str::afterLast($inheritance, '\\');
        } else {
            $inheritanceUse = match ($inheritance) {
                'AuthEntity' => 'use Kooditorm\Hyperf\Basic\Entities\AuthEntity;',
                'Model'      => 'use Hyperf\DbConnection\Model\Model;',
                default      => 'use Kooditorm\Hyperf\Basic\AbstractBaseEntity;',
            };
        }

        $uses = $option->getUses();
        $uses = $uses === '' ? '' : 'use '.$uses.';';

        return strtr($stub, [
            '%NAMESPACE%'       => $this->getNamespace($name),
            '%CLASS%'           => Str::afterLast($name, '\\'),
            '%TABLE%'           => $table,
            '%CONNECTION%'      => $option->getPool(),
            '%INHERITANCE%'     => $inheritance,
            '%INHERITANCE_USE%' => $inheritanceUse,
            '%USES%'            => $uses,
        ]);
    }

    protected function getStubPath(): string
    {
        return __DIR__.'/../Stubs/entity/'.($this->auth ? 'auth.stub' : 'model.stub');
    }
}
