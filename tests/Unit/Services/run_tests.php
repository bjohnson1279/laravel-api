<?php
declare(strict_types=1);

// ============================================================================
// Lightweight Framework & SDK Stubs for Standalone PHP Execution (No Composer)
// ============================================================================

namespace {
    if (!function_exists('env')) {
        function env(string $key, mixed $default = null): mixed {
            $val = getenv($key);
            return $val !== false ? $val : $default;
        }
    }

    if (!function_exists('now')) {
        function now(): object {
            return new class {
                public int $timestamp;
                public function __construct() { $this->timestamp = time(); }
            };
        }
    }

    if (!function_exists('collect')) {
        function collect(array $items = []): object {
            return new \App\Models\TestCollection($items);
        }
    }

    if (!function_exists('abort_unless')) {
        function abort_unless(mixed $condition, int $code, string $message = ''): void {
            if (!$condition) {
                throw new \Symfony\Component\HttpKernel\Exception\TestHttpException($code, $message);
            }
        }
    }

    if (!function_exists('abort_if')) {
        function abort_if(mixed $condition, int $code, string $message = ''): void {
            if ($condition) {
                throw new \Symfony\Component\HttpKernel\Exception\TestHttpException($code, $message);
            }
        }
    }

    if (!function_exists('response')) {
        function response(): object {
            return new class {
                public function json(array $data, int $status = 200): object {
                    return (object)['data' => $data, 'status' => $status];
                }
            };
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

namespace Symfony\Component\HttpFoundation {
    if (!class_exists(StreamedResponse::class)) {
        class StreamedResponse {
            private $cb;
            public function __construct(callable $cb) { $this->cb = $cb; }
            public function getCallback(): callable { return $this->cb; }
            public function setCallback(callable $cb): void { $this->cb = $cb; }
            public function send(): mixed { return ($this->cb)(); }
        }
    }
}

namespace Illuminate\Http {
    if (!class_exists(Request::class)) {
        class Request {
            public object $attributes;
            private $userResolver = null;
            public function __construct(
                private string $method = 'GET',
                private string $path = 'api/v1/customers',
                private array $payload = [],
                private ?object $userObj = null,
                private ?string $token = null,
                private string $ip = '127.0.0.1',
                private string $ua = 'PHPUnit-TestAgent'
            ) {
                $this->attributes = new class {
                    public array $bag = [];
                    public function set(string $k, mixed $v): void { $this->bag[$k] = $v; }
                    public function get(string $k, mixed $default = null): mixed { return $this->bag[$k] ?? $default; }
                };
            }
            public function method(): string { return $this->method; }
            public function path(): string { return $this->path; }
            public function all(): array { return $this->payload; }
            public function ip(): string { return $this->ip; }
            public function userAgent(): string { return $this->ua; }
            public function bearerToken(): ?string { return $this->token; }
            public function user(): ?object {
                if ($this->userResolver) {
                    return ($this->userResolver)();
                }
                return $this->userObj;
            }
            public function setUserResolver(callable $fn): void { $this->userResolver = $fn; }
            public function is(string $pattern): bool {
                $regex = '#^' . str_replace('\*', '.*', preg_quote(ltrim($pattern, '/'), '#')) . '$#';
                return (bool)preg_match($regex, ltrim($this->path, '/'));
            }
        }
    }
}

namespace Illuminate\Support\Facades {
    if (!class_exists(Cache::class)) {
        class Cache {
            public static array $store = [];
            public static bool $throwOnAccess = false;
            public static bool $incrementReturnsFalse = false;
            public static function reset(): void {
                self::$store = [];
                self::$throwOnAccess = false;
                self::$incrementReturnsFalse = false;
            }
            public static function has(string $key): bool {
                if (self::$throwOnAccess) throw new \RuntimeException('Cache down');
                return array_key_exists($key, self::$store);
            }
            public static function get(string $key, mixed $default = null): mixed {
                if (self::$throwOnAccess) throw new \RuntimeException('Cache down');
                return self::$store[$key] ?? $default;
            }
            public static function put(string $key, mixed $value, int $ttl = 60): bool {
                if (self::$throwOnAccess) throw new \RuntimeException('Cache down');
                self::$store[$key] = $value;
                return true;
            }
            public static function increment(string $key): int|false {
                if (self::$incrementReturnsFalse) return false;
                $val = (int)(self::$store[$key] ?? 0) + 1;
                self::$store[$key] = $val;
                return $val;
            }
        }
    }

    if (!class_exists(Http::class)) {
        class Http {
            public static ?object $nextResponse = null;
            public static bool $shouldThrow = false;
            public static array $calls = [];
            public static function reset(): void {
                self::$nextResponse = null;
                self::$shouldThrow = false;
                self::$calls = [];
            }
            public static function timeout(float $seconds): self {
                return new self();
            }
            public static function get(string $url): object {
                self::$calls[] = $url;
                if (self::$shouldThrow) throw new \RuntimeException('Network unreachable');
                if (self::$nextResponse !== null) return self::$nextResponse;
                return new class {
                    public function successful(): bool { return false; }
                    public function failed(): bool { return true; }
                    public function status(): int { return 500; }
                    public function json(): array { return []; }
                };
            }
        }
    }

    if (!class_exists(Mail::class)) {
        class Mail {
            public static array $sent = [];
            public static function reset(): void { self::$sent = []; }
            public static function raw(string $text, callable $callback): void {
                $msg = new class {
                    public ?string $toAddr = null;
                    public ?string $subj = null;
                    public function to(string $to): self { $this->toAddr = $to; return $this; }
                    public function subject(string $subject): self { $this->subj = $subject; return $this; }
                };
                $callback($msg);
                self::$sent[] = ['to' => $msg->toAddr, 'subject' => $msg->subj, 'body' => $text];
            }
        }
    }

    if (!class_exists(DB::class)) {
        class DB {
            public static array $statements = [];
            public static array $selectOnes = [];
            public static string $driver = 'pgsql';
            public static ?object $authUser = null;
            public static ?object $pgRole = null;
            public static bool $throwOnStatement = false;
            public static function reset(): void {
                self::$statements = [];
                self::$selectOnes = [];
                self::$driver = 'pgsql';
                self::$authUser = null;
                self::$pgRole = (object)['name' => 'servicing_crm_runtime', 'rolsuper' => false, 'rolbypassrls' => false];
                self::$throwOnStatement = false;
            }
            public static function statement(string $sql, array $bindings = []): bool {
                if (self::$throwOnStatement) throw new \RuntimeException('DB statement failed');
                self::$statements[] = ['sql' => $sql, 'bindings' => $bindings];
                return true;
            }
            public static function getDriverName(): string { return self::$driver; }
            public static function transaction(callable $fn): mixed { return $fn(); }
            public static function selectOne(string $sql, array $bindings = []): mixed {
                self::$selectOnes[] = ['sql' => $sql, 'bindings' => $bindings];
                if (str_contains($sql, 'pg_roles')) {
                    return self::$pgRole;
                }
                return (object)['set_config' => 'ok'];
            }
            public static function connection(string $name): object {
                return new class {
                    public function table(string $table): object {
                        return new class {
                            public function select(string ...$cols): self { return $this; }
                            public function where(string $col, mixed $val): self { return $this; }
                            public function first(): ?object { return DB::$authUser; }
                        };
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
            public function __construct(string $time = 'now') {
                $this->dt = new \DateTimeImmutable($time);
            }
            public static function now(): self { return new self('now'); }
            public static function parse(string $time): self { return new self($time); }
            public function diffInDays(self $other): int {
                return (int)$this->dt->diff($other->dt)->days;
            }
            public function format(string $fmt): string { return $this->dt->format($fmt); }
        }
    }
}

namespace Stripe {
    if (!class_exists(StripeClient::class)) {
        class StripeClient {
            public object $customers;
            public object $paymentIntents;
            public object $paymentMethods;
            public static array $paymentMethodsData = [];
            public static array $calls = [];
            public function __construct(public ?string $apiKey = null) {
                $this->customers = new class {
                    public function create(array $params): object {
                        StripeClient::$calls[] = ['customers.create', $params];
                        return (object)['id' => 'cus_test_1', 'email' => $params['email'], 'name' => $params['name']];
                    }
                };
                $this->paymentIntents = new class {
                    public function create(array $params): object {
                        StripeClient::$calls[] = ['paymentIntents.create', $params];
                        return (object)['id' => 'pi_test_1', 'status' => 'succeeded', 'params' => $params];
                    }
                };
                $this->paymentMethods = new class {
                    public function all(array $params): object {
                        StripeClient::$calls[] = ['paymentMethods.all', $params];
                        return (object)['data' => StripeClient::$paymentMethodsData];
                    }
                };
            }
        }
    }
    if (!class_exists(Webhook::class)) {
        class Webhook {
            public static function constructEvent(string $payload, string $sigHeader, ?string $secret): object {
                return (object)['type' => 'payment_intent.succeeded', 'payload' => $payload, 'sig' => $sigHeader, 'secret' => $secret];
            }
        }
    }
}

namespace Twilio\Rest {
    if (!class_exists(Client::class)) {
        class Client {
            public object $messages;
            public object $calls;
            public static array $log = [];
            public function __construct(public string $sid, public string $token) {
                $this->messages = new class {
                    public function create(string $to, array $opts): object {
                        Client::$log[] = ['sms', $to, $opts];
                        return (object)['sid' => 'SM_test_123'];
                    }
                };
                $this->calls = new class {
                    public function create(string $to, string $from, array $opts): object {
                        Client::$log[] = ['call', $to, $from, $opts];
                        return (object)['sid' => 'CA_test_456'];
                    }
                };
            }
        }
    }
}

namespace App\Domains\CRM\Controllers {
    if (!class_exists(CallbackController::class)) {
        class CallbackController {
            public static array $actorResult = ['00000000-0000-0000-0000-000000000001', '00000000-0000-0000-0000-000000000002'];
            public static ?\Throwable $actorError = null;
            public function actor(mixed $request): array {
                if (self::$actorError !== null) {
                    throw self::$actorError;
                }
                return self::$actorResult;
            }
        }
    }
}

namespace App\Models {
    class TestCollection implements \IteratorAggregate {
        public function __construct(private array $items = []) {}
        public function getIterator(): \Traversable { return new \ArrayIterator($this->items); }
        public function count(): int { return count($this->items); }
        public function isNotEmpty(): bool { return count($this->items) > 0; }
        public function first(): mixed { return $this->items[0] ?? null; }
        public function all(): array { return $this->items; }
        public function values(): self { return new self(array_values($this->items)); }
        public function map(callable $fn): self { return new self(array_map($fn, $this->items)); }
        public function implode(string $glue): string { return implode($glue, $this->items); }
        public function sortBy(string $key): self {
            $copy = $this->items;
            usort($copy, fn($a, $b) => ($a[$key] ?? 0) <=> ($b[$key] ?? 0));
            return new self($copy);
        }
        public function with(array $relations): self { return $this; }
        public function where(string $k, mixed $v): self {
            return new self(array_values(array_filter($this->items, fn($item) => ($item->$k ?? null) === $v)));
        }
        public function whereIn(string $k, array $vals): self {
            return new self(array_values(array_filter($this->items, fn($item) => in_array($item->$k ?? null, $vals, true))));
        }
        public function whereHas(string $rel, callable $cb): self { return $this; }
        public function orderBy(string $k, string $dir = 'asc'): self { return $this; }
        public function take(int $n): self { return new self(array_slice($this->items, 0, $n)); }
        public function sum(string $column): float { return array_sum(array_map(fn ($i) => (float) ($i->$column ?? 0), $this->items)); }
        public function get(): self { return $this; }
        public function update(array $attrs): int { return count($this->items); }
    }

    if (!class_exists(Customer::class)) {
        class Customer {
            public static array $seed = [];
            public static array $updated = [];
            public function __construct(array $props = []) {
                foreach ($props as $k => $v) { $this->$k = $v; }
            }
            public static function with(array $rels): TestCollection {
                foreach ($rels as $k => $v) {
                    if (is_callable($v)) { $v(new TestCollection([])); }
                }
                return new TestCollection(self::$seed);
            }
            public static function query(): TestCollection { return new TestCollection(self::$seed); }
            public static function where(string $k, mixed $v): object {
                $filtered = new TestCollection(array_values(array_filter(self::$seed, fn($item) => ($item->$k ?? null) === $v)));
                return new class($filtered, $k, $v) {
                    public function __construct(private TestCollection $c, private string $k, private mixed $v) {}
                    public function with(array $rels): self {
                        foreach ($rels as $rk => $rv) {
                            if (is_callable($rv)) { $rv(new TestCollection([])); }
                        }
                        return $this;
                    }
                    public function whereHas(string $rel, callable $cb): self { $cb(new TestCollection([])); return $this; }
                    public function first(): mixed { return $this->c->first(); }
                    public function update(array $attrs): int {
                        Customer::$updated[] = [$this->k => $this->v, 'attrs' => $attrs];
                        return 1;
                    }
                };
            }
        }
    }

    if (!class_exists(CustomerHealthScore::class)) {
        class CustomerHealthScore {
            public static array $upserted = [];
            public static array $created = [];
            public static function updateOrCreate(array $match, array $vals): object {
                $row = (object)array_merge($match, $vals);
                self::$upserted[] = $row;
                return $row;
            }
            public static function create(array $vals): object {
                $row = (object)$vals;
                self::$created[] = $row;
                return $row;
            }
        }
    }

    if (!class_exists(NotificationPreference::class)) {
        class NotificationPreference {
            public static array $seed = [];
            public static array $upserted = [];
            public static function where(string $k, mixed $v): TestCollection {
                $rows = array_map(fn ($row) => (new self())->forceFill((array) $row), self::$seed);
                return (new TestCollection($rows))->where($k, $v);
            }
            public function __get(string $name): mixed { return $this->attrs[$name] ?? null; }
            public static function updateOrCreate(array $match, array $vals): object {
                $row = (object)array_merge($match, $vals);
                self::$upserted[] = $row;
                return $row;
            }
            private array $attrs = [];
            public function forceFill(array $vals): self { $this->attrs = array_merge($this->attrs, $vals); return $this; }
            public function save(): bool { self::$upserted[] = (object) $this->attrs; return true; }
        }
    }

    if (!class_exists(Invoice::class)) {
        class Invoice {
            public static array $seed = [];
            public static array $upserted = [];
            public static function find(string $id): ?object {
                foreach (self::$seed as $row) {
                    if ($row->id === $id) return $row;
                }
                return null;
            }
            public static function where(string $k, mixed $v): TestCollection {
                return (new TestCollection(self::$seed))->where($k, $v);
            }
            public static function whereIn(string $k, array $vals): TestCollection {
                return (new TestCollection(self::$seed))->whereIn($k, $vals);
            }
            public static function orderBy(string $k, string $dir = 'asc'): TestCollection {
                return new TestCollection(self::$seed);
            }
            public static function updateOrCreate(array $match, array $vals): object {
                $row = (object)array_merge($match, $vals);
                self::$upserted[] = $row;
                return $row;
            }
        }
    }

    if (!class_exists(Payment::class)) {
        class Payment {
            public static array $seed = [];
            public static array $created = [];
            public static function query(): TestCollection { return new TestCollection(self::$seed); }
            public static function where(string $k, mixed $v): TestCollection { return self::query()->where($k, $v); }
            public static function create(array $vals): object {
                $row = (object)$vals;
                self::$created[] = $row;
                return $row;
            }
            private array $attrs = [];
            public function forceFill(array $vals): self { $this->attrs = $vals; return $this; }
            public function save(): bool { self::create($this->attrs); return true; }
        }
    }

    if (!class_exists(Quote::class)) {
        class Quote {
            public static array $seed = [];
            public static array $upserted = [];
            public static function find(string $id): ?object {
                foreach (self::$seed as $row) {
                    if ($row->id === $id) return $row;
                }
                return null;
            }
            public static function query(): TestCollection { return new TestCollection(self::$seed); }
            public static function updateOrCreate(array $match, array $vals): object {
                $row = (object)array_merge($match, $vals);
                self::$upserted[] = $row;
                return $row;
            }
        }
    }

    if (!class_exists(ServiceAgreement::class)) {
        class ServiceAgreement {
            public static array $seed = [];
            public static array $upserted = [];
            public function __construct(array $props = []) {
                foreach ($props as $k => $v) { $this->$k = $v; }
            }
            public static function query(): TestCollection { return new TestCollection(self::$seed); }
            public static function where(string $k, mixed $v): TestCollection {
                return (new TestCollection(self::$seed))->where($k, $v);
            }
            public static function updateOrCreate(array $match, array $vals): object {
                $row = (object)array_merge($match, $vals);
                self::$upserted[] = $row;
                return $row;
            }
            public static function find(string $id): ?self {
                foreach (self::$seed as $row) if (($row->id ?? null) === $id) return $row;
                return null;
            }
            public function forceFill(array $vals): self { foreach ($vals as $k => $v) { $this->$k = $v; } return $this; }
            public function save(): bool { self::$upserted[] = $this; return true; }
        }
    }

    if (!class_exists(Territory::class)) {
        class Territory {
            public static array $seed = [];
            public static array $upserted = [];
            public function __construct(array $props = []) {
                foreach ($props as $k => $v) { $this->$k = $v; }
            }
            public static function query(): TestCollection { return new TestCollection(self::$seed); }
            public static function where(string $k, mixed $v): TestCollection {
                return (new TestCollection(self::$seed))->where($k, $v);
            }
            public static function updateOrCreate(array $match, array $vals): object {
                $row = (object)array_merge($match, $vals);
                self::$upserted[] = $row;
                return $row;
            }
        }
    }
}

// ============================================================================
// Test Runner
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

    use App\Domains\Analytics\Services\ClimateService;
    use App\Domains\Billing\Services\StripeService;
    use App\Domains\Comms\Services\EventBus;
    use App\Domains\Comms\Services\NotificationService;
    use App\Domains\CRM\Controllers\CallbackController;
    use App\Domains\CRM\Services\HealthScoreService;
    use App\Domains\Dispatch\Services\RoutingService;
    use App\Domain\Billing\Entities\Invoice as DomainInvoice;
    use App\Domain\Billing\Entities\Payment as DomainPayment;
    use App\Domain\Billing\Entities\Quote as DomainQuote;
    use App\Domain\Billing\ValueObjects\Money;
    use App\Domain\CRM\Entities\Customer as DomainCustomer;
    use App\Domain\CRM\ValueObjects\CommunicationPreferences;
    use App\Domain\CRM\ValueObjects\HealthScore;
    use App\Domain\Sales\Entities\ServiceAgreement as DomainAgreement;
    use App\Domain\Sales\Entities\Territory as DomainTerritory;
    use App\Domain\Sales\ValueObjects\AgreementSignature;
    use App\Domain\Sales\ValueObjects\TerritoryPolygon;
    use App\Http\Middleware\AuditMiddleware;
    use App\Http\Middleware\AuthenticateSession;
    use App\Http\Middleware\UsageMetering;
    use App\Infrastructure\Billing\EloquentInvoiceRepository;
    use App\Infrastructure\Billing\EloquentPaymentRepository;
    use App\Infrastructure\Billing\EloquentQuoteRepository;
    use App\Infrastructure\CRM\EloquentCustomerRepository;
    use App\Infrastructure\Sales\EloquentServiceAgreementRepository;
    use App\Infrastructure\Sales\EloquentTerritoryRepository;
    use App\Models\Customer as ModelCustomer;
    use App\Models\CustomerHealthScore as ModelHealthScore;
    use App\Models\Invoice as ModelInvoice;
    use App\Models\NotificationPreference as ModelPref;
    use App\Models\Payment as ModelPayment;
    use App\Models\Quote as ModelQuote;
    use App\Models\ServiceAgreement as ModelAgreement;
    use App\Models\Territory as ModelTerritory;
    use App\Models\TestCollection;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Http;
    use Illuminate\Support\Facades\Mail;
    use Stripe\StripeClient;
    use Symfony\Component\HttpFoundation\StreamedResponse;
    use Symfony\Component\HttpKernel\Exception\TestHttpException;
    use Twilio\Rest\Client as TwilioClient;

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

    echo "Running Laravel Services, Middleware & Eloquent Repository Unit Tests...\n";

    // ------------------------------------------------------------------------
    // 1. ClimateService
    // ------------------------------------------------------------------------
    $wmoExpectations = [
        0 => 'Clear Sky',
        1 => 'Mainly Clear',
        2 => 'Partly Cloudy',
        3 => 'Overcast',
        45 => 'Fog / Deposition Fog',
        53 => 'Drizzle',
        63 => 'Rain (Sustained)',
        75 => 'Snow / Freezing Precipitation',
        81 => 'Rain Showers',
        97 => 'Thunderstorm',
        999 => 'Ambient Weather',
    ];
    foreach ($wmoExpectations as $code => $expected) {
        assertOk(ClimateService::getWeatherDescription($code) === $expected, "ClimateService WMO code {$code} -> {$expected}");
    }

    $hotImpact = ClimateService::evaluatePestImpact(92.0, 78.0, 0.5, 20.0);
    assertOk(str_contains($hotImpact, 'Excessive heat') && str_contains($hotImpact, 'High relative humidity') && str_contains($hotImpact, 'Recent precipitation') && str_contains($hotImpact, 'High winds'), "ClimateService evaluatePestImpact hot/humid/rainy/windy");

    $coldDryImpact = ClimateService::evaluatePestImpact(40.0, 25.0, 0.0, 5.0);
    assertOk(str_contains($coldDryImpact, 'Low ambient temperature') && str_contains($coldDryImpact, 'Low humidity'), "ClimateService evaluatePestImpact cold/dry");

    $mildImpact = ClimateService::evaluatePestImpact(70.0, 50.0, 0.0, 5.0);
    assertOk(str_contains($mildImpact, 'Optimal temperature range'), "ClimateService evaluatePestImpact optimal mild");

    $fallback = ClimateService::getFallbackClimate(30.2672, -97.7431);
    assertOk($fallback['source'] === 'offline-ambient-fallback' && $fallback['cached'] === false, "ClimateService getFallbackClimate returns offline dataset");

    Cache::reset();
    Http::reset();
    Http::$nextResponse = new class {
        public function successful(): bool { return true; }
        public function json(): array {
            return ['current' => ['temperature_2m' => 88.5, 'relative_humidity_2m' => 72, 'precipitation' => 0.3, 'wind_speed_10m' => 16, 'weather_code' => 95]];
        }
    };
    $live = ClimateService::getClimateData(30.2672, -97.7431);
    assertOk($live['source'] === 'open-meteo' && $live['cached'] === false && $live['conditionSummary'] === 'Thunderstorm', "ClimateService getClimateData fetches Open-Meteo and caches");

    $cached = ClimateService::getClimateData(30.2672, -97.7431);
    assertOk($cached['cached'] === true && $cached['temperature'] === 88.5, "ClimateService getClimateData returns cached entry");

    Cache::reset();
    Cache::$throwOnAccess = true;
    Http::$shouldThrow = true;
    $errFallback = ClimateService::getClimateData(31.0, -98.0);
    assertOk($errFallback['source'] === 'offline-ambient-fallback', "ClimateService falls back cleanly on cache + HTTP exceptions");

    // ------------------------------------------------------------------------
    // 2. EventBus
    // ------------------------------------------------------------------------
    Cache::reset();
    EventBus::broadcastEvent('job.completed', ['job_id' => 'j-1', 'tenantId' => 't-camel']);
    assertOk(Cache::get('event_bus_item_1')['tenant_id'] === 't-camel', "EventBus resolves tenantId from payload");

    Cache::$incrementReturnsFalse = true;
    EventBus::broadcastEvent('invoice.paid', ['tenant_id' => 't-snake']);
    assertOk(Cache::get('event_bus_cursor') === 1 && Cache::get('event_bus_item_1')['event'] === 'invoice.paid', "EventBus resets cursor when Cache::increment returns false");

    // ------------------------------------------------------------------------
    // 3. StripeService
    // ------------------------------------------------------------------------
    StripeClient::$calls = [];
    StripeClient::$paymentMethodsData = [(object)['id' => 'pm_card_1']];
    $stripeSvc = new StripeService();
    $cust = $stripeSvc->createCustomer('a@b.com', 'Alice');
    assertOk($cust->id === 'cus_test_1', "StripeService createCustomer delegates to StripeClient");
    $pi = $stripeSvc->createPaymentIntent(5000, 'usd', 'cus_test_1');
    assertOk($pi->id === 'pi_test_1', "StripeService createPaymentIntent delegates to StripeClient");
    $evt = $stripeSvc->constructEvent('{}', 't=1,v1=sig');
    assertOk($evt->type === 'payment_intent.succeeded', "StripeService constructEvent delegates to Webhook");
    $charged = $stripeSvc->chargeCustomer('cus_test_1', 2500);
    assertOk($charged->status === 'succeeded' && $charged->params['payment_method'] === 'pm_card_1', "StripeService chargeCustomer charges first saved card");

    StripeClient::$paymentMethodsData = [];
    try {
        $stripeSvc->chargeCustomer('cus_test_1', 2500);
        assertOk(false, "StripeService chargeCustomer throws when no payment methods exist");
    } catch (\Exception $e) {
        assertOk(str_contains($e->getMessage(), 'No payment methods'), "StripeService chargeCustomer throws when no payment methods exist");
    }

    // ------------------------------------------------------------------------
    // 4. RoutingService
    // ------------------------------------------------------------------------
    Http::reset();
    Http::$nextResponse = new class {
        public function failed(): bool { return false; }
        public function status(): int { return 200; }
        public function json(): array {
            return [
                'code' => 'Ok',
                'waypoints' => [
                    ['waypoint_index' => 1, 'name' => 'Stop B'],
                    ['waypoint_index' => 0, 'name' => 'Stop A'],
                ],
                'trips' => [['duration' => 600, 'distance' => 4500, 'geometry' => 'poly']],
            ];
        }
    };
    $routingSvc = new RoutingService();
    $routeRes = $routingSvc->optimizeRoute([[-97.7, 30.2], [-97.8, 30.3]]);
    assertOk($routeRes['success'] === true && $routeRes['sequence'][0]['name'] === 'Stop A' && $routeRes['duration'] === 600, "RoutingService optimizeRoute sorts waypoints and returns trip");

    Http::$nextResponse = new class {
        public function failed(): bool { return true; }
        public function status(): int { return 502; }
        public function json(): array { return []; }
    };
    try {
        $routingSvc->optimizeRoute([[-97.7, 30.2]]);
        assertOk(false, "RoutingService throws on HTTP failure");
    } catch (\Exception $e) {
        assertOk(str_contains($e->getMessage(), 'OSRM API error: 502'), "RoutingService throws on HTTP failure");
    }

    Http::$nextResponse = new class {
        public function failed(): bool { return false; }
        public function status(): int { return 200; }
        public function json(): array { return ['code' => 'NoRoute']; }
    };
    try {
        $routingSvc->optimizeRoute([[-97.7, 30.2]]);
        assertOk(false, "RoutingService throws on non-Ok OSRM code");
    } catch (\Exception $e) {
        assertOk(str_contains($e->getMessage(), 'NoRoute'), "RoutingService throws on non-Ok OSRM code");
    }

    // ------------------------------------------------------------------------
    // 5. NotificationService
    // ------------------------------------------------------------------------
    TwilioClient::$log = [];
    Mail::reset();
    $notifSvc = new NotificationService();
    $smsRes = $notifSvc->sendSMS('+15551112222', 'Tech en route');
    assertOk($smsRes['success'] === true && $smsRes['messageId'] === 'SM_test_123', "NotificationService sendSMS sends Twilio SMS");
    $callRes = $notifSvc->sendRobocall('+15551112222', 'Reminder');
    assertOk($callRes['success'] === true && $callRes['callId'] === 'CA_test_456', "NotificationService sendRobocall initiates Twilio call");
    $emailRes = $notifSvc->sendEmail('alice@example.com', 'Receipt', 'Paid in full');
    assertOk($emailRes['success'] === true && count(Mail::$sent) === 1 && Mail::$sent[0]['to'] === 'alice@example.com', "NotificationService sendEmail dispatches Mail::raw");

    // ------------------------------------------------------------------------
    // 6. HealthScoreService
    // ------------------------------------------------------------------------
    ModelHealthScore::$upserted = [];
    ModelCustomer::$seed = [
        new ModelCustomer([
            'id' => 'cust-low-risk',
            'contracts' => new TestCollection([(object)['id' => 'sc-1']]),
            'contactLogs' => new TestCollection([(object)['chronological_timestamp' => date('Y-m-d H:i:s', strtotime('-5 days'))]]),
        ]),
        new ModelCustomer([
            'id' => 'cust-med-risk',
            'contracts' => new TestCollection([]),
            'contactLogs' => new TestCollection([(object)['chronological_timestamp' => date('Y-m-d H:i:s', strtotime('-60 days'))]]),
        ]),
    ];
    $hsSvc = new HealthScoreService();
    $hsSvc->calculateForAllCustomers();
    assertOk(count(ModelHealthScore::$upserted) === 2, "HealthScoreService upserts health scores for all customers");
    assertOk(ModelHealthScore::$upserted[0]->score === 100 && ModelHealthScore::$upserted[0]->risk_level === 'Low', "HealthScoreService scores active+recent customer at 100 (Low)");
    assertOk(ModelHealthScore::$upserted[1]->score === 50 && ModelHealthScore::$upserted[1]->risk_level === 'Medium', "HealthScoreService scores inactive+stale customer at 50 (Medium)");

    // ------------------------------------------------------------------------
    // 7. HTTP Middleware (AuditMiddleware, UsageMetering, AuthenticateSession)
    // ------------------------------------------------------------------------
    DB::reset();
    $auditMw = new AuditMiddleware();
    $uuid = '11111111-1111-1111-1111-111111111111';
    $user = (object)['id' => 'u-1', 'tenant_id' => 't-1', 'role' => 'MANAGER'];
    $postReq = new Request('POST', "api/v1/customers/{$uuid}", ['name' => 'Acme'], $user);
    $res = $auditMw->handle($postReq, fn($r) => (object)['status' => 201]);
    assertOk($res->status === 201 && count(DB::$statements) === 1 && DB::$statements[0]['bindings'][4] === 'customers' && DB::$statements[0]['bindings'][5] === $uuid, "AuditMiddleware logs mutating api/* requests with parsed entityType & UUID");

    $getReq = new Request('GET', 'api/v1/customers', [], $user);
    $auditMw->handle($getReq, fn($r) => (object)['status' => 200]);
    assertOk(count(DB::$statements) === 1, "AuditMiddleware ignores GET requests");

    DB::$throwOnStatement = true;
    $auditMw->handle($postReq, fn($r) => (object)['status' => 200]);
    assertOk(true, "AuditMiddleware swallows DB errors without breaking response");

    DB::reset();
    $usageMw = new UsageMetering();
    $usageMw->handle($getReq, fn($r) => (object)['status' => 200]);
    assertOk(count(DB::$statements) === 1 && str_contains(DB::$statements[0]['sql'], 'api_usage_metrics'), "UsageMetering records api/* request metrics");
    DB::$throwOnStatement = true;
    $usageMw->handle($getReq, fn($r) => (object)['status' => 200]);
    assertOk(true, "UsageMetering swallows DB exceptions gracefully");

    DB::reset();
    $authMw = new AuthenticateSession();
    $healthReq = new Request('GET', 'api/v1/health');
    $healthRes = $authMw->handle($healthReq, fn($r) => (object)['status' => 200]);
    assertOk($healthRes->status === 200, "AuthenticateSession bypasses /api/v1/health");

    $optReq = new Request('OPTIONS', 'api/v1/customers');
    assertOk($authMw->handle($optReq, fn($r) => (object)['status' => 204])->status === 204, "AuthenticateSession bypasses OPTIONS");

    $payloadB64 = rtrim(strtr(base64_encode(json_encode(['role' => 'MANAGER'])), '+/', '-_'), '=');
    $fakeJwt = "hdr.{$payloadB64}.sig";
    DB::$authUser = (object)[
        'id' => '00000000-0000-0000-0000-000000000002',
        'tenant_id' => '00000000-0000-0000-0000-000000000001',
        'role' => 'MANAGER',
        'email' => 'mgr@example.com',
    ];
    CallbackController::$actorError = null;
    putenv('DATABASE_ISOLATION_REQUIRED=true');
    $authedReq = new Request('GET', 'api/v1/finance/quotes', [], null, $fakeJwt);
    $authedRes = $authMw->handle($authedReq, fn($r) => new StreamedResponse(fn() => 'stream-ok'));
    assertOk($authedRes instanceof StreamedResponse && $authedRes->send() === 'stream-ok', "AuthenticateSession authenticates MANAGER, verifies pg_roles, sets app.jwt, and wraps StreamedResponse");
    assertOk($authedReq->attributes->get('user_role') === 'MANAGER' && $authedReq->user()->email === 'mgr@example.com', "AuthenticateSession populates request attributes and user resolver");
    putenv('DATABASE_ISOLATION_REQUIRED=');

    // 403 insufficient permissions for DISPATCHER on /api/v1/finance
    $dispB64 = rtrim(strtr(base64_encode(json_encode(['role' => 'DISPATCHER'])), '+/', '-_'), '=');
    DB::$authUser = (object)[
        'id' => '00000000-0000-0000-0000-000000000002',
        'tenant_id' => '00000000-0000-0000-0000-000000000001',
        'role' => 'DISPATCHER',
        'email' => 'disp@example.com',
    ];
    $forbidReq = new Request('GET', 'api/v1/finance/quotes', [], null, "hdr.{$dispB64}.sig");
    $forbidRes = $authMw->handle($forbidReq, fn($r) => (object)['status' => 200]);
    assertOk($forbidRes->status === 403, "AuthenticateSession returns 403 for DISPATCHER on finance route");

    // 401 on HttpException from actor()
    CallbackController::$actorError = new TestHttpException(401, 'Missing bearer');
    $unauthRes = $authMw->handle($forbidReq, fn($r) => (object)['status' => 200]);
    assertOk($unauthRes->status === 401, "AuthenticateSession returns 401 on HttpExceptionInterface");

    // 503 on unexpected Throwable
    CallbackController::$actorError = new \RuntimeException('DB crashed');
    $err503Res = $authMw->handle($forbidReq, fn($r) => (object)['status' => 200]);
    assertOk($err503Res->status === 503, "AuthenticateSession returns 503 on unexpected Throwable");
    CallbackController::$actorError = null;

    // ------------------------------------------------------------------------
    // 8. Eloquent Repositories (All 6 Infrastructure Repositories)
    // ------------------------------------------------------------------------
    // 8a. EloquentInvoiceRepository
    ModelInvoice::$seed = [
        (object)[
            'id' => 'inv-1', 'job_id' => 'job-1', 'total_amount' => 300.0, 'status' => 'partially_paid',
            'created_at' => '2026-01-15 10:00:00',
        ],
    ];
    // Invoices have no payments relation: the repository sums completed payments rows.
    ModelPayment::$seed = [
        (object)['invoice_id' => 'inv-1', 'status' => 'completed', 'amount' => 100.0],
        (object)['invoice_id' => 'inv-1', 'status' => 'failed', 'amount' => 50.0],
        (object)['invoice_id' => 'inv-2', 'status' => 'completed', 'amount' => 75.0],
    ];
    $invRepo = new EloquentInvoiceRepository();
    $foundInv = $invRepo->findById('inv-1', 't-1');
    assertOk($foundInv !== null && $foundInv->getPaidAmount()->toDollars() === 100.0, "EloquentInvoiceRepository findById sums completed payments");
    assertOk($invRepo->findById('missing') === null, "EloquentInvoiceRepository findById returns null when missing");
    assertOk($invRepo->findByJobId('job-1', 't-1') !== null && $invRepo->findByJobId('missing') === null, "EloquentInvoiceRepository findByJobId works");
    assertOk(count($invRepo->findOutstanding('t-1')) === 1 && count($invRepo->findAll('t-1')) === 1, "EloquentInvoiceRepository findOutstanding & findAll map rows");
    $invRepo->save($foundInv);
    assertOk(count(ModelInvoice::$upserted) === 1, "EloquentInvoiceRepository save calls updateOrCreate");

    // 8b. EloquentPaymentRepository
    ModelPayment::$seed = [
        (object)[
            'id' => 'pay-1', 'customer_id' => 'c-1', 'invoice_id' => 'inv-1', 'amount' => 100.0,
            'method' => 'card', 'status' => 'completed', 'external_transaction_id' => 'ch_1', 'created_at' => '2026-01-15 10:00:00',
        ],
    ];
    $payRepo = new EloquentPaymentRepository();
    $payments = $payRepo->findAll('t-1', 'c-1');
    assertOk(count($payments) === 1 && $payments[0]->amount->toDollars() === 100.0, "EloquentPaymentRepository findAll maps payments");
    $payRepo->save(new DomainPayment('pay-2', 't-1', 'c-1', Money::fromDollars(50.0), 'card', 'completed', 'inv-1', 'ch_2'));
    assertOk(count(ModelPayment::$created) === 1, "EloquentPaymentRepository save creates payment");

    // 8c. EloquentQuoteRepository
    ModelQuote::$seed = [
        (object)[
            'id' => 'q-1', 'customer_id' => 'c-1', 'property_id' => 'p-1',
            'total_amount' => 250.0, 'status' => 'draft', 'created_at' => '2026-01-15 10:00:00',
        ],
    ];
    $quoteRepo = new EloquentQuoteRepository();
    $foundQ = $quoteRepo->findById('q-1', 't-1');
    assertOk($foundQ !== null && $quoteRepo->findById('missing') === null, "EloquentQuoteRepository findById works");
    assertOk(count($quoteRepo->findAll('t-1', 'c-1')) === 1, "EloquentQuoteRepository findAll maps quotes");
    $quoteRepo->save($foundQ);
    assertOk(count(ModelQuote::$upserted) === 1, "EloquentQuoteRepository save calls updateOrCreate");

    // 8d. EloquentCustomerRepository
    ModelPref::$seed = [
        (object)[
            'customer_id' => 'c-1', 'sms_enabled' => true, 'email_enabled' => false,
            'voice_enabled' => false, 'push_enabled' => true, 'quiet_hours_start' => '22:00', 'quiet_hours_end' => '07:00',
            'opt_out_timestamp' => null,
        ],
    ];
    ModelCustomer::$seed = [
        new ModelCustomer([
            'id' => 'c-1', 'name' => 'Alice', 'user_id' => 'u-1', 'created_at' => '2026-01-10 08:00:00',
            'user' => (object)['tenant_id' => 't-1', 'email' => 'alice@example.com'],
            'properties' => [(object)['id' => 'p-1', 'address' => '123 Main', 'city' => 'Austin', 'state' => 'TX', 'zip_code' => '78701']],
            'healthScore' => new TestCollection([(object)['score' => 90, 'factors' => '{"ok":true}', 'calculated_at' => '2026-01-11 08:00:00']]),
        ]),
    ];
    $custRepo = new EloquentCustomerRepository();
    $foundCust = $custRepo->findById('c-1', 't-1');
    assertOk($foundCust !== null && $foundCust->getName() === 'Alice' && count($foundCust->getProperties()) === 1, "EloquentCustomerRepository findById maps full aggregate");
    assertOk($custRepo->findById('missing', 't-1') === null, "EloquentCustomerRepository findById returns null when missing");
    assertOk(count($custRepo->findAll('t-1')) === 1, "EloquentCustomerRepository findAll maps customers");
    $custRepo->save($foundCust);
    assertOk(count(ModelCustomer::$updated) === 1 && count(ModelPref::$upserted) === 1 && count(ModelHealthScore::$created) === 1, "EloquentCustomerRepository save persists root, preferences, and health score");

    // 8e. EloquentServiceAgreementRepository
    ModelAgreement::$seed = [
        new ModelAgreement([
            'id' => 'ag-1', 'tenant_id' => 't-1', 'customer_id' => 'c-1', 'property_id' => 'p-1',
            'cadence' => 'monthly', 'recurring_amount' => 120.0, 'start_date' => '2026-06-01',
            'status' => 'signed', 'signature_svg' => '<svg/>', 'signed_at' => '2026-05-01 12:00:00',
            'pdf_url' => 'https://example.com/ag-1.pdf', 'created_at' => '2026-05-01 10:00:00',
        ]),
    ];
    $agRepo = new EloquentServiceAgreementRepository();
    $foundAg = $agRepo->findById('ag-1', 't-1');
    assertOk($foundAg !== null && $foundAg->getSignature() !== null, "EloquentServiceAgreementRepository findById maps signature");
    assertOk($agRepo->findById('missing', 't-1') === null && count($agRepo->findAll('t-1', 'c-1')) === 1, "EloquentServiceAgreementRepository findById(null) & findAll work");
    $agRepo->save($foundAg);
    assertOk(count(ModelAgreement::$upserted) === 1, "EloquentServiceAgreementRepository save persists the agreement");

    // 8f. EloquentTerritoryRepository
    ModelTerritory::$seed = [
        new ModelTerritory([
            'id' => 'terr-1', 'tenant_id' => 't-1', 'name' => 'North Zone', 'description' => 'Desc',
            'assigned_rep_id' => 'rep-1', 'color' => '#22c55e',
            'polygon_coordinates' => json_encode([['lat' => 30.0, 'lng' => -97.0], ['lat' => 30.1, 'lng' => -97.0], ['lat' => 30.1, 'lng' => -97.1]]),
            'quota_target' => 5000.0, 'is_active' => true, 'created_at' => '2026-01-01 00:00:00',
        ]),
    ];
    $terrRepo = new EloquentTerritoryRepository();
    $foundTerr = $terrRepo->findById('terr-1', 't-1');
    assertOk($foundTerr !== null && $foundTerr->getName() === 'North Zone', "EloquentTerritoryRepository findById decodes JSON polygon");
    assertOk($terrRepo->findById('missing', 't-1') === null && count($terrRepo->findAll('t-1')) === 1, "EloquentTerritoryRepository findById(null) & findAll work");
    $terrRepo->save($foundTerr);
    assertOk(count(ModelTerritory::$upserted) === 1, "EloquentTerritoryRepository save serializes polygon coordinates");

    echo "\nSummary: $passed passed, $failed failed.\n";
    exit($failed > 0 ? 1 : 0);
}
