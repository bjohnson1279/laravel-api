<?php
declare(strict_types=1);

// ============================================================================
// Lightweight Framework & SDK Stubs for Domain Controllers Batch 2 (7 Controllers)
// ============================================================================

namespace {
    $GLOBALS['__storage_base'] = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'laravel_test_storage_' . getmypid();

    if (!function_exists('env')) {
        function env(string $key, mixed $default = null): mixed {
            $val = getenv($key);
            return $val !== false ? $val : $default;
        }
    }
    if (!function_exists('now')) {
        function now(): string { return date('Y-m-d H:i:s'); }
    }
    if (!function_exists('storage_path')) {
        function storage_path(string $sub = ''): string {
            $base = $GLOBALS['__storage_base'];
            return $sub ? $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $sub) : $base;
        }
    }
    if (!function_exists('abort')) {
        function abort(int $code, string $msg = ''): never {
            throw new \Symfony\Component\HttpKernel\Exception\TestHttpException($code, $msg);
        }
    }
    if (!function_exists('abort_unless')) {
        function abort_unless(mixed $cond, int $code, string $msg = ''): void {
            if (!$cond) throw new \Symfony\Component\HttpKernel\Exception\TestHttpException($code, $msg);
        }
    }
    if (!function_exists('abort_if')) {
        function abort_if(mixed $cond, int $code, string $msg = ''): void {
            if ($cond) throw new \Symfony\Component\HttpKernel\Exception\TestHttpException($code, $msg);
        }
    }
    if (!function_exists('response')) {
        function response(mixed $content = null, int $status = 200, array $headers = []): object {
            return new \Illuminate\Http\JsonResponse($content, $status, $headers);
        }
    }
}

namespace Symfony\Component\HttpKernel\Exception {
    if (!interface_exists(HttpExceptionInterface::class)) {
        interface HttpExceptionInterface extends \Throwable {
            public function getStatusCode(): int;
        }
    }
    if (!class_exists(TestHttpException::class)) {
        class TestHttpException extends \RuntimeException implements HttpExceptionInterface {
            public function __construct(private int $statusCode, string $message = '') {
                parent::__construct($message, $statusCode);
            }
            public function getStatusCode(): int { return $this->statusCode; }
        }
    }
}

namespace Illuminate\Routing {
    if (!class_exists(Controller::class)) {
        abstract class Controller {}
    }
}

namespace Illuminate\Database {
    if (!class_exists(QueryException::class)) {
        class QueryException extends \RuntimeException {
            public array $errorInfo;
            public function __construct(string $sqlstate, string $detail = 'DB error') {
                parent::__construct($detail);
                $this->errorInfo = [$sqlstate, 0, $detail];
            }
        }
    }
}

namespace Illuminate\Support {
    if (!class_exists(Str::class)) {
        class Str {
            public static function uuid(): string {
                return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                    mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff),
                    mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000,
                    mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
                );
            }
        }
    }
}

namespace Illuminate\Http {
    if (!class_exists(JsonResponse::class)) {
        class JsonResponse {
            public mixed $data = null;
            public ?string $downloadPath = null;
            public ?string $downloadName = null;
            public function __construct(public mixed $content = null, public int $status = 200, public array $headers = []) {
                $this->data = $content;
            }
            public function getStatusCode(): int { return $this->status; }
            public function getData(bool $assoc = false): mixed { return $this->data; }
            public function header(string $k, string $v): self { $this->headers[$k] = $v; return $this; }
            public function json(mixed $data, int $status = 200, array $headers = []): self {
                $this->data = $data;
                $this->content = $data;
                $this->status = $status;
                $this->headers = array_merge($this->headers, $headers);
                return $this;
            }
            public function download(string $path, string $name, array $headers = []): self {
                $this->downloadPath = $path;
                $this->downloadName = $name;
                $this->status = 200;
                $this->headers = array_merge($this->headers, $headers);
                return $this;
            }
        }
    }

