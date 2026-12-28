<?php

declare(strict_types=1);

namespace App\Admin;

use App\Auth\Row;
use App\Database\Database;
use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Admin\ResourceDefinition;
use GouveaTech\Admin\ResourcePage;
use GouveaTech\Admin\ResourceRepositoryInterface;
use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\FormBuilder\Submission\ValidatedData;
use GouveaTech\Multitenant\Tenant;
use GouveaTech\Multitenant\TenantAccessGuard;
use GouveaTech\Multitenant\TenantContext;
use GouveaTech\Multitenant\TenantId;
use InvalidArgumentException;
use RuntimeException;

/**
 * Projects of one tenant. The tenant always comes from the trusted request context, never from a form or the
 * address, every statement filters by it, and each row read is checked against it once more.
 */
final class ProjectRepository implements ResourceRepositoryInterface
{
    private const SORTABLE = ['name', 'status'];

    public function __construct(private readonly Database $database)
    {
    }

    public function page(ResourceDefinition $resource, AdminRequestContext $context, GridQuery $query): ResourcePage
    {
        $tenant = $this->tenant($context);
        $where = ['tenant_id = ?'];
        $parameters = [$tenant];
        if ($query->state->search !== '') {
            $where[] = "LOWER(name) LIKE LOWER(?) ESCAPE '!'";
            $parameters[] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query->state->search) . '%';
        }
        $status = $query->state->filters['status'] ?? null;
        if (is_string($status) && $status !== '') {
            $where[] = 'status = ?';
            $parameters[] = $status;
        }
        $condition = implode(' AND ', $where);
        $connection = $this->database->connection();
        $total = Row::integer(
            $connection->fetchOne('SELECT COUNT(*) AS total FROM projects WHERE ' . $condition, $parameters) ?? [],
            'total',
        );

        // Only names from the list above and the two directions ever reach the statement.
        $order = [];
        foreach ($query->state->sort as $columnId => $direction) {
            $field = $query->definition->column((string) $columnId)?->field;
            if ($field !== null && in_array($field, self::SORTABLE, true)) {
                $order[] = $field . ($direction === 'DESC' ? ' DESC' : ' ASC');
            }
        }
        $order[] = 'id ASC';
        $perPage = max(1, $query->state->perPage);
        $page = max(1, min($query->state->page, 1_000_000));

        $rows = $connection->select(
            'SELECT id, tenant_id, name, status FROM projects WHERE ' . $condition . ' ORDER BY '
            . implode(', ', $order) . ' LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
            $parameters,
        );
        $records = array_map(fn (array $row): AdminRecord => $this->record($row, $tenant), $rows);

        return new ResourcePage($records, $total, $page, $perPage);
    }

    public function find(ResourceDefinition $resource, AdminRequestContext $context, string $id): ?AdminRecord
    {
        $tenant = $this->tenant($context);
        $key = self::key($id);
        if ($key === null) {
            return null;
        }
        $row = $this->database->connection()->fetchOne(
            'SELECT id, tenant_id, name, status FROM projects WHERE tenant_id = ? AND id = ?',
            [$tenant, $key],
        );

        return $row === null ? null : $this->record($row, $tenant);
    }

    public function create(ResourceDefinition $resource, AdminRequestContext $context, ValidatedData $data): AdminRecord
    {
        $tenant = $this->tenant($context);
        $values = self::values($data);
        $id = (string) $this->database->connection()->table('projects')->insertGetId(['tenant_id' => $tenant] + $values);

        return new AdminRecord($id, new TenantReference('integer', (string) $tenant), $values);
    }

    public function update(
        ResourceDefinition $resource,
        AdminRequestContext $context,
        string $id,
        ValidatedData $data,
    ): ?AdminRecord {
        $tenant = $this->tenant($context);
        $key = self::key($id);
        if ($key === null) {
            return null;
        }
        $values = self::values($data);
        $this->database->connection()->executeStatement(
            'UPDATE projects SET name = ?, status = ? WHERE tenant_id = ? AND id = ?',
            [$values['name'], $values['status'], $tenant, $key],
        );

        // Read back instead of counting affected rows: MySQL reports zero when nothing changed.
        return $this->find($resource, $context, $id);
    }

    public function delete(ResourceDefinition $resource, AdminRequestContext $context, string $id): bool
    {
        $tenant = $this->tenant($context);
        $key = self::key($id);

        return $key !== null && $this->database->connection()->executeStatement(
            'DELETE FROM projects WHERE tenant_id = ? AND id = ?',
            [$tenant, $key],
        ) === 1;
    }

    /** @return array{total: int, active: int} */
    public function counts(TenantReference $reference): array
    {
        $row = $this->database->connection()->fetchOne(
            "SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) AS active "
            . 'FROM projects WHERE tenant_id = ?',
            [self::integerTenant($reference)],
        ) ?? [];

        return ['total' => Row::integer($row, 'total'), 'active' => Row::integer($row, 'active')];
    }

    private function tenant(AdminRequestContext $context): int
    {
        $tenant = $context->authorization->tenant;
        if ($tenant === null) {
            throw new RuntimeException('Projects cannot be read without a tenant.');
        }

        return self::integerTenant($tenant);
    }

    private static function integerTenant(TenantReference $tenant): int
    {
        if ($tenant->type !== 'integer') {
            throw new RuntimeException('This application identifies tenants by integers.');
        }

        return (int) $tenant->value;
    }

    /** @param array<array-key, mixed> $row */
    private function record(array $row, int $tenant): AdminRecord
    {
        $owner = TenantId::fromInteger(Row::integer($row, 'tenant_id'));
        (new TenantAccessGuard())->assertBelongsToTenant(
            new TenantContext(new Tenant(TenantId::fromInteger($tenant))),
            $owner,
        );

        return new AdminRecord(
            (string) Row::integer($row, 'id'),
            TenantReference::fromMultitenantId($owner),
            ['name' => Row::string($row, 'name'), 'status' => Row::string($row, 'status')],
        );
    }

    private static function key(string $id): ?int
    {
        return preg_match('/\A[1-9][0-9]{0,17}\z/D', $id) === 1 ? (int) $id : null;
    }

    /** @return array{name: string, status: string} */
    private static function values(ValidatedData $data): array
    {
        $name = $data->string('name');
        $status = $data->string('status');
        if ($name === null || trim($name) === '' || !in_array($status, ['active', 'archived'], true)) {
            throw new InvalidArgumentException('The project data is invalid.');
        }

        return ['name' => trim($name), 'status' => $status];
    }
}
