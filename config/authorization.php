<?php

declare(strict_types=1);

/*
 * The permissions of each role. A permission that is not listed is denied. Roles belong to this application:
 * change them freely, and keep the names used by routes/web.php and app/Admin/AdminFactory.php.
 */
return [
    'roles' => [
        'owner' => [
            'admin.dashboard',
            'projects.index',
            'projects.view',
            'projects.create',
            'projects.update',
            'projects.delete',
            'reports.view',
        ],
        'editor' => ['admin.dashboard', 'projects.index', 'projects.view', 'projects.create', 'projects.update'],
        'viewer' => ['admin.dashboard', 'projects.index', 'projects.view'],
    ],
];
