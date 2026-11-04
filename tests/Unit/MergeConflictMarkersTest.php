<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class MergeConflictMarkersTest extends TestCase
{
    public function test_application_sources_contain_no_unresolved_merge_markers(): void
    {
        $root = dirname(__DIR__, 2);
        $conflicts = [];
        foreach (['app', 'routes', 'resources', 'public/js', 'public/assets/css', 'config', 'database', 'bootstrap'] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if (! $file->isFile() || ! in_array(strtolower($file->getExtension()), ['php', 'js', 'css', 'json'], true)) {
                    continue;
                }
                foreach (file($file->getPathname()) as $index => $line) {
                    if (preg_match('/^(?:<<<<<<<(?: .*)?|======={1}|>>>>>>>(?: .*)?|\|{7}(?: .*)?)\s*$/', rtrim($line, "\r\n"))) {
                        $conflicts[] = substr($file->getPathname(), strlen($root) + 1) . ':' . ($index + 1);
                    }
                }
            }
        }

        self::assertSame([], $conflicts, "Unresolved merge conflict markers:\n" . implode("\n", $conflicts));
    }
}
