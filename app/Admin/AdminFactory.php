<?php

declare(strict_types=1);

namespace App\Admin;

use GouveaTech\Admin\AdminAuthorization;
use GouveaTech\Admin\AdminKernel;
use GouveaTech\Admin\AdminPanelDefinition;
use GouveaTech\Admin\NavigationGroup;
use GouveaTech\Admin\NavigationItem;
use GouveaTech\Admin\ResourceDefinition;
use GouveaTech\Admin\ResourceRegistry;
use GouveaTech\Authorization\Contract\AuthorizationManagerInterface;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Request\AuthorizationResourceScope;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\FormBuilder\Definition\Form;
use GouveaTech\FormBuilder\Definition\FormDefinition;
use GouveaTech\FormBuilder\Field;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Ui\Theme\ThemeMode;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Log\LoggerInterface;

/** Declares the Admin area. A new resource is a repository, a grid, two forms and a navigation item. */
final class AdminFactory
{
    public const STYLESHEET = '/admin-assets/stylesheet';

    private const STATUSES = ['active' => 'Ativo', 'archived' => 'Arquivado'];

    public function __construct(
        private readonly AdminContextResolver $contexts,
        private readonly AuthorizationManagerInterface $authorization,
        private readonly \App\Auth\AccessProvider $membership,
        private readonly ProjectRepository $projects,
        private readonly ResponseFactoryInterface $responses,
        private readonly ConfigRepository $configuration,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** The CSRF protector is bound to the session of the request, so the kernel is built for each one. */
    public function kernel(CsrfProtector $csrf): AdminKernel
    {
        $name = mb_strcut($this->configuration->string('app.name') ?? 'Admin', 0, 100, 'UTF-8');
        $panel = new AdminPanelDefinition(
            $name,
            $name,
            '/admin',
            ThemeMode::Auto,
            [new NavigationGroup('Operação', [
                new NavigationItem('dashboard', 'Visão geral', '/admin', new PermissionName('admin.dashboard')),
                new NavigationItem('projects', 'Projetos', '/admin/projects', resourceId: 'projects'),
            ])],
            new PermissionName('admin.dashboard'),
            new ProjectDashboard($this->projects),
            stylesheetHref: self::STYLESHEET,
        );

        return new AdminKernel(
            $panel,
            new ResourceRegistry([$this->projects()]),
            $this->contexts,
            new AdminAuthorization($this->authorization, $this->membership),
            $csrf,
            $this->responses,
        );
    }

    private function projects(): ResourceDefinition
    {
        $grid = (new GridBuilder('projects', 'Projetos'))
            ->column('name', 'Nome', 'name', sortable: true)
            ->column('status', 'Status', 'status', sortable: true)
            ->filter('status', 'Status', 'status', 'select', self::STATUSES)
            ->searchable('name')
            ->defaultSort([['name', 'ASC']])
            ->pageSizes([10, 25, 50], 25)
            ->locale('pt-BR')
            ->build();

        return new ResourceDefinition(
            'projects',
            'Projeto',
            'Projetos',
            '/projects',
            ['name', 'status'],
            ['name', 'status'],
            $grid,
            self::form('projects-create', 'Novo projeto', 'Criar'),
            self::form('projects-edit', 'Editar projeto', 'Salvar alterações'),
            [
                'index' => new PermissionName('projects.index'),
                'view' => new PermissionName('projects.view'),
                'create' => new PermissionName('projects.create'),
                'update' => new PermissionName('projects.update'),
                'delete' => new PermissionName('projects.delete'),
            ],
            new LoggedResourceRepository($this->projects, $this->logger),
            AuthorizationResourceScope::TENANT_SCOPED,
        );
    }

    private static function form(string $id, string $title, string $submit): FormDefinition
    {
        return Form::post($id)
            ->title($title)
            ->add(
                Field::text('name')->label('Nome')->required()->maxLength(120),
                Field::select('status', self::STATUSES)->label('Status')->required(),
            )
            ->submit('save', $submit)
            ->build();
    }
}
