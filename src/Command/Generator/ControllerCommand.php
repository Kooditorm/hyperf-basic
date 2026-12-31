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

class ControllerCommand extends Command
{
    protected ?ConnectionResolverInterface $resolver = null;

    protected ?ConfigInterface $config = null;

    protected POJO $pojo;

    public function __construct(protected ContainerInterface $container)
    {
        parent::__construct('make:controller');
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
        [
            'table'     => $table,
            'pool'      => $pool,
            'group'     => $group,
            'baseDir'   => $baseDir,
            'basePath'  => $basePath,
            'targetDir' => $targetDir,
            'pureTable' => $pureTable,
        ] = $this->pojo->getParams('basic.paths.controller');

        $group = strtolower(trim((string)($group ?: '')));

        $targetDir = !empty($group) ? $targetDir.DIRECTORY_SEPARATOR.Str::studly($group) : $targetDir;

        $stubPath = $this->getStubPath('controller.stub');
        if ($stubPath === null || !is_file($stubPath)) {
            $this->output?->error(sprintf('Controller stub [%s] was not found.', $stubPath ?? ''));
            return;
        }

        $class       = Str::studly(Str::singular($pureTable));
        $description = $this->pojo->getTableComment($pool, $table, $pureTable);
        if ($description === '') {
            $description = $class;
        }

        $templates = $this->getTemplates();
        $actions   = $this->resolveFunctions($group);

        $swaggerSer   = $this->resolveSwaggerSer($group);
        $prefix       = $this->resolvePrefix($group, $pureTable);
        $serviceDir   = $this->pojo->resolveTargetDir(null, $basePath, $baseDir, 'basic.paths.service');
        $serviceClass = $class.'Service';
        $serviceVar   = Str::camel($class).'Service';
        $serviceNs    = $this->pojo->resolveNamespace($serviceDir, $basePath, $baseDir);
        $dtoNs        = $this->pojo->resolveNamespace(
            $this->pojo->resolveTargetDir(null, $basePath, $baseDir, 'basic.paths.dto').DIRECTORY_SEPARATOR.$class,
            $basePath,
            $baseDir
        );
        $voNs         = $this->pojo->resolveNamespace(
            $this->pojo->resolveTargetDir(null, $basePath, $baseDir, 'basic.paths.vo').DIRECTORY_SEPARATOR.$class,
            $basePath,
            $baseDir
        );


        $uses = [
            'use Hyperf\HttpServer\Annotation\Controller;',
            'use '.$serviceNs.'\\'.$serviceClass.';',
        ];

        if (!empty($swaggerSer)) {
            $uses[] = 'use Kooditorm\Hyperf\Basic\Annotations\Swagger\SwaggerService;';
        }

        $functions = [];
        $meta      = $this->getMethodMeta();

        foreach ($actions as $action) {
            $item = $templates[$action] ?? null;
            if ($item === null || !isset($meta[$action])) {
                continue;
            }

            $dtoClass = Str::studly((string)($item['name'] ?? $action)).'DTO';
            $method   = $this->buildMethod(
                $action,
                $meta[$action],
                $class,
                $description,
                $dtoClass,
                $voNs,
                $serviceVar,
                $prefix,
                (string)($item['operationId'] ?? '')
            );
            if ($method === null) {
                continue;
            }

            [$methodUses, $methodCode] = $method;
            $uses[]      = 'use '.$dtoNs.'\\'.$dtoClass.';';
            $uses        = array_merge($uses, $methodUses);
            $functions[] = $methodCode;
        }

        $controllerClass = $class.'Controller';
        $file            = $targetDir.DIRECTORY_SEPARATOR.$controllerClass.'.php';
        $uses            = array_values(array_unique($uses));
        sort($uses);

        $this->pojo->mkdir($file);
        $codes = $this->pojo->buildClass($stubPath, [
            'namespace'       => $this->pojo->resolveNamespace($targetDir, $basePath, $baseDir),
            'dtoClass'        => $controllerClass,
            'uses'            => $uses,
            '%SWAGGER_SER%'   => $swaggerSer,
            '%SERVICE_CLASS%' => $serviceClass,
            '%SERVICE_VAR%'   => $serviceVar,
            '%FUNCTIONS%'     => implode("\n\n", $functions),
        ]);

        file_put_contents($file, $codes);
        $this->output?->writeln(sprintf('<info>Controller %s was created.</info>', $file));
    }

