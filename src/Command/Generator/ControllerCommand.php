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
use Kooditorm\Hyperf\Basic\Tools\POJO;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ControllerCommand extends Command
{
    protected ?ConnectionResolverInterface $resolver = null;

    protected ?ConfigInterface $config = null;

    protected POJO $pojo;

    public function __construct(protected ContainerInterface $container)
    {
        parent::__construct('gen:controller');
        $this->setDescription('Create a new controller class');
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
        $group = (string)($this->input->getOption('group') ?: '');
        $table = (string)$this->input->getArgument('table');

        $pathOption = $this->input->getOption('path');

        $baseDir   = $this->pojo->getBaseDir();
        $basePath  = $this->pojo->absolutePath((string)$this->config->get('basic.basePath', 'app'), $baseDir);
        $targetDir = $this->pojo->resolveTargetDir($pathOption, $basePath, $baseDir, 'basic.paths.controller');

    }

    protected function configure(): void
    {
        $this->addArgument('table', InputArgument::REQUIRED, 'Which table you want to associated with the Model.');

        $this->addOption('group', 'g', InputOption::VALUE_OPTIONAL, 'Which group you want the Model belongs to.');
        $this->addOption('path', null, InputOption::VALUE_OPTIONAL, 'The path that you want the Model file to be generated.');
    }

}