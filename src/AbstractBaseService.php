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

use Hyperf\Database\Model\Collection;
use Hyperf\Database\Model\Model;
use Kooditorm\Hyperf\Basic\DTO\CreateDTO;
use Kooditorm\Hyperf\Basic\DTO\DeleteDTO;
use Kooditorm\Hyperf\Basic\DTO\InfoDTO;
use Kooditorm\Hyperf\Basic\DTO\ListsDTO;
use Kooditorm\Hyperf\Basic\DTO\UpdateDTO;
use Kooditorm\Repository\Exceptions\RepositoryException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;

abstract class AbstractBaseService
{

    public function __construct(protected AbstractBaseRepository $repository)
    {

    }

    /**
     * @param  ListsDTO  $listsDTO
     * @return array
     * @throws RepositoryException
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function lists(ListsDTO $listsDTO): array
    {
        $params = $listsDTO->toArray();
        return $this->repository->paginate((int)($params['page_size'] ?? 10));
    }


    /**
     * @param  InfoDTO  $infoDTO
     * @return array
     * @throws RepositoryException
     */
    public function info(InfoDTO $infoDTO): array
    {
        $params = $infoDTO->toArray();
        return $this->repository->find($params['id']);
    }

    /**
     * @param  CreateDTO  $dto
     * @param  bool  $state  true 返回操作状态，false 返回新增数据
     * @return array|bool
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws RepositoryException
     */
    public function create(CreateDTO $dto, bool $state = true): array|bool
    {
        $result = $this->repository->create($dto->toArray());

        if ($state === false) {
            if ($result instanceof Collection || $result instanceof Model) {
                $result = $result->toArray();
            }

            return $result;
        }

        return $result instanceof Model ? $result->exists : !empty($result);
    }


    /**
     * @param  UpdateDTO  $dto
     * @param  bool  $state
     * @return array|bool
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws RepositoryException
     */
    public function update(UpdateDTO $dto, bool $state = true): array|bool
    {
        $data = $dto->toArray();
        if (empty($data['id'])) {
            throw new RuntimeException('id不能为空');
        }

        $result = $this->repository->update($data, $dto['id']);

        if ($state === false) {
            if ($result instanceof Collection || $result instanceof Model) {
                $result = $result->toArray();
            }

            return $result;
        }

        return $result instanceof Model ? $result->wasChanged() : !empty($result);
    }

    /**
     * @param  DeleteDTO  $dto
     * @return bool
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws RepositoryException
     */
    public function delete(DeleteDTO $dto): bool
    {
        $data = $dto->toArray();
        if (empty($data['id'])) {
            throw new RuntimeException('id不能为空');
        }
        return $this->repository->delete($data['id']);
    }
}