    protected function configure(): void
    {
        $this->addArgument('table', InputArgument::REQUIRED, 'Which table you want to associated with the Controller.');

        $this->addOption('group', 'g', InputOption::VALUE_OPTIONAL, 'Which group you want the Controller belongs to.');
        $this->addOption('pool', 'p', InputOption::VALUE_OPTIONAL, 'Which connection pool you want the Controller use.', 'default');
        $this->addOption('prefix', 'P', InputOption::VALUE_OPTIONAL, 'What prefix that you want the table set.');
        $this->addOption('path', null, InputOption::VALUE_OPTIONAL, 'The path that you want the Controller file to be generated.');
    }

    protected function resolveFunctions(string $group): array
    {
        return (array)$this->config->get("basic.actions.{$group}", []);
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

    protected function getMethodMeta(): array
    {
        return [
            'index'  => [
                'swagger'  => 'Post',
                'path'     => 'index',
                'service'  => 'lists',
                'summary'  => '{desc}列表',
                'response' => 'paginate'
            ],
            'info'   => [
                'swagger'  => 'Post',
                'path'     => 'info',
                'service'  => 'info',
                'summary'  => '{desc}详情',
                'response' => 'vo'
            ],
            'create' => [
                'swagger'  => 'Post',
                'path'     => 'create',
                'service'  => 'create',
                'summary'  => '创建{desc}',
                'response' => 'bool'
            ],
            'update' => [
                'swagger'  => 'Post',
                'path'     => 'update',
                'service'  => 'update',
                'summary'  => '更新{desc}',
                'response' => 'bool'
            ],
            'remove' => [
                'swagger'  => 'Post',
                'path'     => 'remove',
                'service'  => 'remove',
                'summary'  => '删除{desc}',
                'response' => 'bool'
            ],
        ];
    }


    protected function resolvePrefix(string $group, string $pureTable): string
    {
        $uri = Str::snake(Str::singular($pureTable));
        $group = trim($group, '/');

        return $group === '' ? '/'.$uri : '/'.$group.'/'.$uri;
    }



    protected function resolveSwaggerSer(string $group): string
    {
        return $group === '' ? '' : "#[SwaggerService('".$group."')]";
    }

    protected function buildMethod(
        string $action,
        array $meta,
        string $class,
        string $description,
        string $dtoClass,
        string $voNamespace,
        string $serviceVar,
        string $prefix,
        string $operationId = ''
    ): ?array {
        $swaggerAnnotation = (string)$meta['swagger'];
        $uses              = [
            'use Hyperf\Swagger\Annotation\\'.$swaggerAnnotation.';',
            'use Hyperf\Swagger\Annotation\RequestBody;',
            'use Hyperf\Swagger\Annotation\JsonContent;',
            'use Kooditorm\Hyperf\Basic\Annotations\Swagger\ResultResponse;',
            'use Kooditorm\Hyperf\Validation\Annotation\Validated;',
            'use Kooditorm\Hyperf\Basic\Result;',
        ];

        $responseType = (string)$meta['response'];
        $voClass      = match ($responseType) {
            'paginate' => $class.'PaginateVO',
            'vo' => $class.'VO',
            default => '',
        };

        if ($voClass !== '') {
            $uses[] = 'use '.$voNamespace.'\\'.$voClass.';';
        }

        $summary     = str_replace('{desc}', $this->pojo->escapeString($description), (string)$meta['summary']);
        $tag         = $this->pojo->escapeString($description);
        $path        = $prefix.'/'.$meta['path'];
        $operationId = $operationId !== ''
            ? $this->pojo->escapeString($operationId)
            : Str::camel($class).Str::studly($action);

        $attributes = [
            sprintf(
                "    #[%s(path: '%s', operationId: '%s', summary: '%s', tags: ['%s'])]",
                $swaggerAnnotation,
                $path,
                $operationId,
                $summary,
                $tag
            ),
            sprintf('    #[RequestBody(content: new JsonContent(ref: %s::class))]', $dtoClass),
            $voClass !== ''
                ? sprintf('    #[ResultResponse(new Result(data: new %s()))]', $voClass)
                : '    #[ResultResponse(new Result())]',
            '    #[Validated]',
        ];

        $call = sprintf('$this->%s->%s($dto)', $serviceVar, $meta['service']);
        $body = $voClass !== '' ? sprintf('new %s(%s)', $voClass, $call) : $call;

        $methodCode = implode("\n", $attributes)."\n"
            .sprintf(
                "    public function %s(%s \$dto): Result\n    {\n        return \$this->success(%s);\n    }",
                $action,
                $dtoClass,
                $body
            );

        return [$uses, $methodCode];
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

        return __DIR__.'/../Stubs/controller'.DIRECTORY_SEPARATOR.$file;
    }
}
