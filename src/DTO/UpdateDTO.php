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
use Kooditorm\Hyperf\Basic\AbstractBaseDTO;
use Kooditorm\Hyperf\Validation\Annotation\Rules\NotBlank;

abstract class UpdateDTO extends AbstractBaseDTO
{
    #[Property(property: 'id', title: 'ID', required: ['id'], type: 'integer')]
    #[NotBlank(message: 'id不能空')]
    public int $id;
}