<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class RouteNamesExistTest extends TestCase
{
    public function test_all_named_routes_used_in_views_and_app_exist(): void
    {
        $names = [];
        $paths = [base_path('resources/views'), base_path('app')];

        foreach ($paths as $path) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path));
            foreach ($iterator as $file) {
                if ($file->isDir()) {
                    continue;
                }
                $ext = $file->getExtension();
                if (! in_array($ext, ['php', 'blade.php'], true) && ! str_ends_with($file->getFilename(), '.blade.php')) {
                    // include .php and .blade.php
                }
                if ($ext !== 'php' && ! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $content = file_get_contents($file->getPathname());
                if ($content === false) {
                    continue;
                }
                if (preg_match_all("/route\\(\\s*'([^'\\\"]+)'/", $content, $matches)) {
                    foreach ($matches[1] as $name) {
                        // skip obvious dynamic placeholders
                        if (str_contains($name, '$') || str_contains($name, '{')) {
                            continue;
                        }
                        $names[$name] = $file->getPathname();
                    }
                }
            }
        }

        $missing = [];
        foreach (array_keys($names) as $name) {
            if (! Route::has($name)) {
                $missing[] = $name.' (first seen in '.str_replace(base_path().'\\', '', $names[$name]).')';
            }
        }

        $this->assertSame([], array_values($missing), "Route names referenced but not registered:\n".implode("\n", $missing));
    }
}
