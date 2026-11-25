<?php
declare(strict_types=1);

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: {$msg}\n");
    }
}

$base = realpath(__DIR__ . '/../../..');
assertTrue($base !== false, 'Laravel base directory exists');

// 1. Discover all 31 controller PHP files and verify namespace, class name, and public methods
$iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base . '/app'));
$controllers = [];
foreach ($iter as $file) {
    if ($file->isFile() && str_ends_with($file->getFilename(), 'Controller.php')) {
        $controllers[] = $file->getPathname();
    }
}
sort($controllers);
assertTrue(count($controllers) >= 30, 'At least 30 Laravel controllers discovered (' . count($controllers) . ')');

$controllerMethods = [];
foreach ($controllers as $path) {
    $src = file_get_contents($path);
    assertTrue($src !== false && strlen($src) > 20, 'Readable controller: ' . basename($path));
    preg_match('/namespace\s+([^;]+);/', $src, $nsMatch);
    preg_match('/class\s+(\w+)/', $src, $clsMatch);
    assertTrue(!empty($nsMatch[1]) && !empty($clsMatch[1]), 'Namespace and class declared in ' . basename($path));
    $fqcn = $nsMatch[1] . '\\' . $clsMatch[1];

    preg_match_all('/public\s+function\s+(\w+)\s*\(/', $src, $fnMatches);
    $controllerMethods[$fqcn] = $fnMatches[1] ?? [];
    $controllerMethods[$clsMatch[1]] = array_merge($controllerMethods[$clsMatch[1]] ?? [], $fnMatches[1] ?? []);
}

// 2. Verify every Route::*[Controller::class, 'method'] in routes/api.php points to an existing controller & public method
$routesSrc = file_get_contents($base . '/routes/api.php');
assertTrue($routesSrc !== false, 'routes/api.php readable');

preg_match_all('/\[([\\\\\w]+)::class\s*,\s*[\'"](\w+)[\'"]\]/', $routesSrc, $routeMatches, PREG_SET_ORDER);
assertTrue(count($routeMatches) >= 70, 'routes/api.php registers at least 70 controller actions (' . count($routeMatches) . ')');

foreach ($routeMatches as $m) {
    $cls = ltrim($m[1], '\\');
    $method = $m[2];
    $found = isset($controllerMethods[$cls]) && in_array($method, $controllerMethods[$cls], true);
    if (!$found && !str_contains($cls, '\\')) {
        $found = isset($controllerMethods[$cls]) && in_array($method, $controllerMethods[$cls], true);
    }
    assertTrue($found, "Route target {$cls}::{$method}() exists as a public method");
}

// 3. Verify critical Wave 1–14 feature parity methods exist on controllers
$requiredPairs = [
    ['StripeWebhookController', 'handleWebhook'],
    ['InventoryController', 'getPurchaseOrders'],
    ['InventoryController', 'createPurchaseOrder'],
    ['JobController', 'recordSignature'],
    ['JobController', 'getSignature'],
    ['PlaybookController', 'handle'],
    ['AnalyticsController', 'dashboard'],
    ['AnalyticsController', 'exportReport'],
    ['FinanceController', 'getQuotes'],
    ['FinanceController', 'createQuote'],
    ['ChatController', 'getConversations'],
    ['ChatController', 'sendMessage'],
    ['TerritoryController', 'index'],
    ['HrController', 'staff'],
];

foreach ($requiredPairs as [$shortName, $method]) {
    assertTrue(
        isset($controllerMethods[$shortName]) && in_array($method, $controllerMethods[$shortName], true),
        "Parity check: {$shortName}::{$method}() is implemented"
    );
}

echo "Laravel Controller & Route Integrity Suite: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
