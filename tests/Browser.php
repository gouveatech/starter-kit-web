<?php

declare(strict_types=1);

namespace Tests;

use CurlHandle;
use DOMDocument;
use RuntimeException;

/** A small HTTP client with cookies, which reads the forms of a page like a browser would. */
final class Browser
{
    private readonly CurlHandle $handle;

    public function __construct(private readonly string $base)
    {
        $handle = curl_init();
        if (!$handle instanceof CurlHandle) {
            throw new RuntimeException('cURL is not available.');
        }
        curl_setopt_array($handle, [
            CURLOPT_COOKIEFILE => '',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PATH_AS_IS => true,
            CURLOPT_TIMEOUT => 30,
        ]);
        $this->handle = $handle;
    }

    /** @param list<string> $headers */
    public function get(string $path, array $headers = []): Page
    {
        curl_setopt_array($this->handle, [CURLOPT_HTTPGET => true, CURLOPT_HTTPHEADER => $headers]);

        return $this->send($path);
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<string> $headers
     */
    public function post(string $path, array $fields, array $headers = []): Page
    {
        curl_setopt_array($this->handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_HTTPHEADER => [...$headers, 'Expect:'],
        ]);

        return $this->send($path);
    }

    /**
     * Sends the form of the page whose action is $action, with its hidden fields and the given values.
     *
     * @param array<string, mixed> $values
     */
    public function submit(Page $page, string $action, array $values = []): Page
    {
        return $this->post($action, $values + $this->fields($page, $action));
    }

    /** @return array<string, string> the hidden fields of the form */
    public function fields(Page $page, string $action): array
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>' . $page->body);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        foreach ($document->getElementsByTagName('form') as $form) {
            // A form without action posts to the address of its page.
            $target = $form->getAttribute('action') !== '' ? $form->getAttribute('action') : $page->path;
            if ($target !== $action) {
                continue;
            }
            $fields = [];
            foreach ($form->getElementsByTagName('input') as $input) {
                if ($input->getAttribute('type') === 'hidden') {
                    $fields[$input->getAttribute('name')] = $input->getAttribute('value');
                }
            }

            return $fields;
        }

        throw new RuntimeException("The page {$page->path} ({$page->status}) has no form for {$action}: {$page->body}");
    }

    public function token(Page $page, string $action): string
    {
        return $this->fields($page, $action)['_token'] ?? throw new RuntimeException('The form has no CSRF token.');
    }

    public function cookie(string $name): ?string
    {
        foreach (curl_getinfo($this->handle, CURLINFO_COOKIELIST) as $line) {
            $parts = explode("\t", (string) $line);
            if (($parts[5] ?? null) === $name) {
                return $parts[6] ?? '';
            }
        }

        return null;
    }

    public function signIn(string $email, string $password): Page
    {
        return $this->submit($this->get('/login'), '/login', ['email' => $email, 'password' => $password]);
    }

    private function send(string $path): Page
    {
        $url = $this->base . $path;
        if ($url === '') {
            throw new RuntimeException('The address is empty.');
        }
        curl_setopt($this->handle, CURLOPT_URL, $url);
        $response = curl_exec($this->handle);
        if (!is_string($response)) {
            throw new RuntimeException('The request failed: ' . curl_error($this->handle));
        }
        $size = curl_getinfo($this->handle, CURLINFO_HEADER_SIZE);

        return new Page(
            $path,
            curl_getinfo($this->handle, CURLINFO_RESPONSE_CODE),
            substr($response, 0, $size),
            substr($response, $size),
        );
    }
}
