<?php
declare(strict_types=1);

/**
 * This file is part of Kooditorm/hyperf-basic.
 *
 * @link     https://github.com/Kooditorm/hyperf-basic
 * @contact  oswin.hu@gmail.com
 * @license  https://github.com/Kooditorm/hyperf-basic/blob/master/LICENSE
 */

namespace Kooditorm\Hyperf\Basic\Command;

use Hyperf\Command\Command;
use Hyperf\Contract\ConfigInterface;
use Hyperf\Stringable\Str;
use Kooditorm\Hyperf\Basic\Command\Generator\ControllerCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\DTOCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\EnumCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\ModelCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\RepositoryCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\ServiceCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\VOCommand;
use Kooditorm\Hyperf\Basic\Tools\POJO;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class GenerateCommand extends Command
{
    protected ?ConfigInterface $config = null;

    protected POJO $pojo;

    /**
     * 按依赖顺序执行所有生成器
     */
    protected array $generators = [
        ModelCommand::class,
        RepositoryCommand::class,
        ServiceCommand::class,
        DTOCommand::class,
        VOCommand::class,
        EnumCommand::class,
        ControllerCommand::class,
    ];

    public function __construct(protected ContainerInterface $container)
    {
        parent::__construct('gen');
        $this->setDescription('Generate or delete all files of a table in one step.');
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        $this->config = $this->container->get(ConfigInterface::class);
        $this->pojo   = new POJO($this->container, $input, $output);
        return parent::run($input, $output);
    }

    public function handle(): void
    {
        $params = $this->pojo->getParams();
        $group  = strtolower(trim((string)($params['group'] ?? '')));
        if ($group === '') {
            $actions = (array)$this->config->get('basic.actions', []);
            $groups  = (array)$this->config->get('basic.group', []);
            $group   = (string)($groups[0] ?? array_key_first($actions) ?? '');
        }
        $params['group'] = $group;

        $delete = (bool)$this->input->getOption('delete');
        $dryRun = (bool)$this->input->getOption('dry-run');

        if ($dryRun) {
            $this->previewFiles($params, $delete);
            return;
        }
        if ($delete) {
            $this->deleteGeneratedFiles($params);
            return;
        }

        $this->generateAll($params);
    }

    protected function generateAll(array $params): void
    {
        $arguments = ['table' => (string)($params['table'] ?? '')];
        $options   = [
            'group'  => (string)($params['group'] ?? ''),
            'pool'   => (string)($params['pool'] ?? 'default'),
            'prefix' => (string)($params['prefix'] ?? ''),
            'auth'   => (bool)$this->input->getOption('auth'),
        ];

        foreach ($this->generators as $class) {
            $this->callGenerator($class, $arguments, $options);
        }
    }

    protected function callGenerator(string $class, array $arguments, array $options): void
    {
        /** @var Command $command */
        $command    = $this->container->get($class);
        $definition = $command->getDefinition();
        $inputArgs  = [];

        foreach ($arguments as $name => $value) {
            if ($definition->hasArgument($name)) {
                $inputArgs[$name] = $value;
            }
        }
        foreach ($options as $name => $value) {
            if (!$definition->hasOption($name) || $value === null || $value === '') {
                continue;
            }
            if ($value === false && $definition->getOption($name)->getDefault() === false) {
                continue;
            }
            $inputArgs['--'.$name] = $value;
        }

        $command->run(new ArrayInput($inputArgs, $definition), $this->output);
    }

    /**
     * 仅预览将要生成或删除的文件，不执行任何写入或删除
     */
    protected function previewFiles(array $params, bool $delete): void
    {
        $baseDir  = (string)$params['baseDir'];
        $basePath = (string)$params['basePath'];
        $files    = $this->resolveGeneratedFiles($params);
        $verb     = $delete ? 'Would delete' : 'Would generate';
        $count    = 0;

        foreach ($files as $file) {
            if ($delete && (!is_file($file) || !$this->isWithinBasePath($file, $baseDir, $basePath))) {
                continue;
            }
            $count++;
            $this->output?->writeln(sprintf('<comment>[dry-run] %s: %s</comment>', $verb, $file));
        }

        $this->output?->writeln(sprintf('<info>%s %d file(s).</info>', $verb, $count));
    }

    /**
     * 删除当前表对应的所有生成文件（仅删除 basePath 内的文件）
     */
    protected function deleteGeneratedFiles(array $params): void
    {
        $baseDir  = (string)$params['baseDir'];
        $basePath = (string)$params['basePath'];
        $files    = $this->resolveGeneratedFiles($params);
        $deleted  = [];

        foreach ($files as $file) {
            if (!is_file($file) || !$this->isWithinBasePath($file, $baseDir, $basePath)) {
                continue;
            }
            $deleted[] = $file;
            unlink($file);
            $this->output?->writeln(sprintf('<info>Deleted %s</info>', $file));
            $this->removeEmptyDirs(dirname($file), $baseDir, $basePath);
        }

        if ($deleted === []) {
            $this->output?->writeln('<comment>No generated files found.</comment>');
            return;
        }

        $this->output?->writeln(sprintf('<info>Deleted %d file(s).</info>', count($deleted)));
    }

    /**
     * 按各生成器规则推导指定表生成的文件列表
     */
    protected function resolveGeneratedFiles(array $params): array
    {
        $baseDir    = (string)$params['baseDir'];
        $basePath   = (string)$params['basePath'];
        $group      = (string)($params['group'] ?? '');
        $table      = (string)($params['table'] ?? '');
        $pureTable  = (string)($params['pureTable'] ?? '');
        $pathOption = $params['path'] ?? null;

        $class = Str::studly(Str::singular($pureTable));
        $dir   = fn(string $key): string => rtrim(
            $this->pojo->resolveTargetDir($pathOption, $basePath, $baseDir, $key),
            DIRECTORY_SEPARATOR
        );
        $groupDir = fn(string $key): string => $group !== ''
            ? $dir($key).DIRECTORY_SEPARATOR.Str::studly($group)
            : $dir($key);

        $modelMapping = (array)$this->config->get('basic.model.table_mapping', []);
        $modelClass   = (string)($modelMapping[$table] ?? $class);

        $files = [
            $dir('basic.paths.models').DIRECTORY_SEPARATOR.$modelClass.'.php',
            $dir('basic.paths.repository').DIRECTORY_SEPARATOR.$class.'Repository.php',
            $dir('basic.paths.service').DIRECTORY_SEPARATOR.$class.'Service.php',
            $dir('basic.paths.enum').DIRECTORY_SEPARATOR.$class.'Code.php',
            $groupDir('basic.paths.controller').DIRECTORY_SEPARATOR.$class.'Controller.php',
        ];

        $dtoDir    = $dir('basic.paths.dto').DIRECTORY_SEPARATOR.$class;
        $actions   = (array)$this->config->get("basic.actions.{$group}", []);
        $templates = $this->getTemplates();
        foreach ($actions as $action) {
            $item = $templates[strtolower((string)$action)] ?? null;
            if ($item === null) {
                continue;
            }
            $files[] = $dtoDir.DIRECTORY_SEPARATOR.Str::studly((string)($item['name'] ?? $action)).'DTO.php';
        }

        $voDir = $dir('basic.paths.vo').DIRECTORY_SEPARATOR.$class;
        foreach (['vo', 'paginate'] as $template) {
            $voClass = $template === 'vo' ? $class : $class.Str::studly($template);
            $files[] = $voDir.DIRECTORY_SEPARATOR.Str::studly($voClass).'VO.php';
        }

        return array_values(array_unique($files));
    }

    protected function getTemplates(): array
    {
        $map = [];
        foreach ((array)$this->config->get('basic.templates', []) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $method = strtolower((string)($item['method'] ?? ''));
            if ($method !== '') {
                $map[$method] = $item;
            }
        }

        return $map;
    }

    protected function isWithinBasePath(string $file, string $baseDir, string $basePath): bool
    {
        foreach ([$basePath, $baseDir] as $anchor) {
            $anchor = rtrim($anchor, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
            if (str_starts_with($file, $anchor)) {
                return true;
            }
        }

        return false;
    }

    protected function removeEmptyDirs(string $dir, string $baseDir, string $basePath): void
    {
        $anchors = array_map(
            static fn(string $anchor): string => rtrim($anchor, DIRECTORY_SEPARATOR),
            [$basePath, $baseDir]
        );

        while ($dir !== '' && !in_array($dir, $anchors, true)) {
            if (!is_dir($dir) || !$this->isWithinBasePath($dir.DIRECTORY_SEPARATOR, $baseDir, $basePath)) {
                break;
            }
            if (array_diff(scandir($dir), ['.', '..']) !== []) {
                break;
            }
            rmdir($dir);
            $dir = dirname($dir);
        }
    }

    protected function configure(): void
    {
        $this->addArgument('table', InputArgument::REQUIRED, 'Which table you want to generate or delete files for.');

        $this->addOption('group', 'g', InputOption::VALUE_OPTIONAL, 'Which group the generated files belong to.');
        $this->addOption('pool', 'p', InputOption::VALUE_OPTIONAL, 'Which connection pool to use.', 'default');
        $this->addOption('prefix', 'P', InputOption::VALUE_OPTIONAL, 'What prefix that you want the table set.');
        $this->addOption('auth', 'a', InputOption::VALUE_NONE, 'Whether the model extends AuthEntity.');
        $this->addOption('delete', 'D', InputOption::VALUE_NONE, 'Delete all generated files of the table.');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Preview files to be generated (or deleted with --delete) without writing or removing them.');
    }
}
