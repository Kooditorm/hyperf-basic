<?php
declare(strict_types=1);

/**
 * This file is part of Kooditorm/hyperf-basic.
 *
 * @link     https://github.com/Kooditorm/hyperf-basic
 * @contact  oswin.hu@gmail.com
 * @license  https://github.com/Kooditorm/hyperf-basic/blob/master/LICENSE
 */

namespace Kooditorm\Hyperf\Basic\VO;

use Kooditorm\Hyperf\Basic\AbstractBaseVo;
use Hyperf\Swagger\Annotation as OA;
use Kooditorm\Hyperf\Basic\Annotations\MapFrom;

class AbstractPaginateVo extends AbstractBaseVo
{
    #[OA\Property(description: '总数', type: 'int')]
    public int $total = 1;

    #[OA\Property(description: '当前页', type: 'int')]
    #[MapFrom('current_page')]
    public int $page;

    #[OA\Property(description: '末页', type: 'int')]
    public int $last_page;

    #[OA\Property(description: '每页条数', type: 'int')]
    public int $per_page;


    public array $data = [];
}