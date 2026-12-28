<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Browser;
use Tests\HttpTestCase;

/** What each role of config/authorization.php may do. */
final class AuthorizationTest extends HttpTestCase
{
    public function testTheViewerOnlyReads(): void
    {
        $viewer = $this->signedIn('viewer@aurora.example.test');
        $id = $this->projects['aurora'];

        self::assertSame(200, $viewer->get('/admin/projects')->status);
        self::assertSame(200, $viewer->get("/admin/projects/{$id}")->status);
        self::assertSame(403, $viewer->get('/admin/projects/new')->status);
        self::assertSame(403, $viewer->get("/admin/projects/{$id}/edit")->status);
        self::assertSame(403, $viewer->get("/admin/projects/{$id}/delete")->status);

        // A token of another form of the same session does not buy a permission.
        $fields = ['_token' => $this->token($viewer), 'name' => 'Forged', 'status' => 'active'];
        self::assertSame(403, $viewer->post('/admin/projects/new', $fields)->status);
        self::assertSame(403, $viewer->post("/admin/projects/{$id}/edit", $fields)->status);
        self::assertSame(403, $viewer->post("/admin/projects/{$id}/delete", $fields)->status);
        self::assertSame(1, $this->total('projects', "name = 'Synthetic aurora project'"));
        self::assertSame(0, $this->total('projects', "name = 'Forged'"));
    }

    public function testTheEditorCreatesAndChangesButDoesNotDelete(): void
    {
        $editor = $this->signedIn('editor@aurora.example.test');

        $created = $editor->submit(
            $editor->get('/admin/projects/new'),
            '/admin/projects/new',
            ['name' => 'Synthetic <new>', 'status' => 'active'],
        );
        self::assertSame(303, $created->status, $created->body);
        $path = (string) $created->header('Location');
        $shown = $editor->get($path);
        self::assertStringContainsString('Synthetic &lt;new&gt;', $shown->body);
        self::assertStringNotContainsString('Synthetic <new>', $shown->body);

        $updated = $editor->submit(
            $editor->get($path . '/edit'),
            $path . '/edit',
            ['name' => 'Synthetic renamed', 'status' => 'archived'],
        );
        self::assertSame(303, $updated->status, $updated->body);
        self::assertSame(1, $this->total('projects', "name = 'Synthetic renamed' AND status = 'archived'"));
        self::assertSame(403, $editor->get($path . '/delete')->status);
        self::assertSame(403, $editor->post($path . '/delete', ['_token' => $this->token($editor)])->status);
        self::assertSame(1, $this->total('projects', "name = 'Synthetic renamed'"));
    }

    public function testInvalidInputAndMissingTokensChangeNothing(): void
    {
        $editor = $this->signedIn('editor@aurora.example.test');
        $form = $editor->get('/admin/projects/new');

        $invalid = $editor->submit($form, '/admin/projects/new', ['name' => '', 'status' => 'deleted']);
        self::assertSame(422, $invalid->status);
        $untrusted = $editor->post('/admin/projects/new', ['name' => 'Synthetic forged', 'status' => 'active']);
        // GouveaTech Admin reports a refused token as a form that did not pass.
        self::assertContains($untrusted->status, [400, 403, 422]);
        self::assertSame(2, $this->total('projects', '1 = 1'));
    }

    public function testTheOwnerDeletes(): void
    {
        $owner = $this->signedIn('owner@aurora.example.test');
        $path = '/admin/projects/' . $this->projects['aurora'] . '/delete';

        $response = $owner->submit($owner->get($path), $path);

        self::assertSame(303, $response->status, $response->body);
        self::assertSame(1, $this->total('projects', '1 = 1'));
    }

    public function testARouteCanRequireAPermission(): void
    {
        $owner = $this->signedIn('owner@aurora.example.test');
        $report = $owner->get('/reports');
        self::assertSame(200, $report->status);
        self::assertStringContainsString('Projetos: 1 (ativos: 1)', $report->body);

        foreach (['editor', 'viewer'] as $role) {
            $refused = $this->signedIn("{$role}@aurora.example.test")->get('/reports');
            self::assertSame(403, $refused->status, $role);
            self::assertStringNotContainsString('Projetos:', $refused->body);
        }
    }

    public function testAChangedRoleTakesEffectOnTheNextRequest(): void
    {
        $owner = $this->signedIn('owner@aurora.example.test');
        self::assertSame(200, $owner->get('/reports')->status);

        $this->database()->executeStatement("UPDATE users SET role = 'viewer' WHERE email = 'owner@aurora.example.test'");

        self::assertSame(403, $owner->get('/reports')->status);
        self::assertSame(403, $owner->get('/admin/projects/new')->status);
    }

    public function testUnknownAddresses(): void
    {
        $owner = $this->signedIn('owner@aurora.example.test');

        foreach (['/missing', '/admin/missing', '/admin/projects/0', '/admin/projects/1x', '/admin/a/b/c/d'] as $path) {
            self::assertSame(404, $owner->get($path)->status, $path);
        }
    }

    public function testTheAdminStylesheetIsServedForItsPages(): void
    {
        $response = $this->server->browser()->get('/admin-assets/stylesheet');

        self::assertSame(200, $response->status);
        self::assertStringStartsWith('text/css', (string) $response->header('Content-Type'));
        self::assertStringContainsString('.gt-admin', $response->body);
    }

    /** A valid CSRF token of the session, taken from the account page, which every role can open. */
    private function token(Browser $browser): string
    {
        return $browser->token($browser->get('/account'), '/logout');
    }
}
