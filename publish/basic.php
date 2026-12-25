<?php
declare(strict_types=1);

/**
 * This file is part of Kooditorm/hyperf-basic.
 *
 * @link     https://github.com/Kooditorm/hyperf-basic
 * @contact  oswin.hu@gmail.com
 * @license  https://github.com/Kooditorm/hyperf-basic/blob/master/LICENSE
 */
return [
    'basePath'      => 'app',
    'group'         => ['admin', 'api'],
    'rootNamespace' => 'App\\',
    'paths'         => [
        'models'       => 'Entities',
        'repositories' => 'Repositories',
        'services'     => 'Services',
        'controllers'  => 'Controllers',
        'dto'          => 'DTO',
        'vo'           => 'VO',
        'enums'        => 'Enums',
    ],

    // 按分组配置默认生成的接口动作（对应 create/index/update/remove 等 DTO 模板）
    'actions' => [
        'admin' => [
            'index',
            'show',
            'create',
            'update',
            'remove'
        ]
    ]
];