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
use Hyperf\Database\Schema\Builder;
use Hyperf\Stringable\Str;
use Kooditorm\Hyperf\Basic\Libraries\Hyperf\Database\MySqlGrammar;
use RuntimeException;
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
        $table        = (string) $this->input->getArgument('table');
        $pool         = (string) $this->input->getOption('pool');
        $prefix       = (string) $this->getOption('prefix', 'prefix', $pool, '');
        $group        = (string) ($this->input->getOption('group') ?: '');
        $pathOption   = $this->input->getOption('path');

        $baseDir      = $this->getBaseDir();
        $basePath     = $this->absolutePath((string) $this->config->get('basic.basePath', 'app'), $baseDir);
        $targetDir    = $this->resolveTargetDir($pathOption, $basePath, $baseDir);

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
            return;
        }

        $class     = Str::studly(Str::singular($pureTable));
        $functions = $this->resolveFunctions($group);
        $templates = $this->getTemplates();

        foreach ($functions as $method) {
            $method = strtolower((string) $method);
            $item   = $templates[$method] ?? null;
            if ($item === null) {
                continue;
            }

            $stubPath = $this->getStubPath((string) ($item['file'] ?? ''));
            if ($stubPath === null || ! is_file($stubPath)) {
                continue;
            }

            $dtoDir   = $targetDir . DIRECTORY_SEPARATOR . $class;
            $dtoClass = Str::studly((string) ($item['name'] ?? $method)) . 'DTO';
            $file     = $dtoDir . DIRECTORY_SEPARATOR . $dtoClass . '.php';
            $this->mkdir($file);
            file_put_contents($file, $this->buildClass($stubPath, $this->resolveNamespace($dtoDir, $basePath, $baseDir), $dtoClass, $method, $columns));
            $this->output?->writeln(sprintf('<info>DTO %s was created.</info>', $file));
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

    protected function getBaseDir(): string
    {
        $base = defined('BASE_PATH') ? (string) BASE_PATH : (string) getcwd();

        return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $base);
    }

    protected function absolutePath(string $path, string $baseDir): string
    {
        if ($path === '') {
            return $baseDir;
        }

        $path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, trim($path));
        if ($path[0] === DIRECTORY_SEPARATOR || (strlen($path) > 1 && $path[1] === ':')) {
            return $path;
        }

        return $this->joinPath($baseDir, $path);
    }

    protected function resolveTargetDir($pathOption, string $basePath, string $baseDir): string
    {
        if (is_string($pathOption) && $pathOption !== '') {
            return rtrim($this->absolutePath($pathOption, $baseDir), DIRECTORY_SEPARATOR);
        }

        return $this->joinPath($basePath, (string) $this->config->get('basic.paths.dto', 'DTO'));
    }

    protected function resolveNamespace(string $targetDir, string $basePath, string $baseDir): string
    {
        $root = trim((string) $this->config->get('basic.rootNamespace', 'App\\'), '\\');
        $relative = null;
        foreach ([$basePath, $baseDir] as $anchor) {
            $anchor = rtrim($anchor, DIRECTORY_SEPARATOR);
            if ($anchor !== '' && ($targetDir === $anchor || str_starts_with($targetDir, $anchor . DIRECTORY_SEPARATOR))) {
                $relative = trim(substr($targetDir, strlen($anchor)), DIRECTORY_SEPARATOR);
                break;
            }
        }

        if ($relative === null) {
            $relative = basename($targetDir);
        }
        $parts = $relative === ''
            ? []
            : array_map(static fn (string $part): string => Str::studly($part), explode(DIRECTORY_SEPARATOR, $relative));

        return implode('\\', array_filter([$root, ...$parts]));
    }

    protected function resolveFunctions(string $group): array
    {
        $groups = (array) $this->config->get('basic.group', []);
        if ($group === '') {
            $group = (string) ($groups[0] ?? 'defult');
        }

        $functions = (array) $this->config->get("basic.actions.{$group}", []);
        return $functions === [] ? array_keys($this->getTemplates()) : $functions;
    }

    protected function getTemplates(): array
    {
        $map = [];
        foreach ((array) $this->config->get('basic.templates', []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $method = strtolower((string) ($item['method'] ?? ''));
            if ($method !== '') {
                $map[$method] = $item;
            }
        }

        return $map;
    }

    protected function getStubPath(string $file): ?string
    {
        if ($file === '') {
            return null;
        }

        $file = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $file);
        if ($file[0] === DIRECTORY_SEPARATOR || (strlen($file) > 1 && $file[1] === ':')) {
            return $file;
        }

        return __DIR__ . '/../Stubs/DTO' . DIRECTORY_SEPARATOR . $file;
    }

    protected function buildClass(string $stubPath, string $namespace, string $dtoClass, string $method, array $columns): string
    {
        $template = file_get_contents($stubPath);
        if ($template === false) {
            throw new RuntimeException(sprintf('DTO stub [%s] was not found.', $stubPath));
        }
        $template = str_replace(["\r\n", "\r"], "\n", $template);

        [$uses, $attributes] = in_array($method, ['create', 'update'], true)
            ? $this->buildAttributes($columns, $method)
            : [[], []];

        return strtr($template, [
            '%NAMESPACE%' => $namespace,
            '%CLASS%'     => $dtoClass,
            '%USES%'      => $uses === [] ? '' : implode("\n", $uses) . "\n",
            '%ATTRIBUTE%' => implode("\n\n    ", $attributes),
        ]);
    }

    protected function buildAttributes(array $columns, string $function): array
    {
        $uses = [];
        $attributes = [];
        $needNotBlank = false;

        foreach ($columns as $column) {
            $name = (string) ($column['column_name'] ?? '');
            if ($name === '' || $this->isSystemColumn($column)) {
                continue;
            }

            $comment  = trim((string) ($column['column_comment'] ?? ''));
            $title    = $comment === '' ? $name : $comment;
            $nullable = (bool) ($column['nullable'] ?? false);
            $phpType  = $this->mapPhpType((string) ($column['data_type'] ?? 'string'));
            $required = in_array($function, ['create', 'update'], true)
                && ! $nullable
                && $this->isColumnRequired($column);

            $propertyArgs = [
                sprintf("property: '%s'", $this->escapeString($name)),
                sprintf("title: '%s'", $this->escapeString($title)),
                sprintf("type: '%s'", $this->mapSwaggerType($phpType)),
            ];
            if ($required) {
                $propertyArgs[] = sprintf("required: ['%s']", $this->escapeString($name));
            }

            $lines = ['#[Property(' . implode(', ', $propertyArgs) . ')]'];
            if ($required) {
                $needNotBlank = true;
                $lines[] = sprintf("#[NotBlank(message: '%s不能为空')]", $this->escapeString($title));
            }
            $lines[] = sprintf('public %s$%s;', $nullable ? '?' . $phpType . ' ' : $phpType . ' ', $name);
            $attributes[] = implode("\n    ", $lines);
        }

        if ($attributes !== []) {
            $uses[] = 'use Hyperf\Swagger\Annotation\Property;';
        }
        if ($needNotBlank) {
            $uses[] = 'use Kooditorm\Hyperf\Validation\Annotation\Rules\NotBlank;';
        }

        return [$uses, $attributes];
    }

    protected function isSystemColumn(array $column): bool
    {
        $name = strtolower((string) ($column['column_name'] ?? ''));
        $extra = strtolower((string) ($column['extra'] ?? ''));

        return $name === 'id'
            || in_array($name, ['created_at', 'updated_at', 'deleted_at'], true)
            || str_contains($extra, 'auto_increment');
    }

    protected function isColumnRequired(array $column): bool
    {
        $default = $column['column_default'] ?? null;

        return $default === null || $default === '';
    }

    protected function mapPhpType(string $dataType): string
    {
        return match (strtolower($dataType)) {
            'tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint' => 'int',
            'float', 'double', 'decimal' => 'float',
            'bool', 'boolean' => 'bool',
            default => 'string',
        };
    }

    protected function mapSwaggerType(string $phpType): string
    {
        return match ($phpType) {
            'int' => 'integer',
            'float' => 'number',
            'bool' => 'boolean',
            default => 'string',
        };
    }

    protected function escapeString(string $value): string
    {
        return str_replace(['\\', "'", "\r", "\n"], ['\\\\', "\\'", ' ', ' '], $value);
    }

    protected function mkdir(string $file): void
    {
        $dir = dirname($file);
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException(sprintf('Directory "%s" was not created.', $dir));
        }
    }
}
