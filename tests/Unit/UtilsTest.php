<?php

namespace Knuckles\Scribe\Tests\Unit;

use Closure;
use Illuminate\Routing\Route;
use Knuckles\Scribe\Tests\BaseLaravelTest;
use Knuckles\Scribe\Tools\Utils;

/**
 * @internal
 *
 * @coversNothing
 */
class UtilsTest extends BaseLaravelTest
{
    public function test_make_directory_recursive()
    {
        $dir = __DIR__.'/test_dir';
        Utils::makeDirectoryRecursive($dir);
        $this->assertDirectoryExists($dir); // Directory exists

        if (rmdir($dir)) { // Remove the directory
            dump("Directory deleted successfully: {$dir}");
        } else { // If deletion fails, you can handle the error as needed
            dump("Failed to delete directory: {$dir}");
        }
    }

    public function test_get_route_class_and_method_names_of_cached_closure_route()
    {
        $route = new Route(['GET'], '/test', ['uses' => fn () => 'test']);
        // This is how `php artisan route:cache` stores a closure route.
        $route->prepareForSerialization();

        [$closure, $method] = Utils::getRouteClassAndMethodNames($route);

        $this->assertInstanceOf(Closure::class, $closure);
        $this->assertEquals('__invoke', $method);
        $this->assertEquals('test', $closure());
    }
}
