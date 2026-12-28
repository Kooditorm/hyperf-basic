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
        parent::__construct('gen:vo');
        $this->setDescription('Create new VO classes.');
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        $this->resolver = $this->container->get(ConnectionResolverInterface::class);
        $this->config   = $this->container->get(ConfigInterface::class);
        $this->pojo     = new POJO($this->container, $this->input, $this->output);
        return parent::run($input, $output);
    }

    public function handle(): void
    {
        [$table, $pool, $group, $baseDir, $basePath, $targetDir, $pureTable] = $this->pojo->getParams();

        $columns = $this->pojo->getColumns($pool, $table, $pureTable);
        if (empty($columns)) {
            $this->output?->error(
                sprintf('Query columns are empty, maybe the table `%s` does not exist. You can check it in the database.', $table)
            );
            return;
        }

        $class     = Str::studly(Str::singular($pureTable));
        $templates = $this->getTemplates();

        foreach ($templates as $template) {

            $stubPath = $this->pojo->getStubPath($template.'.stub');
            if ($stubPath === null || !is_file($stubPath)) {
                continue;
            }
        }
    }


    protected function configure(): void
    {
        $this->addArgument('table', InputArgument::REQUIRED, 'Which table you want to associated with the Model.');

        $this->addOption('group', 'g', InputOption::VALUE_OPTIONAL, 'Which group you want the Model belongs to.');
        $this->addOption('pool', 'p', InputOption::VALUE_OPTIONAL, 'Which connection pool you want the Model use.', 'default');
        $this->addOption('prefix', 'P', InputOption::VALUE_OPTIONAL, 'What prefix that you want the Model set.');
        $this->addOption('path', null, InputOption::VALUE_OPTIONAL, 'The path that you want the Model file to be generated.');
    }


    protected function getTemplates(): array
    {
        return ['vo', 'list'];
    }


}