    if (!class_exists(Request::class)) {
        class Request {
            public object $attributes;
            public function __construct(
                private string $method = 'GET',
                private array $queryParams = [],
                private array $inputs = [],
                private array $headersMap = [],
                private ?string $token = null,
                private ?object $userObj = null,
                private array $files = []
            ) {
                $this->attributes = new class {
                    public array $bag = [];
                    public function set(string $k, mixed $v): void { $this->bag[$k] = $v; }
                    public function get(string $k, mixed $default = null): mixed { return $this->bag[$k] ?? $default; }
                };
            }
            public function __get(string $name): mixed {
                return $this->inputs[$name] ?? $this->queryParams[$name] ?? null;
            }
            public function method(): string { return $this->method; }
            public function bearerToken(): ?string { return $this->token; }
            public function user(): ?object { return $this->userObj; }
            public function query(?string $key = null, mixed $default = null): mixed {
                if ($key === null) return $this->queryParams;
                return $this->queryParams[$key] ?? $default;
            }
            public function input(?string $key = null, mixed $default = null): mixed {
                if ($key === null) return $this->inputs;
                return $this->inputs[$key] ?? $default;
            }
            public function header(string $key, mixed $default = null): mixed {
                $lower = strtolower($key);
                foreach ($this->headersMap as $k => $v) {
                    if (strtolower($k) === $lower) return $v;
                }
                return $default;
            }
            public function validate(array $rules): array {
                $out = [];
                foreach ($rules as $k => $_r) {
                    if (array_key_exists($k, $this->inputs)) {
                        $out[$k] = $this->inputs[$k];
                    }
                }
                return $out;
            }
            public function hasFile(string $key): bool { return isset($this->files[$key]); }
            public function file(string $key): mixed { return $this->files[$key] ?? null; }
        }
    }
}

namespace Illuminate\Support\Facades {
    if (!class_exists(Cache::class)) {
        class Cache {
            public static array $store = [];
            public static function reset(): void { self::$store = []; }
            public static function has(string $k): bool { return array_key_exists($k, self::$store); }
            public static function get(string $k, mixed $d = null): mixed { return self::$store[$k] ?? $d; }
            public static function put(string $k, mixed $v, int $ttl = 60): bool { self::$store[$k] = $v; return true; }
        }
    }
    if (!class_exists(Http::class)) {
        class Http {
            public static ?object $nextResponse = null;
            public static function timeout(float $s): self { return new self(); }
            public static function get(string $url): object {
                if (self::$nextResponse) return self::$nextResponse;
                return new class {
                    public function successful(): bool { return false; }
                    public function json(): array { return []; }
                };
            }
        }
    }
    if (!class_exists(Storage::class)) {
        class Storage {
            public static function disk(string $name): object {
                return new class {
                    public function path(string $rel): string {
                        return storage_path('app/' . ltrim($rel, '/'));
                    }
                };
            }
        }
    }
    if (!class_exists(DB::class)) {
        class DB {
            public static mixed $nextSelectOne = null;
            public static ?\Throwable $nextError = null;
            public static ?object $authUser = null;
            public static array $tables = [];
            public static function reset(): void {
                self::$nextSelectOne = (object)['result' => json_encode(['ok' => true])];
                self::$nextError = null;
                self::$authUser = null;
                self::$tables = [];
            }
            public static function selectOne(string $sql, array $bindings = []): mixed {
                if (self::$nextError !== null) {
                    $e = self::$nextError;
                    self::$nextError = null;
                    throw $e;
                }
                return self::$nextSelectOne;
            }
            public static function connection(string $name): object {
                return new class {
                    public function table(string $t): object {
                        return new class {
                            public function where(string $k, mixed $v): self { return $this; }
                            public function first(): ?object { return DB::$authUser; }
                        };
                    }
                };
            }
            public static function table(string $name): object {
                return new class($name) {
                    private array $filters = [];
                    public function __construct(private string $name) {}
                    public function where(string $k, mixed $v): self { $this->filters[$k] = $v; return $this; }
                    public function orderBy(string $k, string $dir = 'asc'): self { return $this; }
                    public function get(): array {
                        $rows = DB::$tables[$this->name] ?? [];
                        return array_values(array_filter($rows, function ($r) {
                            foreach ($this->filters as $k => $v) {
                                if (($r->$k ?? null) !== $v) return false;
                            }
                            return true;
                        }));
                    }
                    public function first(): ?object {
                        $rows = $this->get();
                        return $rows[0] ?? null;
                    }
                    public function insert(array $row): bool {
                        DB::$tables[$this->name][] = (object)$row;
                        return true;
                    }
                };
            }
        }
    }
}

