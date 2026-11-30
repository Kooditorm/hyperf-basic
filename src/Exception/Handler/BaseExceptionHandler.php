<?php
declare(strict_types=1);

/**
 * This file is part of Kooditorm/hyperf-basic.
 *
 * @link     https://github.com/Kooditorm/hyperf-basic
 * @contact  oswin.hu@gmail.com
 * @license  https://github.com/Kooditorm/hyperf-basic/blob/master/LICENSE
 */

namespace Kooditorm\Hyperf\Basic\Exception\Handler;

use Hyperf\Codec\Json;
use Hyperf\ExceptionHandler\ExceptionHandler;
use Hyperf\HttpMessage\Stream\SwooleStream;
use Kooditorm\Hyperf\Auth\Exceptions\AuthenticationException;
use Kooditorm\Hyperf\Basic\Exception\BaseException;
use Kooditorm\Hyperf\Validation\Exception\ValidationException;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;
use Hyperf\ExceptionHandler\Annotation\ExceptionHandler as RegisterHandler;

#[RegisterHandler(server: 'http')]
class BaseExceptionHandler extends ExceptionHandler
{

    public function handle(Throwable $throwable, ResponseInterface $response): MessageInterface|ResponseInterface
    {
        print_r('BaseExceptionHandler');
        if ($throwable instanceof BaseException) {
            return $response->withStatus(200)->withHeader('Content-Type', 'application/json')->withBody(new SwooleStream(Json::encode([
                'code' => $throwable->getCode(),
                'message' => $throwable->getMessage()
            ])));
        }
        if ($throwable instanceof ValidationException) {
            return $response->withStatus(200)->withHeader('Content-Type', 'application/json')->withBody(new SwooleStream(Json::encode([
                'code' => $throwable->getCode(),
                'message' => $throwable->getMessage()
            ])));
        }
        if ($throwable instanceof AuthenticationException)
        return $response;
    }

    public function isValid(Throwable $throwable): bool
    {
        return true;
    }
}