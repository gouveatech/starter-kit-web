<?php

declare(strict_types=1);

namespace Tests\Feature;

use DOMDocument;
use Tests\ApplicationTestCase;

final class RoutesTest extends ApplicationTestCase
{
    public function testHomeIsAValidHtmlPage(): void
    {
        $response = $this->client(['APP_NAME' => 'Synthetic Store'])->get('/');

        $response->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        self::assertTrue($document->loadHTML('<?xml encoding="utf-8"?>' . $response->body()));
        $errors = array_filter(libxml_get_errors(), static fn ($error): bool => $error->level >= LIBXML_ERR_ERROR
            && !str_contains($error->message, 'Tag main invalid'));
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        self::assertSame([], $errors);
        self::assertStringStartsWith('<!doctype html>', ltrim($response->body()));
        self::assertSame('Synthetic Store', $document->getElementsByTagName('title')->item(0)?->textContent);
        self::assertSame('Synthetic Store', $document->getElementsByTagName('h1')->item(0)?->textContent);
    }

    public function testNameIsEscaped(): void
    {
        $response = $this->client(['APP_NAME' => '<script>alert("x")</script>'])->get('/');

        $response->assertOk()->assertDontSee('<script>')->assertSee('&lt;script&gt;');
    }

    public function testHealthRevealsOnlyTheStatus(): void
    {
        $this->client()->get('/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok'])
            ->assertHeader('Cache-Control', 'no-store');
    }

    public function testUnknownAddressIsAnEscapedNotFoundPage(): void
    {
        $this->client()->get('/%3Cscript%3E')
            ->assertNotFound()
            ->assertHeaderContains('Content-Type', 'text/html')
            ->assertSee('Página não encontrada')
            ->assertDontSee('<script>');
    }

    public function testUnsupportedMethod(): void
    {
        $this->client()->post('/')->assertMethodNotAllowed()->assertHeaderContains('Allow', 'GET');
    }

    public function testHeadHasNoBody(): void
    {
        self::assertSame('', $this->client()->head('/')->assertOk()->body());
    }

    public function testApplicationsDoNotShareState(): void
    {
        $first = $this->client(['APP_NAME' => 'First']);
        $second = $this->client(['APP_NAME' => 'Second']);

        $second->get('/')->assertSee('Second')->assertDontSee('First');
        $first->get('/')->assertSee('First')->assertDontSee('Second');
    }
}
