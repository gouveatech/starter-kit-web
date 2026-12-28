<?php

declare(strict_types=1);

namespace App\Admin;

use Closure;
use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Admin\ResourceDefinition;
use GouveaTech\Admin\ResourcePage;
use GouveaTech\Admin\ResourceRepositoryInterface;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\FormBuilder\Submission\ValidatedData;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * GouveaTech Admin answers its own 500 page and keeps the failure to itself. This records it first, so a broken
 * query is visible in the log.
 */
final class LoggedResourceRepository implements ResourceRepositoryInterface
{
    public function __construct(
        private readonly ResourceRepositoryInterface $repository,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function page(ResourceDefinition $resource, AdminRequestContext $context, GridQuery $query): ResourcePage
    {
        return $this->logged(fn (): ResourcePage => $this->repository->page($resource, $context, $query));
    }

    public function find(ResourceDefinition $resource, AdminRequestContext $context, string $id): ?AdminRecord
    {
        return $this->logged(fn (): ?AdminRecord => $this->repository->find($resource, $context, $id));
    }

    public function create(ResourceDefinition $resource, AdminRequestContext $context, ValidatedData $data): AdminRecord
    {
        return $this->logged(fn (): AdminRecord => $this->repository->create($resource, $context, $data));
    }

    public function update(
        ResourceDefinition $resource,
        AdminRequestContext $context,
        string $id,
        ValidatedData $data,
    ): ?AdminRecord {
        return $this->logged(fn (): ?AdminRecord => $this->repository->update($resource, $context, $id, $data));
    }

    public function delete(ResourceDefinition $resource, AdminRequestContext $context, string $id): bool
    {
        return $this->logged(fn (): bool => $this->repository->delete($resource, $context, $id));
    }

    /**
     * @template T
     * @param Closure(): T $operation
     * @return T
     */
    private function logged(Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (Throwable $failure) {
            $this->logger->error('Admin persistence failed.', ['exception' => $failure]);

            throw $failure;
        }
    }
}