namespace Carbon {
    if (!class_exists(Carbon::class)) {
        class Carbon {
            private \DateTimeImmutable $dt;
            public int $month;
            public static ?string $mockNow = null;
            public function __construct(string $time = 'now') {
                $this->dt = new \DateTimeImmutable($time);
                $this->month = (int)$this->dt->format('n');
            }
            public static function now(): self { return new self(self::$mockNow ?? 'now'); }
            public static function parse(string $time): self { return new self($time); }
            public function diffInDays(self $other): int { return (int)$this->dt->diff($other->dt)->days; }
            public function __toString(): string { return $this->dt->format('Y-m-d H:i:s'); }
        }
    }
}

namespace Dompdf {
    if (!class_exists(Options::class)) {
        class Options {
            public array $opts = [];
            public function set(string $k, mixed $v): void { $this->opts[$k] = $v; }
        }
    }
    if (!class_exists(Dompdf::class)) {
        class Dompdf {
            public string $html = '';
            public function __construct(public ?Options $options = null) {}
            public function loadHtml(string $html): void { $this->html = $html; }
            public function setPaper(string $size, string $orient): void {}
            public function render(): void {}
            public function output(): string { return '%PDF-1.4 ' . strip_tags($this->html); }
        }
    }
}

namespace App\Models {
    class Batch2Query implements \IteratorAggregate {
        public function __construct(private array $items = [], private ?string $modelClass = null) {}
        public function getIterator(): \Traversable { return new \ArrayIterator($this->items); }
        public function where(string $k, mixed $opOrVal, mixed $val = null): self {
            $op = func_num_args() === 3 ? $opOrVal : '=';
            $cmp = func_num_args() === 3 ? $val : $opOrVal;
            $col = str_contains($k, '.') ? explode('.', $k, 2)[1] : $k;
            return new self(array_values(array_filter($this->items, function ($r) use ($col, $op, $cmp) {
                $actual = $r->$col ?? null;
                return $op === '!=' ? $actual !== $cmp : $actual === $cmp;
            })), $this->modelClass);
        }
        public function whereNotNull(string $k): self {
            return new self(array_values(array_filter($this->items, fn($r) => ($r->$k ?? null) !== null)), $this->modelClass);
        }
        public function whereHas(string $rel, callable $cb): self {
            $cb(new self([]));
            return $this;
        }
        public function with(mixed $rels): self { return $this; }
        public function join(string ...$args): self { return $this; }
        public function select(string ...$cols): self { return $this; }
        public function orderBy(string $k, string $dir = 'asc'): self { return $this; }
        public function limit(int $n): self { return new self(array_slice($this->items, 0, $n), $this->modelClass); }
        public function get(): self { return $this; }
        public function first(): mixed { return $this->items[0] ?? null; }
        public function exists(): bool { return count($this->items) > 0; }
        public function all(): array { return $this->items; }
        public function update(array $attrs): int {
            foreach ($this->items as $item) {
                foreach ($attrs as $k => $v) { $item->$k = $v; }
            }
            return count($this->items);
        }
    }

