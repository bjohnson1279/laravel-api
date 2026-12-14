<?php

/**
 * Prints every HTTP route this API serves as JSON: [{"method": "GET", "path": "/api/v1/jobs/{id}"}].
 * The parent repo's CI compares this list with shared/contracts/openapi.yaml (OpenAPI drift check).
 * Boots the framework and reads the router; no request is handled and no database is contacted.
 *
 * A catch-all route such as /api/v1/callbacks/{path?} with ->where('path', '.*') hands every sub-path to one
 * controller, so it is printed as "/api/v1/callbacks/*". The drift check counts it as serving every contract
 * operation under that prefix for its methods, since the sub-paths live in the controller, not the router.
 *
 *   php scripts/dump-routes.php routes.json   (or no argument to print to stdout)
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$routes = [];
foreach ($app->make('router')->getRoutes() as $route) {
    $path = '/'.ltrim($route->uri(), '/');
    foreach ($route->wheres as $name => $pattern) {
        if (in_array($pattern, ['.*', '.+'], true)) {
            $path = preg_replace('#/?\{'.preg_quote($name, '#').'\??\}$#', '/*', $path);
        }
    }
    $path = strlen($path) > 1 ? rtrim($path, '/') : $path;
    foreach ($route->methods() as $method) {
        if ($method === 'HEAD' || $method === 'OPTIONS') {
            continue;
        }
        $routes["$method $path"] = ['method' => $method, 'path' => $path];
    }
}

usort($routes, fn (array $a, array $b) => [$a['path'], $a['method']] <=> [$b['path'], $b['method']]);
$json = json_encode(array_values($routes), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
if (isset($argv[1])) {
    file_put_contents($argv[1], $json);
} else {
    echo $json;
}
