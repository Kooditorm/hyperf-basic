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
use Kooditorm\Hyperf\Basic\Exception\BaseException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class GenerateCommand extends Command
{
    protected ?ConfigInterface $config = null;


    public function __construct(protected ContainerInterface $container)
    {
        parent::__construct('gen');
        $this->setDescription('Create generate project files.');
    }

    /**
     * @throws BaseException
     */
    public function run(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->config = $this->container->get(ConfigInterface::class);
        } catch (NotFoundExceptionInterface|ContainerExceptionInterface $e) {
            throw new BaseException('ConfigInterface not found.'.$e->getMessage());
        }
        return parent::run($input, $output);
    }

    public function handle(): void
    {
        //获取路径
        $inputPath = Str::ucfirst(strtoLower($this->input->getOption('path')));
        //获取表名
        $table = $this->input->getArgument('table');
        if ($table === Str::plural($table)){
            $table = Str::singular($table);
        }

        $tableName = Str::studly($table);
    }

    protected function configure(): void
    {

        $this->addArgument('table', InputArgument::REQUIRED, 'Which table you want to associated with the Model.');

        $this->addOption('group', 'g', InputOption::VALUE_OPTIONAL, 'Which group you want the Model belongs to.');
        $this->addOption('auth', 'a', InputOption::VALUE_OPTIONAL, 'Do you want the model to have authentication enabled.', false);
        $this->addOption('pool', 'p', InputOption::VALUE_OPTIONAL, 'Which connection pool you want the Model use.', 'default');
        $this->addOption('path', null, InputOption::VALUE_OPTIONAL, 'The path that you want the Model file to be generated.');
        $this->addOption('force-casts', 'F', InputOption::VALUE_NONE, 'Whether force generate the casts for model.');
        $this->addOption('prefix', 'P', InputOption::VALUE_OPTIONAL, 'What prefix that you want the Model set.');
        $this->addOption('inheritance', 'i', InputOption::VALUE_OPTIONAL, 'The inheritance that you want the Model extends.');
        $this->addOption('uses', 'U', InputOption::VALUE_OPTIONAL, 'The default class uses of the Model.');
        $this->addOption('refresh-fillable', 'R', InputOption::VALUE_NONE, 'Whether generate fillable argument for model.');
        $this->addOption('table-mapping', 'M', InputOption::VALUE_OPTIONAL | InputOption::VALUE_IS_ARRAY, 'Table mappings for model.');
        $this->addOption('ignore-tables', null, InputOption::VALUE_OPTIONAL | InputOption::VALUE_IS_ARRAY, 'Ignore tables for creating models.');
        $this->addOption('with-comments', null, InputOption::VALUE_NONE, 'Whether generate the property comments for model.');
        $this->addOption('with-ide', null, InputOption::VALUE_NONE, 'Whether generate the ide file for model.');
        $this->addOption('visitors', null, InputOption::VALUE_OPTIONAL | InputOption::VALUE_IS_ARRAY, 'Custom visitors for ast traverser.');
        $this->addOption('property-case', null, InputOption::VALUE_OPTIONAL, 'Which property case you want use, 0: snake case, 1: camel case.');
    }
}