    trait SeedableModel {
        public static array $seed = [];
        public static array $created = [];
        public static function query(): Batch2Query { return new Batch2Query(static::$seed, static::class); }
        public static function where(string $k, mixed $opOrVal, mixed $val = null): Batch2Query {
            return func_num_args() === 3
                ? self::query()->where($k, $opOrVal, $val)
                : self::query()->where($k, $opOrVal);
        }
        public static function with(mixed $rels): Batch2Query { return self::query()->with($rels); }
        public static function limit(int $n): Batch2Query { return self::query()->limit($n); }
        public static function find(string $id): ?object {
            foreach (static::$seed as $row) {
                if (($row->id ?? null) === $id) return $row;
            }
            return null;
        }
        public static function create(array $attrs): object {
            $obj = new class(array_merge(['id' => 'id-' . (count(static::$created) + 1)], $attrs)) {
                public function __construct(array $p) { foreach ($p as $k => $v) $this->$k = $v; }
                public function load(string $rel): self { return $this; }
            };
            static::$created[] = $obj;
            return $obj;
        }
    }

    if (!class_exists(Job::class)) { class Job { use SeedableModel; } }
    if (!class_exists(Invoice::class)) { class Invoice { use SeedableModel; } }
    if (!class_exists(ChemicalApplicationLog::class)) { class ChemicalApplicationLog { use SeedableModel; } }
    if (!class_exists(Property::class)) { class Property { use SeedableModel; } }
    if (!class_exists(PropertyPestRiskScore::class)) { class PropertyPestRiskScore { use SeedableModel; } }
    if (!class_exists(ServiceContract::class)) { class ServiceContract { use SeedableModel; } }
    if (!class_exists(Customer::class)) { class Customer { use SeedableModel; } }
    if (!class_exists(User::class)) { class User { use SeedableModel; } }
    if (!class_exists(TrainingCourse::class)) { class TrainingCourse { use SeedableModel; } }
    if (!class_exists(EmployeeCertification::class)) { class EmployeeCertification { use SeedableModel; } }
    if (!class_exists(EmployeeOnboardingTask::class)) { class EmployeeOnboardingTask { use SeedableModel; } }
    if (!class_exists(EmployeeDocument::class)) { class EmployeeDocument { use SeedableModel; } }
    if (!class_exists(Campaign::class)) { class Campaign { use SeedableModel; } }
    if (!class_exists(Commission::class)) { class Commission { use SeedableModel; } }
}

// ============================================================================
// Behavioral Controller Test Runner — Batch 2 (7 Domain Controllers)
// ============================================================================

