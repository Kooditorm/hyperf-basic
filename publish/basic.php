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
    'actions'       => [
        'admin' => ['index', 'show', 'create', 'update', 'remove']
    ],


    // 模板映射：name 为 DTO 名称后缀，method 对应 actions 中的动作，file 为模板文件
    'templates' => [
        ['name' => 'list',   'method' => 'index',  'file' => 'index.stub'],
        ['name' => 'info',   'method' => 'show',   'file' => 'show.stub'],
        ['name' => 'create', 'method' => 'create', 'file' => 'create.stub'],
        ['name' => 'update', 'method' => 'update', 'file' => 'update.stub'],
        ['name' => 'remove', 'method' => 'remove', 'file' => 'remove.stub'],
    ]
];