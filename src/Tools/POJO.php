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
use Psr\Container\ContainerInterface as PsrContainerInterface;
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


    public function __construct(protected ContainerInterface|PsrContainerInterface $container, protected InputInterface $input, protected OutputInterface $output)
    {
        $this->config   = $this->container->get(ConfigInterface::class);
        $this->resolver = $this->container->get(ConnectionResolverInterface::class);
    }

    /**
     * 读取当前命令 configure() 定义的全部参数与选项值，并补充路径、表名等派生信息
     *
     * @return array<string, mixed>
     */
    public function getParams(string $type = ''): array
    {
        $options = $this->input->getOptions();
        $pool    = (string)($options['pool'] ?? '') ?: 'default';

        foreach ($options as $name => $value) {
            if (!$this->isNonInputValue($value)) {
                continue;
            }
            $options[$name] = $this->config->get(
                "databases.{$pool}.".str_replace('-', '_', $name),
                $value
            );
        }

        $params     = array_merge($this->input->getArguments(), $options);
        $table      = (string)($params['table'] ?? '');
        $prefix     = (string)($params['prefix'] ?? '');
        $pathOption = $params['path'] ?? null;

        $baseDir   = $this->getBaseDir();
        $basePath  = $this->absolutePath((string)$this->config->get('basic.basePath', 'app'), $baseDir);
        $targetDir = $this->resolveTargetDir($pathOption, $basePath, $baseDir, $type);

        $table     = Str::replaceFirst($prefix, '', $table);
        $pureTable = Str::after($table, '.');

        return array_merge($params, [
            'table'     => $table,
            'pool'      => $pool,
            'baseDir'   => $baseDir,
            'basePath'  => $basePath,
            'targetDir' => $targetDir,
            'pureTable' => $pureTable,
        ]);
    }

    /**
     * 判断选项是否未通过命令行显式传入（回退到连接池配置的哨兵值）
     */
    protected function isNonInputValue(mixed $value): bool
    {
        return $value === null || $value === false || $value === [];
    }

    public function getOption(string $name, string $key, string $pool = 'default', $default = null)
    {
        $result = $this->input->getOption($name);

        if ($this->isNonInputValue($result)) {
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

    public function buildClass(string $stubPath, array $replace = []): string
    {
        $template = file_get_contents($stubPath);
        if ($template === false) {
            throw new RuntimeException(sprintf('DTO stub [%s] was not found.', $stubPath));
        }
        $template = str_replace(["\r\n", "\r"], "\n", $template);

        $uses        = (array)($replace['uses'] ?? []);
        $attributes  = (array)($replace['attributes'] ?? []);
        $description = (string)($replace['description'] ?? '');
        $ref         = (string)($replace['ref'] ?? '');

        $map = [
            '%NAMESPACE%'   => (string)($replace['namespace'] ?? ''),
            '%CLASS%'       => (string)($replace['dtoClass'] ?? ''),
            '%USES%'        => $uses === [] ? '' : implode("\n", $uses)."\n",
            '%ATTRIBUTE%'   => implode("\n\n    ", $attributes),
            '%DESCRIPTION%' => $this->escapeString($description),
            '%REF%'         => $ref,
        ];

        foreach ($replace as $key => $value) {
            if (is_string($key) && str_starts_with($key, '%') && str_ends_with($key, '%')) {
                $map[$key] = is_array($value) ? implode("\n", $value) : (string)$value;
            }
        }

        return strtr($template, $map);
    }

    public function escapeString(string $value): string
    {
        return str_replace(['\\', "'", "\r", "\n"], ['\\\\', "\\'", ' ', ' '], $value);
    }


    public function mapPhpType(string $dataType): string
    {
        return match (strtolower($dataType)) {
            'tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint' => 'int',
            'float', 'double', 'decimal' => 'float',
            'bool', 'boolean' => 'bool',
            default => 'string',
        };
    }

    public function mapSwaggerType(string $phpType): string
    {
        return match ($phpType) {
            'int' => 'integer',
            'float' => 'number',
            'bool' => 'boolean',
            default => 'string',
        };
    }

    public function mkdir(string $file): void
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException(sprintf('Directory "%s" was not created.', $dir));
        }
    }


    public function getBaseDir(): string
    {
        $base = defined('BASE_PATH') ? (string)BASE_PATH : (string)getcwd();

        return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $base);
    }


    public function absolutePath(string $path, string $baseDir): string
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


    public function resolveTargetDir($pathOption, string $basePath, string $baseDir, string $configKey = ''): string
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

    protected function getConnection(string $poolName)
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



}