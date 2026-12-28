<?php

declare(strict_types=1);

namespace Tests;

/** One HTTP answer. */
final class Page
{
    public function __construct(
        public readonly string $path,
        public readonly int $status,
        public readonly string $head,
        public readonly string $body,
    ) {
    }

    public function header(string $name): ?string
    {
        return preg_match('/^' . preg_quote($name, '/') . ':[ \t]*(.*?)\r?$/mi', $this->head, $match) === 1
            ? $match[1]
            : null;
    }
}