namespace {
    spl_autoload_register(function ($class) {
        $prefix = 'App\\';
        $baseDir = __DIR__ . '/../../../app/';
        if (strncmp($prefix, $class, strlen($prefix)) === 0) {
            $relative = substr($class, strlen($prefix));
            $file = $baseDir . str_replace('\\', '/', $relative) . '.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }
    });

    use App\Domains\Analytics\Controllers\AnalyticsController;
    use App\Domains\Analytics\Controllers\PestRiskController;
    use App\Domains\CRM\Controllers\ContractController;
    use App\Domains\CRM\Controllers\PropertyController;
    use App\Domains\HR\Controllers\HrController;
    use App\Domains\Sales\Controllers\MarketingController;
    use App\Http\Controllers\Api\AuthController;
    use App\Models\Campaign;
    use App\Models\ChemicalApplicationLog;
    use App\Models\Customer;
    use App\Models\EmployeeCertification;
    use App\Models\EmployeeDocument;
    use App\Models\EmployeeOnboardingTask;
    use App\Models\Invoice;
    use App\Models\Job;
    use App\Models\Property;
    use App\Models\PropertyPestRiskScore;
    use App\Models\ServiceContract;
    use App\Models\TrainingCourse;
    use App\Models\User;
    use Carbon\Carbon;
    use Illuminate\Database\QueryException;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Http;
    use Symfony\Component\HttpKernel\Exception\TestHttpException;

    $passed = 0;
    $failed = 0;

    function assertOk(bool $cond, string $msg): void {
        global $passed, $failed;
        if ($cond) {
            $passed++;
            echo "  [PASS] $msg\n";
        } else {
            $failed++;
            echo "  [FAIL] $msg\n";
        }
    }

    function makeJwt(array $claims, string $secret = 'test-jwt-secret'): string {
        $b64 = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $h = $b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $p = $b64(json_encode($claims));
        $sig = $b64(hash_hmac('sha256', "{$h}.{$p}", $secret, true));
        return "{$h}.{$p}.{$sig}";
    }

    echo "Running Laravel Behavioral Controller Tests — Batch 2 (7 Domain Controllers)...\n";

    $tenantId = '11111111-1111-1111-1111-111111111111';
    $userId = '22222222-2222-2222-2222-222222222222';
    putenv('JWT_SECRET=test-jwt-secret');
    $validJwt = makeJwt(['id' => $userId, 'tenantId' => $tenantId, 'exp' => time() + 3600]);

    // ------------------------------------------------------------------------
    // 1. AnalyticsController
    // ------------------------------------------------------------------------
    $anCtrl = new AnalyticsController();
    DB::reset();
    DB::$nextSelectOne = (object)['result' => json_encode(['mrr' => 12500])];
    $dashRes = $anCtrl->dashboard(new Request('GET', [], [], [], $validJwt));
    assertOk($dashRes->status === 200 && $dashRes->data['mrr'] === 12500, "AnalyticsController::dashboard returns 200 summary");

    DB::$nextError = new QueryException('P0403', 'Forbidden');
    assertOk($anCtrl->dashboard(new Request('GET', [], [], [], $validJwt))->status === 403, "AnalyticsController::dashboard maps P0403 to 403");

    Job::$seed = [
        (object)['status' => 'completed', 'on_site_time_minutes' => 45, 'drive_time_minutes' => 15, 'technician' => (object)['id' => 't1', 'user' => (object)['email' => 'tech@example.com']]],
        (object)['status' => 'completed', 'on_site_time_minutes' => 30, 'drive_time_minutes' => 10, 'technician' => (object)['id' => 't1', 'user' => (object)['email' => 'tech@example.com']]],
    ];
    $labor = $anCtrl->laborCosts(new Request('GET'))->data;
    assertOk(count($labor) === 1 && $labor[0]['totalOnSiteMinutes'] === 75 && $labor[0]['jobsCount'] === 2, "AnalyticsController::laborCosts aggregates tech minutes");

    Invoice::$seed = [(object)['id' => 'inv-1', 'status' => 'paid', 'totalAmount' => 199.5, 'job' => (object)['customer' => (object)['name' => 'Acme']]]];
    $revCsv = $anCtrl->exportReport(new Request('GET', ['type' => 'revenue', 'format' => 'csv']));
    assertOk($revCsv->status === 200 && str_contains($revCsv->content, 'Acme') && $revCsv->headers['Content-Type'] === 'text/csv', "AnalyticsController::exportReport revenue CSV");

    $prodPdf = $anCtrl->exportReport(new Request('GET', ['type' => 'productivity', 'format' => 'pdf']));
    assertOk($prodPdf->status === 200 && str_starts_with($prodPdf->content, '%PDF-1.4'), "AnalyticsController::exportReport productivity PDF");

    ChemicalApplicationLog::$seed = [(object)['chemical_name' => 'Termidor', 'quantity_used' => 2.5, 'unit' => 'oz', 'inventoryItem' => null, 'job' => (object)['customer' => (object)['name' => 'Acme']]]];
    $chemCsv = $anCtrl->exportReport(new Request('GET', ['type' => 'chemicals', 'format' => 'csv']));
    assertOk($chemCsv->status === 200 && str_contains($chemCsv->content, 'Termidor'), "AnalyticsController::exportReport chemicals CSV");

    assertOk($anCtrl->exportReport(new Request('GET', ['type' => 'invalid']))->status === 400, "AnalyticsController::exportReport rejects unsupported type");
    assertOk($anCtrl->exportReport(new Request('GET', ['type' => 'revenue', 'format' => 'xml']))->status === 400, "AnalyticsController::exportReport rejects unsupported format");

    // ------------------------------------------------------------------------
    // 2. PestRiskController
    // ------------------------------------------------------------------------
    $pestCtrl = new PestRiskController();
    Property::$seed = [];
    try {
        $pestCtrl->calculatePropertyRisk('missing-prop', $tenantId);
        assertOk(false, "PestRiskController aborts 404 on missing property");
    } catch (TestHttpException $e) {
        assertOk($e->getStatusCode() === 404, "PestRiskController aborts 404 on missing property");
    }

    Cache::reset();
    Http::$nextResponse = new class {
        public function successful(): bool { return true; }
        public function json(): array {
            return ['current' => ['temperature_2m' => 91.0, 'relative_humidity_2m' => 78.0, 'precipitation' => 0.4, 'wind_speed_10m' => 12.0, 'weather_code' => 95]];
        }
    };
    Carbon::$mockNow = '2026-07-15 12:00:00'; // SUMMER_PEAK
    Property::$seed = [(object)['id' => 'prop-1', 'address' => '100 Oak', 'lat' => 30.26, 'lng' => -97.74]];
    ChemicalApplicationLog::$seed = [(object)['property_id' => 'prop-1', 'applied_at' => '2026-04-01 12:00:00', 'chemical_name' => 'Termidor SC', 'target_pests' => ['Termite']]];
    PropertyPestRiskScore::$created = [];
    $riskRes = $pestCtrl->getPropertyRisk(new Request('GET', [], [], ['X-Tenant-Id' => $tenantId]), 'prop-1');
    assertOk($riskRes->status === 200 && $riskRes->data['riskLevel'] === 'CRITICAL' && $riskRes->data['primaryTargetPest'] === 'Subterranean Termites', "PestRiskController calculates CRITICAL Termite risk in summer heat/rain");

    $climRes = $pestCtrl->getClimate(new Request('GET', ['lat' => '30.26', 'lng' => '-97.74']));
    assertOk($climRes->status === 200 && isset($climRes->data['temperature']), "PestRiskController::getClimate returns climate dataset");

    // Heatmap + recalculate (1 cached score + 1 uncached)
    Property::$seed = [
        (object)['id' => 'prop-1', 'address' => '100 Oak', 'lat' => 30.26, 'lng' => -97.74],
        (object)['id' => 'prop-2', 'address' => '200 Pine', 'lat' => null, 'lng' => null],
    ];
    PropertyPestRiskScore::$seed = [
        (object)[
            'property_id' => 'prop-1', 'overall_risk_score' => 88, 'risk_level' => 'CRITICAL',
            'primary_target_pest' => 'Termites', 'resurgence_probability' => 82.7,
            'days_to_projected_resurgence' => 7, 'recommended_treatment' => 'Barrier', 'upsell_recommendation' => 'Bait',
        ],
    ];
    Carbon::$mockNow = '2026-01-15 12:00:00'; // WINTER_DORMANCY
    ChemicalApplicationLog::$seed = [(object)['applied_at' => '2026-01-05 12:00:00', 'chemical_name' => 'Bifen', 'target_pests' => ['Cockroach']]];
    $recalc = $pestCtrl->recalculate(new Request('GET', [], [], ['X-Tenant-Id' => $tenantId]));
    assertOk($recalc->status === 200 && $recalc->data['success'] === true && $recalc->data['count'] === 2, "PestRiskController::recalculate returns heatmap with cached + fresh points");
    Carbon::$mockNow = null;

    // ------------------------------------------------------------------------
    // 3. AuthController
    // ------------------------------------------------------------------------
    $authCtrl = new AuthController();
    $meReq = new Request('GET');
    $meReq->attributes->set('actor', ['id' => $userId, 'role' => 'MANAGER']);
    $meRes = $authCtrl->me($meReq);
    assertOk($meRes->data['user']['role'] === 'MANAGER' && $meRes->headers['Cache-Control'] === 'no-store', "AuthController::me returns actor with no-store");

    // Valid PBKDF2-SHA256 login (fast verification of exact format)
    $salt = str_repeat('a', 32);
    $derived = hash_pbkdf2('sha256', 'secret123', $salt, 600000, 64);
    DB::$authUser = (object)[
        'id' => $userId, 'tenant_id' => $tenantId, 'role' => 'MANAGER',
        'email' => 'mgr@example.com', 'password_hash' => "pbkdf2_sha256:600000:{$salt}:{$derived}",
    ];
    $loginRes = $authCtrl->login(new Request('POST', [], ['email' => 'MGR@example.com ', 'password' => 'secret123']));
    assertOk($loginRes->status === 200 && !empty($loginRes->data['token']) && $loginRes->data['user']['role'] === 'MANAGER', "AuthController::login verifies PBKDF2-SHA256 and issues HS256 JWT");

    // Wrong password -> 401
    try {
        $authCtrl->login(new Request('POST', [], ['email' => 'mgr@example.com', 'password' => 'wrong']));
        assertOk(false, "AuthController::login rejects wrong password with 401");
    } catch (TestHttpException $e) {
        assertOk($e->getStatusCode() === 401, "AuthController::login rejects wrong password with 401");
    }

    // Missing email/password -> 400
    try {
        $authCtrl->login(new Request('POST', [], ['email' => null]));
        assertOk(false, "AuthController::login rejects missing credentials with 400");
    } catch (TestHttpException $e) {
        assertOk($e->getStatusCode() === 400, "AuthController::login rejects missing credentials with 400");
    }

    // ------------------------------------------------------------------------
    // 4. ContractController
    // ------------------------------------------------------------------------
    $contractCtrl = new ContractController();
    ServiceContract::$seed = [(object)['id' => 'sc-1', 'tenant_id' => $tenantId]];
    $idxReq = new Request('GET');
    $idxReq->attributes->set('tenant_id', $tenantId);
    assertOk(count($contractCtrl->index($idxReq)->data->all()) === 1, "ContractController::index lists tenant contracts");

    Customer::$seed = [(object)['id' => 'c-1']];
    Property::$seed = [(object)['id' => 'p-1', 'customer_id' => 'c-1']];
    $storeReq = new Request('POST', [], [
        'tenant_id' => $tenantId, 'customer_id' => 'c-1', 'property_id' => 'p-1',
        'cadence' => 'monthly', 'start_date' => '2026-06-01', 'recurring_amount' => 99.0,
    ]);
    $storeReq->attributes->set('tenant_id', $tenantId);
    $storeReq->attributes->set('user_role', 'MANAGER');
    assertOk($contractCtrl->store($storeReq)->status === 201, "ContractController::store creates contract for MANAGER");

    $storeReq->attributes->set('user_role', 'DISPATCHER');
    try {
        $contractCtrl->store($storeReq);
        assertOk(false, "ContractController::store rejects DISPATCHER with 403");
    } catch (TestHttpException $e) {
        assertOk($e->getStatusCode() === 403, "ContractController::store rejects DISPATCHER with 403");
    }

    // ------------------------------------------------------------------------
    // 5. PropertyController
    // ------------------------------------------------------------------------
    $propCtrl = new PropertyController();
    DB::reset();
    $noFileRes = $propCtrl->uploadPhoto(new Request('POST', [], ['photo' => 'x']), 'p-1');
    assertOk($noFileRes->status === 400, "PropertyController::uploadPhoto returns 400 when no file attached");

    $fakeFile = new class {
        public function getClientOriginalExtension(): string { return 'jpg'; }
        public function storeAs(string $dir, string $name, string $disk): string { return "{$dir}/{$name}"; }
    };
    $upRes = $propCtrl->uploadPhoto(new Request('POST', [], ['caption' => 'Front', 'tags' => '["exterior"]'], [], null, null, ['photo' => $fakeFile]), 'p-1');
    assertOk($upRes->status === 201 && str_starts_with($upRes->data->url, '/storage/uploads/photos/'), "PropertyController::uploadPhoto stores photo and returns 201");
    assertOk(count($propCtrl->getPhotos('p-1')->data) === 1, "PropertyController::getPhotos returns uploaded photo");

    // ------------------------------------------------------------------------
    // 6. HrController
    // ------------------------------------------------------------------------
    $hrCtrl = new HrController();
    User::$seed = [(object)['id' => $userId, 'tenant_id' => $tenantId, 'role' => 'MANAGER', 'email' => 'mgr@example.com']];
    TrainingCourse::$seed = [(object)['id' => 'course-1', 'tenant_id' => $tenantId, 'title' => 'Safety 101']];
    EmployeeOnboardingTask::$seed = [(object)['id' => 'task-1', 'user_id' => $userId, 'status' => 'pending']];

    $hrReq = new Request('GET');
    $hrReq->attributes->set('tenant_id', $tenantId);
    assertOk(count($hrCtrl->staff($hrReq)->data->all()) === 1, "HrController::staff lists non-customer staff");
    assertOk(count($hrCtrl->courses($hrReq)->data->all()) === 1, "HrController::courses lists tenant courses");
    assertOk(count($hrCtrl->onboardingTasks($hrReq, $userId)->data['tasks']->all()) === 1, "HrController::onboardingTasks returns user tasks");

    $certReq = new Request('POST', [], ['userId' => $userId, 'courseId' => 'course-1', 'expiresAt' => '2027-01-01']);
    $certReq->attributes->set('tenant_id', $tenantId);
    assertOk($hrCtrl->certifications($certReq)->status === 201, "HrController::certifications creates certification");

    $docFile = new class {
        public function store(string $dir, string $disk): string { return "{$dir}/doc.pdf"; }
    };
    $upDocReq = new Request('POST', [], ['userId' => $userId, 'taskId' => 'task-1', 'documentType' => 'W4'], [], null, null, ['document' => $docFile]);
    $upDocReq->attributes->set('tenant_id', $tenantId);
    $upDocRes = $hrCtrl->uploadDocument($upDocReq);
    assertOk($upDocRes->status === 201 && $upDocRes->data['success'] === true && EmployeeOnboardingTask::$seed[0]->status === 'completed', "HrController::uploadDocument saves doc and completes onboarding task");

    // downloadDocument: create real temp file inside storage_path('app/uploads')
    $uploadsDir = storage_path('app/uploads');
    @mkdir($uploadsDir, 0777, true);
    $realFile = $uploadsDir . DIRECTORY_SEPARATOR . 'cert.pdf';
    file_put_contents($realFile, '%PDF-test');
    EmployeeDocument::$seed = [(object)['id' => 'doc-1', 'file_path' => $realFile]];
    $dlRes = $hrCtrl->downloadDocument($hrReq, 'doc-1');
    assertOk($dlRes->status === 200 && $dlRes->downloadName === 'cert.pdf' && $dlRes->headers['Cache-Control'] === 'no-store', "HrController::downloadDocument downloads verified file inside uploads root");

    // Path traversal blocked with 404
    EmployeeDocument::$seed = [(object)['id' => 'doc-evil', 'file_path' => __FILE__]];
    try {
        $hrCtrl->downloadDocument($hrReq, 'doc-evil');
        assertOk(false, "HrController::downloadDocument blocks path outside uploads root");
    } catch (TestHttpException $e) {
        assertOk($e->getStatusCode() === 404, "HrController::downloadDocument blocks path outside uploads root with 404");
    }
    @unlink($realFile);
    @rmdir($uploadsDir);
    @rmdir(storage_path('app'));
    @rmdir($GLOBALS['__storage_base']);

    // ------------------------------------------------------------------------
    // 7. MarketingController
    // ------------------------------------------------------------------------
    $mktCtrl = new MarketingController();
    Campaign::$seed = [(object)['id' => 'camp-1', 'tenant_id' => $tenantId, 'name' => 'Spring Promo']];
    $mktUser = (object)['tenant_id' => $tenantId];
    assertOk(count($mktCtrl->getCampaigns(new Request('GET', [], [], [], null, $mktUser))->data->all()) === 1, "MarketingController::getCampaigns lists tenant campaigns");

    $campRes = $mktCtrl->createCampaign(new Request('POST', [], ['name' => 'Summer Blast', 'budget' => 500], [], null, $mktUser));
    assertOk($campRes->status === 201 && $campRes->data->status === 'draft', "MarketingController::createCampaign creates draft campaign");

    echo "\nSummary: $passed passed, $failed failed.\n";
    exit($failed > 0 ? 1 : 0);
}
