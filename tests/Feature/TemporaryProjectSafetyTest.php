<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\TemporaryProject;

final class TemporaryProjectSafetyTest extends TestCase
{
    public function testProjectWriterRejectsTraversal(): void
    {
        $project = new TemporaryProject();
        $outside = $project->root . '-escape';
        try {
            try {
                $project->write('../' . basename($outside), 'must not be written');
                self::fail('Path traversal should be rejected.');
            } catch (RuntimeException $failure) {
                self::assertStringContainsString('inside its root', $failure->getMessage());
            }
            self::assertFileDoesNotExist($outside);
        } finally {
            $project->remove();
        }
    }

    public function testProjectCleanupDoesNotRemoveFilesOutsideItsRoot(): void
    {
        $project = new TemporaryProject();
        $sentinel = $project->root . '-outside-sentinel';
        try {
            file_put_contents($sentinel, 'preserve');
            if (PHP_OS_FAMILY !== 'Windows'
                && (!mkdir($project->root . '/nested') || !symlink($sentinel, $project->root . '/nested/link'))) {
                self::fail('The temporary cleanup symlink probe could not be created.');
            }
            $project->remove();
            self::assertSame('preserve', file_get_contents($sentinel));
        } finally {
            if (is_dir($project->root)) {
                $project->remove();
            }
            if (is_file($sentinel)) {
                unlink($sentinel);
            }
        }
    }
}
