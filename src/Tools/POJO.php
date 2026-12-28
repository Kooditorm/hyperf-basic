<?php
declare(strict_types=1);

/**
 * This file is part of Kooditorm/hyperf-basic.
 *
 * @link     https://github.com/Kooditorm/hyperf-basic
 * @contact  oswin.hu@gmail.com
 * @license  https://github.com/Kooditorm/hyperf-basic/blob/master/LICENSE
 */

namespace Kooditorm\Hyperf\Basic\Tools;

use Hyperf\Contract\ConfigInterface;
use Hyperf\Contract\ContainerInterface;
use Hyperf\Database\Connection;
use Hyperf\Database\ConnectionResolverInterface;
use Hyperf\Database\Schema\Builder;
use Hyperf\Stringable\Str;
use Kooditorm\Hyperf\Basic\Libraries\Hyperf\Database\MySqlGrammar;
use RuntimeException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class POJO
{

    protected ?ConnectionResolverInterface $resolver = null;

    protected ?ConfigInterface $config = null;


    public function __construct(protected ContainerInterface $container, protected InputInterface $input, protected OutputInterface $output)
    {
        $this->config   = $this->container->get(ConfigInterface::class);
        $this->resolver = $this->container->get(ConnectionResolverInterface::class);
    }

    /**
     * @return array
     */
    public function getParams(string $type = ''): array
    {

        $table      = (string)$this->input->getArgument('table');
        $pool       = (string)$this->input->getOption('pool');
        $prefix     = (string)$this->getOption('prefix', 'prefix', $pool, '');

        $pathOption = $this->input->getOption('path');

        $baseDir   = $this->getBaseDir();
        $basePath  = $this->absolutePath((string)$this->config->get('basic.basePath', 'app'), $baseDir);
        $targetDir = $this->resolveTargetDir($pathOption, $basePath, $baseDir, $type);

        $table     = Str::replaceFirst($prefix, '', $table);
        $pureTable = Str::after($table, '.');


        return [$table, $pool, $baseDir, $basePath, $targetDir, $pureTable];

    }


    public function getOption(string $name, string $key, string $pool = 'default', $default = null)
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


    public function getColumns(string $pool, string $table, string $pureTable): array
    {
        $builder      = $this->getSchemaBuilder($pool);
        $databaseName = Str::contains($table, '.') ? Str::before($table, '.') : null;
        $driver       = $this->resolver->connection($pool)->getConfig('driver');

        return match ($driver) {
            'pgsql' => $this->formatColumns($builder->getColumnTypeListing($table, $databaseName)),
            default => $this->formatColumns($builder->getColumnTypeListing($pureTable, $databaseName)),
        };
    }

    /**
     * 获取表备注，并过滤掉其中的「表」字
     */
    public function getTableComment(string $pool, string $table, string $pureTable): string
    {
        $conn         = $this->getConnection($pool);
        $databaseName = Str::contains($table, '.') ? Str::before($table, '.') : null;
        $tableName    = $conn->getTablePrefix().$pureTable;

        if ($conn->getConfig('driver') === 'pgsql') {
            $sql      = "select obj_description(c.oid, 'pg_class') as comment from pg_class c join pg_namespace n on n.oid = c.relnamespace where c.relname = ? and n.nspname = ?";
            $bindings = [$tableName, $databaseName ?? 'public'];
        } else {
            /** @var MySqlGrammar $grammar */
            $grammar  = $conn->getSchemaGrammar();
            $sql      = $grammar->compileTableComment();
            $bindings = [$databaseName ?? $conn->getDatabaseName(), $tableName];
        }

        $rows = $conn->select($sql, $bindings);
        if ($rows === []) {
            return '';
        }

        $row     = (array)$rows[0];
        $comment = trim((string)($row['comment'] ?? ''));

        return trim(str_replace('表', '', $comment));
    }


    public function resolveNamespace(string $targetDir, string $basePath, string $baseDir): string
    {
        $root     = trim((string)$this->config->get('basic.rootNamespace', 'App\\'), '\\');
        $relative = null;
        foreach ([$basePath, $baseDir] as $anchor) {
            $anchor = rtrim($anchor, DIRECTORY_SEPARATOR);
            if ($anchor !== '' && ($targetDir === $anchor || str_starts_with($targetDir, $anchor.DIRECTORY_SEPARATOR))) {
                $relative = trim(substr($targetDir, strlen($anchor)), DIRECTORY_SEPARATOR);
                break;
            }
        }

        if ($relative === null) {
            $relative = basename($targetDir);
        }
        $parts = $relative === ''
            ? []
            : array_map(static fn(string $part): string => Str::studly($part), explode(DIRECTORY_SEPARATOR, $relative));

        return implode('\\', array_filter([$root, ...$parts]));
    }

    public function buildClass(string $stubPath, string $namespace, string $dtoClass, array $uses, array $attributes, string $description = ''): string
    {
        $template = file_get_contents($stubPath);
        if ($template === false) {
            throw new RuntimeException(sprintf('DTO stub [%s] was not found.', $stubPath));
        }
        $template = str_replace(["\r\n", "\r"], "\n", $template);

        return strtr($template, [
            '%NAMESPACE%'   => $namespace,
            '%CLASS%'       => $dtoClass,
            '%USES%'        => $uses === [] ? '' : implode("\n", $uses)."\n",
            '%ATTRIBUTE%'   => implode("\n\n    ", $attributes),
            '%DESCRIPTION%' => str_replace(['\\', "'", "\r", "\n"], ['\\\\', "\\'", ' ', ' '], $description),
        ]);
    }

    public function mkdir(string $file): void
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException(sprintf('Directory "%s" was not created.', $dir));
        }
    }

    protected function getConnection(string $poolName): Connection
    {
        $conn = $this->resolver->connection($poolName);
        $conn->setSchemaGrammar($conn->withTablePrefix(new MySqlGrammar()));
        return $conn;
    }

    protected function getSchemaBuilder(string $poolName): Builder
    {
        return $this->getConnection($poolName)->getSchemaBuilder();
    }

    protected function formatColumns(array $columns): array
    {
        return array_map(static function ($item) {
            $item             = array_change_key_case($item, CASE_LOWER);
            $item['nullable'] = strtoupper((string)($item['is_nullable'] ?? 'NO')) === 'YES';
            return $item;
        }, $columns);
    }

    protected function getBaseDir(): string
    {
        $base = defined('BASE_PATH') ? (string)BASE_PATH : (string)getcwd();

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


    protected function resolveTargetDir($pathOption, string $basePath, string $baseDir, string $configKey = ''): string
    {
        if (is_string($pathOption) && $pathOption !== '') {
            return rtrim($this->absolutePath($pathOption, $baseDir), DIRECTORY_SEPARATOR);
        }

        $configPath = '';

        if ($configKey !== '') {
            $configPath = (string)$this->config->get($configKey, '');
        }

        return $this->joinPath($basePath, $configPath);
    }

}