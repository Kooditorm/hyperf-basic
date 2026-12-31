<?php

declare(strict_types=1);

/**
 * This file is part of Kooditorm/hyperf-basic.
 *
 * @link     https://github.com/Kooditorm/hyperf-basic
 * @contact  oswin.hu@gmail.com
 * @license  https://github.com/Kooditorm/hyperf-basic/blob/master/LICENSE
 */

namespace Kooditorm\Hyperf\Basic;

use Hyperf\Swagger\Generator as HyperfGenerator;
use Kooditorm\Hyperf\Basic\Command\GenerateCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\ControllerCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\DTOCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\EnumCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\ModelCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\RepositoryCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\ServiceCommand;
use Kooditorm\Hyperf\Basic\Command\Generator\VOCommand;
use Kooditorm\Hyperf\Basic\Swagger\Generator;

class ConfigProvider
{
    public function __invoke(): array
    {
        $langPath = BASE_PATH.'/storage/languages';

        return [
            'dependencies' => [
                HyperfGenerator::class => Generator::class,
            ],
            'commands'     => [
                GenerateCommand::class,
                ControllerCommand::class,
                ModelCommand::class,
                RepositoryCommand::class,
                ServiceCommand::class,
                DTOCommand::class,
                VOCommand::class,
                EnumCommand::class,
            ],
            'annotations'  => [
                'scan' => [
                    'paths' => [
                        __DIR__
                    ]
                ]
            ],
            'publish'      => [
                [
                    'id'          => 'config',
                    'description' => 'The config of swagger.',
                    'source'      => __DIR__.'/../publish/swagger.php',
                    'destination' => BASE_PATH.'/config/autoload/swagger.php'
                ],
                [
                    'id' => 'zh_CN',
                    'description' => 'The message bag for basic.',
                    'source' => __DIR__ . '/../publish/lang/zh_CN/result.php',
                    'destination' => $langPath . '/zh_CN/result.php',
                ],
                [
                    'id' => 'en',
                    'description' => 'The message bag for basic.',
                    'source' => __DIR__ . '/../publish/lang/en/result.php',
                    'destination' => $langPath . '/en/result.php',
                ],
                [
                    'id' => 'basic',
                    'description' => 'The config of basic.',
                    'source' => __DIR__ . '/../publish/basic.php',
                    'destination' => BASE_PATH . '/config/autoload/basic.php',
                ]
            ]
        ];
    }
}