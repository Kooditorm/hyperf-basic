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
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class VOCommand extends Command
{
    protected ?ConnectionResolverInterface $resolver = null;

    protected ?ConfigInterface $config = null;

    public function __construct(protected ContainerInterface $container)
    {
        parent::__construct('gen:vo');
        $this->setDescription('Create new VO classes.');
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        $this->resolver = $this->container->get(ConnectionResolverInterface::class);
        $this->config   = $this->container->get(ConfigInterface::class);
        return parent::run($input, $output);
    }

    public function handle(): void
    {
        $table        = (string) $this->input->getArgument('table');
        $pool         = (string) $this->input->getOption('pool');
        $prefix       = (string) $this->getOption('prefix', 'prefix', $pool, '');
        $group        = (string) ($this->input->getOption('group') ?: '');
        $pathOption   = $this->input->getOption('path');


    }


    protected function configure(): void
    {
        $this->addArgument('table', InputArgument::REQUIRED, 'Which table you want to associated with the Model.');

        $this->addOption('group', 'g', InputOption::VALUE_OPTIONAL, 'Which group you want the Model belongs to.');
        $this->addOption('pool', 'p', InputOption::VALUE_OPTIONAL, 'Which connection pool you want the Model use.', 'default');
        $this->addOption('prefix', 'P', InputOption::VALUE_OPTIONAL, 'What prefix that you want the Model set.');
        $this->addOption('path', null, InputOption::VALUE_OPTIONAL, 'The path that you want the Model file to be generated.');
    }

    protected function getOption(string $name, string $key, string $pool = 'default', $default = null)
    {
        $result   = $this->input->getOption($name);
        $nonInput = null;
        if (in_array($name, ['force-casts', 'refresh-fillable', 'with-comments', 'with-ide'])) {
            $nonInput = false;
        }
        if (in_array($name, ['table-mapping', 'ignore-tables', 'visitors'])) {
            $nonInput = [];
        }

        if ($result === $nonInput) {
            $result = $this->config->get("databases.{$pool}.{$key}", $default);
        }

        return $result;
    }
}