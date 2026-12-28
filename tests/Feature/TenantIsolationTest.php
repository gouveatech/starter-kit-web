<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\HttpTestCase;

/** An account of one tenant never reads or changes what belongs to another, whatever it sends. */
final class TenantIsolationTest extends HttpTestCase
{
    public function testListsAndNumbersShowOnlyTheOwnTenant(): void
    {
        $owner = $this->signedIn('owner@boreal.example.test');

        foreach (['/admin/projects', '/admin/projects?gt_projects[search]=aurora', '/admin/projects?tenant_id=' . $this->tenants['aurora']] as $path) {
            $response = $owner->get($path);
            self::assertStringNotContainsString('Synthetic aurora project', $response->body, $path);
        }
        self::assertStringContainsString('Synthetic boreal project', $owner->get('/admin/projects')->body);
        self::assertStringContainsString('Projetos: 1 (ativos: 1)', $owner->get('/reports')->body);
    }

    public function testRecordsOfAnotherTenantDoNotExist(): void
    {
        $owner = $this->signedIn('owner@boreal.example.test');
        $foreign = $this->projects['aurora'];
        $token = $owner->token($owner->get('/account'), '/logout');
        $fields = ['_token' => $token, 'name' => 'Stolen', 'status' => 'archived'];

        foreach (['', '/edit', '/delete'] as $suffix) {
            $response = $owner->get("/admin/projects/{$foreign}{$suffix}");
            self::assertSame(404, $response->status, $suffix);
            self::assertStringNotContainsString('Synthetic aurora', $response->body);
        }
        self::assertSame(404, $owner->post("/admin/projects/{$foreign}/edit", $fields)->status);
        self::assertSame(404, $owner->post("/admin/projects/{$foreign}/delete", $fields)->status);

        $row = $this->database()->fetchOne('SELECT name, status FROM projects WHERE id = ?', [$foreign]);
        self::assertSame(['name' => 'Synthetic aurora project', 'status' => 'active'], $row);
    }

    public function testTheTenantOfANewRecordIsNeverTakenFromTheForm(): void
    {
        $editor = $this->signedIn('editor@boreal.example.test');

        $created = $editor->submit($editor->get('/admin/projects/new'), '/admin/projects/new', [
            'name' => 'Synthetic injected',
            'status' => 'active',
            'tenant_id' => (string) $this->tenants['aurora'],
        ]);

        // The unknown field is either refused or ignored; in no case does it choose the tenant.
        self::assertContains($created->status, [303, 400, 422]);
        self::assertSame(
            0,
            $this->total('projects', "name = 'Synthetic injected' AND tenant_id = ?", [$this->tenants['aurora']]),
        );
    }

    public function testASessionCannotBeMovedToAnotherTenant(): void
    {
        $owner = $this->signedIn('owner@boreal.example.test');
        // Even if the account is moved in the database, the old tenant is gone with it.
        $this->database()->executeStatement(
            "UPDATE users SET tenant_id = ? WHERE email = 'owner@boreal.example.test'",
            [$this->tenants['aurora']],
        );

        $list = $owner->get('/admin/projects');
        self::assertStringNotContainsString('Synthetic boreal project', $list->body);
    }
}
