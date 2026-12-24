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
use Hyperf\Database\Commands\ModelOption;
use Hyperf\Database\ConnectionResolverInterface;
use Hyperf\Database\Schema\Builder;
use Hyperf\Stringable\Str;
use Kooditorm\Hyperf\Basic\Libraries\Hyperf\Database\MySqlGrammar;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class DTOCommand extends Command
{
    protected ?ConnectionResolverInterface $resolver = null;

    protected ?ConfigInterface $config = null;

    public function __construct(protected ContainerInterface $container)
    {
        parent::__construct('gen:dto');
        $this->setDescription('Create new DTO classes.');
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        $this->resolver = $this->container->get(ConnectionResolverInterface::class);
        $this->config   = $this->container->get(ConfigInterface::class);
        return parent::run($input, $output);
    }

    public function handle(): void
    {
        $table        = $this->input->getArgument('table');
        $pool         = $this->input->getOption('pool');
        $prefix       = $this->getOption('prefix', 'prefix', $pool, '');
        $path = $this->input->getOption('path');
        if (is_null($path)) {
            $path = $this->joinPath(
                (string) $this->config->get('basic.basePath', 'app'),
                (string) $this->config->get('basic.paths.dto', 'DTO')
            );
        } else {
            $path = $this->joinPath((string) $path);
        }

        $options = new ModelOption();
        $options->setPool($path)
            ->setPath($path)
            ->setPrefix($prefix);


        $builder      = $this->getSchemaBuilder($pool);
        $table        = Str::replaceFirst($prefix, '', $table);
        $pureTable    = Str::after($table, '.');
        $databaseName = Str::contains($table, '.') ? Str::before($table, '.') : null;
        $driver       = $this->resolver->connection($pool)->getConfig('driver');
        $columns      = match ($driver) {
            'pgsql' => $this->formatColumns($builder->getColumnTypeListing($table, $databaseName)),
            default => $this->formatColumns($builder->getColumnTypeListing($pureTable, $databaseName)),
        };

        if (empty($columns)) {
            $this->output?->error(
                sprintf('Query columns are empty, maybe the table `%s` does not exist. You can check it in the database.', $table)
            );
        }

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


    protected function configure(): void
    {
        $this->addArgument('table', InputArgument::REQUIRED, 'Which table you want to associated with the Model.');

        $this->addOption('group', 'g', InputOption::VALUE_OPTIONAL, 'Which group you want the Model belongs to.');
        $this->addOption('pool', 'p', InputOption::VALUE_OPTIONAL, 'Which connection pool you want the Model use.', 'default');
        $this->addOption('prefix', 'P', InputOption::VALUE_OPTIONAL, 'What prefix that you want the Model set.');
        $this->addOption('path', null, InputOption::VALUE_OPTIONAL, 'The path that you want the Model file to be generated.');
    }


    protected function getSchemaBuilder(string $poolName): Builder
    {
        $conn = $this->resolver->connection($poolName);
        $conn->setSchemaGrammar($conn->withTablePrefix(new MySqlGrammar()));
        return $conn->getSchemaBuilder();
    }


    protected function joinPath(string ...$paths): string
    {
        $parts = [];
        foreach ($paths as $index => $path) {
            $path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, trim($path));
            $path = $index === 0 ? rtrim($path, DIRECTORY_SEPARATOR) : trim($path, DIRECTORY_SEPARATOR);
            if ($path !== '') {
                $parts[] = $path;
            }
        }

        return implode(DIRECTORY_SEPARATOR, $parts);
    }

    protected function formatColumns(array $columns): array
    {
        return array_map(function ($item) {
            $item             = array_change_key_case($item, CASE_LOWER);
            $item['nullable'] = strtoupper((string)($item['is_nullable'] ?? 'NO')) === 'YES';
            return $item;
        }, $columns);
    }
}