<?php

declare(strict_types=1);

namespace App\Admin;

use GouveaTech\Admin\AdminDashboardProviderInterface;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Dashboards\Dashboard;
use GouveaTech\Dashboards\KpiCard;
use RuntimeException;

/** The first page of the Admin area: numbers of the current tenant only. */
final class ProjectDashboard implements AdminDashboardProviderInterface
{
    public function __construct(private readonly ProjectRepository $projects)
    {
    }

    public function dashboard(AdminRequestContext $context): Dashboard
    {
        $tenant = $context->authorization->tenant ?? throw new RuntimeException('The dashboard needs a tenant.');
        $counts = $this->projects->counts($tenant);

        return new Dashboard('Visão geral', [
            new KpiCard('Projetos', (string) $counts['total'], 'Total desta organização'),
            new KpiCard('Projetos ativos', (string) $counts['active'], 'Com status ativo'),
        ]);
    }
}
