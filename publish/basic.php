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
    'basePath'      => BASE_PATH.'/app',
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

    'defaultFunction' => [
        'admin' => [
            'index',
            'show',
            'create',
            'update',
            'remove'
        ]
    ]
];