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

class EnumCommand extends Command
{
    protected ?ConnectionResolverInterface $resolver = null;

    protected ?ConfigInterface $config = null;

    protected POJO $pojo;

    public function __construct(protected ContainerInterface $container)
    {
        parent::__construct('make:enum');
        $this->setDescription('Create a new enum class.');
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
            'group'     => $group,
            'baseDir'   => $baseDir,
            'basePath'  => $basePath,
            'targetDir' => $targetDir,
            'pureTable' => $pureTable,
        ] = $this->pojo->getParams('basic.paths.enum');

        $stubPath = $this->getStubPath('enum.stub');
        if ($stubPath === null || !is_file($stubPath)) {
            $this->output?->error(sprintf('Enum stub [%s] was not found.', $stubPath ?? ''));
            return;
        }

        $group = strtolower(trim((string)($group ?: '')));
        if ($group !== '') {
            $targetDir .= DIRECTORY_SEPARATOR.Str::studly($group);
        }

        $code        = Str::studly(Str::singular($pureTable));
        $description = $this->pojo->getTableComment($pool, $table, $pureTable);
        $file        = $targetDir.DIRECTORY_SEPARATOR.$code.'.php';

        $codes = $this->pojo->buildClass($stubPath, [
            'namespace'   => $this->pojo->resolveNamespace($targetDir, $basePath, $baseDir),
            'dtoClass'    => $code,
            '%CODE%'      => $code,
            'description' => $description,
        ]);

        $this->pojo->mkdir($file);
        file_put_contents($file, $codes);
        $this->output?->writeln(sprintf('<info>Enum %s was created.</info>', $file));
    }

    protected function configure(): void
    {
        $this->addArgument('table', InputArgument::REQUIRED, 'Which table you want to associated with the Enum.');

        $this->addOption('group', 'g', InputOption::VALUE_OPTIONAL, 'Which group you want the Enum belongs to.');
        $this->addOption('pool', 'p', InputOption::VALUE_OPTIONAL, 'Which connection pool you want the Enum use.', 'default');
        $this->addOption('prefix', 'P', InputOption::VALUE_OPTIONAL, 'What prefix that you want the table set.');
        $this->addOption('path', null, InputOption::VALUE_OPTIONAL, 'The path that you want the Enum file to be generated.');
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

        return __DIR__.'/../Stubs/enum'.DIRECTORY_SEPARATOR.$file;
    }
}
