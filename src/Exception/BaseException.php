<?php
declare(strict_types=1);

/**
 * This file is part of Kooditorm/hyperf-basic.
 *
 * @link     https://github.com/Kooditorm/hyperf-basic
 * @contact  oswin.hu@gmail.com
 * @license  https://github.com/Kooditorm/hyperf-basic/blob/master/LICENSE
 */

namespace Kooditorm\Hyperf\Basic\Exception;


use Exception;
use Throwable;

class BaseException extends Exception
{

    public function __construct(mixed $enum, string $message = '', ?Throwable $previous = null)
    {
        $code = 0;
        if (is_object($enum)) {
            try {
                $code = $enum->value;
                $message = is_callable([$enum, 'getMessage'])
                    ? (string)$enum->getMessage()
                    : (string)$enum::getMessage($enum->value);
            } catch (Exception $e) {
                $code = $e->getCode();
                $message = $e->getMessage();
            }
        }
        parent::__construct($message, $code, $previous);
    }
}