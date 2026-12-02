<?php

declare(strict_types=1);

/**
 * This file is part of Kooditorm/hyperf-basic.
 *
 * @link     https://github.com/Kooditorm/hyperf-basic
 * @contact  oswin.hu@gmail.com
 * @license  https://github.com/Kooditorm/hyperf-basic/blob/master/LICENSE
 */

namespace Kooditorm\Hyperf\Basic\DTO;

use Hyperf\Swagger\Annotation\Property;
use Hyperf\Swagger\Annotation\Schema;
use Kooditorm\Hyperf\Basic\AbstractBaseDTO;
use Kooditorm\Hyperf\Validation\Annotation\Rules\DateFormat;

#[Schema(title: 'ListsDTO')]
class ListsDTO extends AbstractBaseDTO
{
    #[Property(property: 'keyword', title: '关键词', type: 'string')]
    public string $keyword;

    #[Property(property: 'page', title: '页码', type: 'int')]
    public int $page = 1;

    #[Property(property: 'page_size', title: '每页条数', type: 'int')]
    public int $page_size = 10;

    #[Property(property: 'start_time', title: '开始时间', type: 'string')]
    #[DateFormat('Y-m-d H:i:s')]
    public string $start_time;

    #[Property(property: 'end_time', title: '结束时间', type: 'string')]
    #[DateFormat('Y-m-d H:i:s')]
    public string $end_time;
}