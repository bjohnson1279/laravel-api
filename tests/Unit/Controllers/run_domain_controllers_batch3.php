<?php
declare(strict_types=1);

// ============================================================================
// Lightweight Framework & SDK Stubs for Domain Controllers Batch 3 (Final 10)
// ============================================================================

namespace {
    if (!function_exists('env')) {
        function env(string $key, mixed $default = null): mixed {
            $val = getenv($key);
            return $val !== false ? $val : $default;
        }
    }
    if (!function_exists('now')) {
        function now(): string { return date('Y-m-d H:i:s'); }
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
        function response(mixed $content = null, int $status = 200, array $headers = []): \Illuminate\Http\JsonResponse {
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
            public static function random(int $length = 8): string {
                return substr(bin2hex(random_bytes($length)), 0, $length);
            }
        }
    }
}

namespace Illuminate\Http {
    if (!class_exists(JsonResponse::class)) {
        class JsonResponse {
            public mixed $data = null;
            public function __construct(public mixed $content = null, public int $status = 200, public array $headers = []) {
                $this->data = $content;
            }
            public function getStatusCode(): int { return $this->status; }
            public function header(string $k, string $v): self { $this->headers[$k] = $v; return $this; }
            public function withHeaders(array $h): self { $this->headers = array_merge($this->headers, $h); return $this; }
            public function json(mixed $data, int $status = 200, array $headers = []): self {
                $this->data = $data;
                $this->content = $data;
                $this->status = $status;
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
                private ?string $token = null,
                private ?object $userObj = null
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
            public function all(): array { return $this->inputs; }
            public function has(string $key): bool { return array_key_exists($key, $this->inputs); }
            public function filled(string $key): bool {
                $v = $this->queryParams[$key] ?? $this->inputs[$key] ?? null;
                return $v !== null && $v !== '';
            }
            public function query(?string $key = null, mixed $default = null): mixed {
                if ($key === null) return $this->queryParams;
                return $this->queryParams[$key] ?? $default;
            }
            public function input(?string $key = null, mixed $default = null): mixed {
                if ($key === null) return $this->inputs;
                return $this->inputs[$key] ?? $default;
            }
            public function json(): object {
                $d = $this->inputs;
                return new class($d) {
                    public function __construct(private array $data) {}
                    public function all(): array { return $this->data; }
                };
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
        }
    }
}

namespace Illuminate\Support\Facades {
    if (!class_exists(DB::class)) {
        class DB {
            public static array $calls = [];
            public static mixed $nextSelectOne = null;
            public static ?\Throwable $nextError = null;
            public static function reset(): void {
                self::$calls = [];
                self::$nextSelectOne = (object)['result' => json_encode(['ok' => true])];
                self::$nextError = null;
            }
            public static function transaction(callable $fn): mixed { return $fn(); }
            public static function selectOne(string $sql, array $bindings = []): mixed {
                self::$calls[] = [$sql, $bindings];
                if (self::$nextError !== null) {
                    $e = self::$nextError;
                    self::$nextError = null;
                    throw $e;
                }
                return self::$nextSelectOne;
            }
        }
    }

    if (!class_exists(Storage::class)) {
        class Storage {
            public static array $files = [];
            public static array $dirs = [];
            public static function reset(): void { self::$files = []; self::$dirs = []; }
            public static function exists(string $path): bool {
                return isset(self::$files[$path]) || isset(self::$dirs[$path]);
            }
            public static function makeDirectory(string $dir): bool { self::$dirs[$dir] = true; return true; }
            public static function put(string $path, string $content): bool { self::$files[$path] = $content; return true; }
            public static function download(string $path, string $name): object {
                return (object)['status' => 200, 'path' => $path, 'name' => $name, 'content' => self::$files[$path] ?? ''];
            }
        }
    }
}

namespace Carbon {
    if (!class_exists(Carbon::class)) {
        class Carbon {
            private \DateTimeImmutable $dt;
            public function __construct(string $time = 'now') { $this->dt = new \DateTimeImmutable($time); }
            public static function now(): self { return new self('now'); }
            public static function parse(string $time): self { return new self($time); }
            public function addDays(int $d): self {
                $c = clone $this;
                $c->dt = $c->dt->modify("+{$d} days");
                return $c;
            }
            public function __toString(): string { return $this->dt->format('Y-m-d H:i:s'); }
        }
    }
}

namespace Dompdf {
    if (!class_exists(Options::class)) {
        class Options {
            public function set(string $k, mixed $v): void {}
        }
    }
    if (!class_exists(Dompdf::class)) {
        class Dompdf {
            private string $html = '';
            public function __construct(public ?Options $options = null) {}
            public function loadHtml(string $html): void { $this->html = $html; }
            public function render(): void {}
            public function output(): string { return '%PDF-1.4 ' . strip_tags($this->html); }
        }
    }
}

namespace App\Models {
    class FakeRecord {
        public bool $deleted = false;
        public bool $saved = false;
        public function __construct(array $props = []) {
            foreach ($props as $k => $v) { $this->$k = $v; }
        }
        public function __get(string $name): mixed { return null; }
        public function save(): bool {
            // Like Eloquent: saving a new model inserts it.
            if (!$this->saved && property_exists(static::class, 'seed') && !in_array($this, static::$seed, true)) {
                static::$created[] = $this;
                static::$seed[] = $this;
            }
            $this->saved = true;
            return true;
        }
        public function forceFill(array $attrs): static {
            foreach ($attrs as $k => $v) { $this->$k = $v; }
            return $this;
        }
        public function update(array $attrs): bool {
            foreach ($attrs as $k => $v) { $this->$k = $v; }
            return true;
        }
        public function delete(): bool { $this->deleted = true; return true; }
        public function load(mixed $rel): self { return $this; }
        public function toArray(): array {
            $arr = get_object_vars($this);
            unset($arr['deleted'], $arr['saved']);
            return $arr;
        }
    }

    class Batch3Query implements \IteratorAggregate {
        public function __construct(private array $items = []) {}
        public function getIterator(): \Traversable { return new \ArrayIterator($this->items); }
        public function count(): int { return count($this->items); }
        public function all(): array { return $this->items; }
        public function first(): mixed { return $this->items[0] ?? null; }
        public function exists(): bool { return count($this->items) > 0; }
        public function values(): self { return new self(array_values($this->items)); }
        public function get(): self { return $this; }
        public function map(callable $fn): self { return new self(array_map($fn, $this->items)); }
        public function filter(callable $fn): self { return new self(array_values(array_filter($this->items, $fn))); }
        public function sum(callable|string $fn): float {
            $s = 0.0;
            foreach ($this->items as $i) $s += (float)(is_string($fn) ? ($i->$fn ?? 0) : $fn($i));
            return $s;
        }
        public function with(mixed $rels): self {
            if (is_array($rels)) {
                foreach ($rels as $k => $v) {
                    if (is_callable($v)) $v(new self([]));
                }
            }
            return $this;
        }
        public function whereHas(string $rel, callable $cb): self { $cb(new self([])); return $this; }
        public function orderBy(string $k, string $dir = 'asc'): self { return $this; }
        public function reorder(?string $k = null, string $dir = 'asc'): self { return $this; }
        public function limit(int $n): self { return new self(array_slice($this->items, 0, $n)); }
        public function orWhere(string $k, mixed $opOrVal, mixed $val = null): self { return $this; }
        public function whereIn(string $k, array $vals): self {
            return new self(array_values(array_filter($this->items, fn($r) => in_array($r->$k ?? null, $vals, true))));
        }
        public function where(mixed $k, mixed $opOrVal = null, mixed $val = null): self {
            if (is_callable($k)) {
                $k($this);
                return $this;
            }
            if (func_num_args() === 3) {
                $op = strtoupper((string)$opOrVal);
                if (in_array($op, ['ILIKE', 'LIKE', '>=', '<='], true)) {
                    return $this;
                }
                return new self(array_values(array_filter($this->items, fn($r) => ($r->$k ?? null) === $val)));
            }
            return new self(array_values(array_filter($this->items, fn($r) => ($r->$k ?? null) === $opOrVal)));
        }
        public function find(string $id): mixed {
            foreach ($this->items as $r) {
                if (($r->id ?? null) === $id) return $r;
            }
            return null;
        }
        public function update(array $attrs): int {
            foreach ($this->items as $r) {
                foreach ($attrs as $k => $v) $r->$k = $v;
            }
            return count($this->items);
        }
    }

    trait Batch3Model {
        public static array $seed = [];
        public static array $created = [];
        public static function reset(): void { static::$seed = []; static::$created = []; }
        public static function query(): Batch3Query { return new Batch3Query(static::$seed); }
        public static function all(): Batch3Query { return new Batch3Query(static::$seed); }
        public static function with(mixed $rels): Batch3Query { return self::query()->with($rels); }
        public static function whereHas(string $rel, callable $cb): Batch3Query { return self::query()->whereHas($rel, $cb); }
        public static function where(mixed $k, mixed $opOrVal = null, mixed $val = null): Batch3Query {
            return match (func_num_args()) {
                1 => self::query()->where($k),
                2 => self::query()->where($k, $opOrVal),
                default => self::query()->where($k, $opOrVal, $val),
            };
        }
        public static function find(string $id): ?object {
            foreach (static::$seed as $r) {
                if (($r->id ?? null) === $id) return $r;
            }
            return null;
        }
        public static function findOrFail(string $id): object {
            $found = static::find($id);
            if (!$found) abort(404, static::class . ' not found');
            return $found;
        }
        public static function create(array $attrs): object {
            $cls = static::class;
            $obj = new $cls(array_merge(['id' => 'id-' . (count(static::$created) + 1)], $attrs));
            static::$created[] = $obj;
            static::$seed[] = $obj;
            return $obj;
        }
        public static function updateOrCreate(array $match, array $vals): object {
            $merged = array_merge($match, $vals);
            if (isset($match['id'])) {
                foreach (static::$seed as $idx => $row) {
                    if (($row->id ?? null) === $match['id']) {
                        foreach ($merged as $k => $v) $row->$k = $v;
                        return $row;
                    }
                }
            }
            return static::create($merged);
        }
    }

    if (!class_exists(InventoryItem::class)) { class InventoryItem extends FakeRecord { use Batch3Model; } }
    if (!class_exists(PurchaseOrder::class)) { class PurchaseOrder extends FakeRecord { use Batch3Model; } }
    if (!class_exists(ChemicalApplicationLog::class)) { class ChemicalApplicationLog extends FakeRecord { use Batch3Model; } }
    if (!class_exists(Quote::class)) { class Quote extends FakeRecord { use Batch3Model; } }
    if (!class_exists(Invoice::class)) { class Invoice extends FakeRecord { use Batch3Model; } }
    if (!class_exists(Payment::class)) { class Payment extends FakeRecord { use Batch3Model; } }
    if (!class_exists(Job::class)) { class Job extends FakeRecord { use Batch3Model; } }
    if (!class_exists(ErpSyncLog::class)) { class ErpSyncLog extends FakeRecord { use Batch3Model; } }
    if (!class_exists(ServiceContract::class)) { class ServiceContract extends FakeRecord { use Batch3Model; } }
    if (!class_exists(Commission::class)) { class Commission extends FakeRecord { use Batch3Model; } }
    if (!class_exists(ChatConversation::class)) { class ChatConversation extends FakeRecord { use Batch3Model; } }
    if (!class_exists(ChatMessage::class)) { class ChatMessage extends FakeRecord { use Batch3Model; } }
    if (!class_exists(CannedResponse::class)) { class CannedResponse extends FakeRecord { use Batch3Model; } }
    if (!class_exists(ContactLog::class)) { class ContactLog extends FakeRecord { use Batch3Model; } }
    if (!class_exists(Customer::class)) { class Customer extends FakeRecord { use Batch3Model; } }
    if (!class_exists(NotificationPreference::class)) { class NotificationPreference extends FakeRecord { use Batch3Model; } }
    if (!class_exists(CustomerHealthScore::class)) { class CustomerHealthScore extends FakeRecord { use Batch3Model; } }
    if (!class_exists(User::class)) { class User extends FakeRecord { use Batch3Model; } }
    if (!class_exists(ServiceAgreement::class)) { class ServiceAgreement extends FakeRecord { use Batch3Model; } }
    if (!class_exists(CanvassPin::class)) { class CanvassPin extends FakeRecord { use Batch3Model; } }
    if (!class_exists(Territory::class)) { class Territory extends FakeRecord { use Batch3Model; } }
    if (!class_exists(DoNotKnockRecord::class)) { class DoNotKnockRecord extends FakeRecord { use Batch3Model; } }
}

// ============================================================================
// Behavioral Controller Test Runner — Batch 3 (Final 10 Domain Controllers)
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

    use App\Domains\Billing\Controllers\FinanceController;
    use App\Domains\Comms\Controllers\ChatController;
    use App\Domains\CRM\Controllers\CustomerController;
    use App\Domains\Dispatch\Controllers\DispatchController;
    use App\Domains\Dispatch\Controllers\InventoryController;
    use App\Domains\Dispatch\Controllers\JobController;
    use App\Domains\Dispatch\Controllers\TechnicianController;
    use App\Domains\Sales\Controllers\AgreementController;
    use App\Domains\Sales\Controllers\CanvassController;
    use App\Domains\Sales\Controllers\TerritoryController;
    use App\Models\Batch3Query;
    use App\Models\CannedResponse;
    use App\Models\CanvassPin;
    use App\Models\ChatConversation;
    use App\Models\ChatMessage;
    use App\Models\ChemicalApplicationLog;
    use App\Models\Commission;
    use App\Models\ContactLog;
    use App\Models\Customer;
    use App\Models\DoNotKnockRecord;
    use App\Models\ErpSyncLog;
    use App\Models\InventoryItem;
    use App\Models\Invoice;
    use App\Models\Job;
    use App\Models\NotificationPreference;
    use App\Models\Payment;
    use App\Models\PurchaseOrder;
    use App\Models\Quote;
    use App\Models\ServiceAgreement;
    use App\Models\ServiceContract;
    use App\Models\Territory;
    use App\Models\User;
    use Illuminate\Database\QueryException;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Storage;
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

    echo "Running Laravel Behavioral Controller Tests — Batch 3 (Final 10 Controllers)...\n";

    $tenantId = '11111111-1111-1111-1111-111111111111';
    $actorId = '22222222-2222-2222-2222-222222222222';
    $userObj = (object)['tenant_id' => $tenantId, 'id' => $actorId];
    putenv('JWT_SECRET=test-jwt-secret');
    $validJwt = makeJwt(['id' => $actorId, 'tenantId' => $tenantId, 'exp' => time() + 3600]);

    // ------------------------------------------------------------------------
    // 1-3. JobController, DispatchController, TechnicianController
    // ------------------------------------------------------------------------
    $jobCtrl = new JobController();
    DB::reset();
    DB::$nextSelectOne = (object)['result' => json_encode(['items' => [['id' => 'j-1']], 'limit' => 25, 'has_more' => true, 'next_cursor' => 'cur-2'])];
    $pageRes = $jobCtrl->index(new Request('GET', ['customerId' => 'c-1'], [], $validJwt));
    assertOk($pageRes->status === 200 && $pageRes->headers['X-Has-More'] === 'true' && $pageRes->headers['X-Next-Cursor'] === 'cur-2', "JobController::index returns paged items with cursor headers");

    $calRes = $jobCtrl->calendar(new Request('GET', [], [], $validJwt));
    assertOk($calRes->status === 200 && $calRes->headers['X-Page-Limit'] === '25', "JobController::calendar uses job_page and returns page headers");

    DB::reset();
    $createJobRes = $jobCtrl->store(new Request('POST', [], ['customerId' => 'c-1', 'propertyId' => 'p-1'], $validJwt));
    assertOk($createJobRes->status === 201 && str_contains(DB::$calls[0][1][3], 'customer_id'), "JobController::store normalizes camelCase aliases and returns 201");
    assertOk($jobCtrl->update(new Request('PATCH', [], ['status' => 'in_progress'], $validJwt), 'j-1')->status === 200, "JobController::update dispatches update");
    assertOk($jobCtrl->clockIn(new Request('POST', [], [], $validJwt), 'j-1')->status === 200, "JobController::clockIn dispatches clock_in");
    assertOk($jobCtrl->clockOut(new Request('POST', [], [], $validJwt), 'j-1')->status === 200, "JobController::clockOut dispatches clock_out");
    assertOk($jobCtrl->recordSignature(new Request('POST', [], ['svg' => '<svg/>'], $validJwt), 'j-1')->status === 200, "JobController::recordSignature dispatches record_signature");
    assertOk($jobCtrl->getSignature(new Request('GET', [], [], $validJwt), 'j-1')->status === 200, "JobController::getSignature dispatches get_signature");

    DB::$nextError = new QueryException('P0404', 'Not found');
    try {
        $jobCtrl->clockIn(new Request('POST', [], [], $validJwt), 'missing');
        assertOk(false, "JobController aborts 404 on P0404");
    } catch (TestHttpException $e) {
        assertOk($e->getStatusCode() === 404, "JobController aborts 404 on P0404");
    }

    $dispCtrl = new DispatchController();
    DB::reset();
    assertOk($dispCtrl->optimizeRoute(new Request('POST', [], ['jobIds' => ['j-1']], $validJwt))->status === 200, "DispatchController::optimizeRoute dispatches optimize");
    assertOk($dispCtrl->emergencyDispatch(new Request('POST', [], ['jobId' => 'j-1'], $validJwt))->status === 200, "DispatchController::emergencyDispatch dispatches emergency");
    assertOk($dispCtrl->autoSchedule(new Request('POST', [], [], $validJwt))->status === 200, "DispatchController::autoSchedule dispatches auto_schedule");
    assertOk($dispCtrl->commitSchedule(new Request('POST', [], ['assignments' => []], $validJwt))->status === 200, "DispatchController::commitSchedule dispatches commit_schedule");

    $techCtrl = new TechnicianController();
    DB::reset();
    assertOk($techCtrl->index(new Request('GET', [], [], $validJwt))->status === 200, "TechnicianController::index dispatches technicians");
    DB::$nextSelectOne = (object)['result' => json_encode(['items' => [], 'limit' => 50, 'has_more' => false, 'next_cursor' => null])];
    assertOk($techCtrl->schedule(new Request('GET', [], [], $validJwt), 'tech-1')->status === 200, "TechnicianController::schedule returns paged schedule");
    DB::reset();
    assertOk($techCtrl->updateLocation(new Request('POST', [], ['lat' => 30.2, 'lng' => -97.7], $validJwt), 'tech-1')->status === 200, "TechnicianController::updateLocation dispatches location");

    // ------------------------------------------------------------------------
    // 4. InventoryController
    // ------------------------------------------------------------------------
    $invCtrl = new InventoryController();
    InventoryItem::reset(); PurchaseOrder::reset(); ChemicalApplicationLog::reset();
    $item = InventoryItem::create(['id' => 'item-1', 'tenant_id' => $tenantId, 'name' => 'Termidor SC', 'sku' => 'TRM-1', 'quantity' => 5, 'minimum_threshold' => 4]);
    assertOk(count($invCtrl->getItems(new Request('GET', [], [], null, $userObj))->data->all()) === 1, "InventoryController::getItems lists items");
    assertOk($invCtrl->createItem(new Request('POST', [], ['name' => 'Bifen', 'sku' => 'BIF-1', 'quantity' => 20], null, $userObj))->status === 201, "InventoryController::createItem creates item");

    $poRes = $invCtrl->createPurchaseOrder(new Request('POST', [], ['item_id' => 'item-1', 'quantity' => 10, 'status' => 'received'], null, $userObj));
    assertOk($poRes->status === 201 && $item->quantity === 15, "InventoryController::createPurchaseOrder increments item stock when status=received");
    assertOk(count($invCtrl->getPurchaseOrders(new Request('GET', [], [], null, $userObj))->data->all()) === 1, "InventoryController::getPurchaseOrders lists POs");

    // Trigger low stock warning & auto-drafted PO
    $item->quantity = 5;
    $chemRes = $invCtrl->recordChemicalApplication(new Request('POST', [], [
        'job_id' => 'j-1', 'technician_id' => 'tech-1', 'chemical_name' => 'Termidor SC',
        'inventory_item_id' => 'item-1', 'quantity_used' => 3, 'unit' => 'oz',
        'epa_registration_no' => '7969-210', 'target_pests' => ['Termites', 'Ants'],
    ], null, $userObj));
    assertOk($chemRes->status === 201 && $chemRes->data['inventory_updated'] === true && $chemRes->data['low_stock_warning'] === true && $chemRes->data['purchase_order_drafted'] !== null, "InventoryController::recordChemicalApplication deducts stock & drafts low-stock PO");

    $epaRes = $invCtrl->getEpaComplianceReport(new Request('GET', ['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'chemical_name' => 'Termidor']));
    assertOk($epaRes->status === 200 && $epaRes->data['total_applications'] === 1 && $epaRes->data['summary'][0]['epa_registration_no'] === '7969-210', "InventoryController::getEpaComplianceReport summarizes chemical logs");

    // ------------------------------------------------------------------------
    // 5. FinanceController
    // ------------------------------------------------------------------------
    $finCtrl = new FinanceController();
    Quote::reset(); Invoice::reset(); Payment::reset(); Job::reset(); ErpSyncLog::reset(); ServiceContract::reset(); Commission::reset();
    $qRes = $finCtrl->createQuote(new Request('POST', [], ['customer_id' => 'c-1', 'property_id' => 'p-1', 'total_amount' => 250.0]));
    assertOk($qRes->status === 201 && count($finCtrl->getQuotes()->data->all()) === 1, "FinanceController createQuote & getQuotes");
    assertOk($finCtrl->acceptQuote(new Request('PATCH'), $qRes->data->id)->status === 200, "FinanceController::acceptQuote transitions quote and returns 200");
    try {
        $finCtrl->acceptQuote(new Request('PATCH'), 'missing-quote');
        assertOk(false, "FinanceController::acceptQuote aborts 404 when missing");
    } catch (TestHttpException $e) {
        assertOk($e->getStatusCode() === 404, "FinanceController::acceptQuote aborts 404 when missing");
    }

    Job::create(['id' => 'job-1', 'status' => 'completed']);
    $invCreateRes = $finCtrl->createInvoice(new Request('POST', [], ['jobId' => 'job-1', 'totalAmount' => 200.0]));
    assertOk($invCreateRes->status === 201 && Job::find('job-1')->status === 'invoiced', "FinanceController::createInvoice creates invoice & marks job invoiced");
    assertOk(count($finCtrl->getInvoices()->data->all()) === 1, "FinanceController::getInvoices lists invoices");

    $payRes = $finCtrl->recordPayment(new Request('POST', [], ['invoice_id' => $invCreateRes->data->id, 'customer_id' => 'c-1', 'amount' => 200.0, 'method' => 'card']));
    assertOk($payRes->status === 201, "FinanceController::recordPayment records payment and returns 201");

    $paidRes = $finCtrl->markInvoicePaid($invCreateRes->data->id);
    assertOk($paidRes->status === 200 && $paidRes->data->status === 'paid', "FinanceController::markInvoicePaid marks invoice paid");

    $erpRes = $finCtrl->triggerErpSync(new Request('POST', [], ['provider' => 'quickbooks', 'resource_type' => 'invoice', 'resource_id' => 'inv-1']));
    assertOk($erpRes->status === 200 && $erpRes->data->status === 'success', "FinanceController::triggerErpSync creates ErpSyncLog");

    $repRes = $finCtrl->getFinancialReport();
    assertOk($repRes->status === 200 && isset($repRes->data['mrr']), "FinanceController::getFinancialReport returns report");

    // ------------------------------------------------------------------------
    // 6. ChatController
    // ------------------------------------------------------------------------
    $chatCtrl = new ChatController();
    ChatConversation::reset(); ChatMessage::reset(); CannedResponse::reset(); ContactLog::reset(); Customer::reset(); User::reset();
    Customer::create(['id' => 'c-1', 'name' => 'Alice']);
    User::create(['id' => $actorId, 'tenant_id' => $tenantId, 'role' => 'MANAGER']);

    $chatReq = function (string $method, array $query = [], array $input = []) use ($tenantId, $actorId): Request {
        $r = new Request($method, $query, $input);
        $r->attributes->set('tenant_id', $tenantId);
        $r->attributes->set('user_id', $actorId);
        return $r;
    };

    assertOk($chatCtrl->createConversation($chatReq('POST', [], []))->status === 400, "ChatController::createConversation returns 400 without customerId");
    assertOk($chatCtrl->createConversation($chatReq('POST', [], ['customerId' => 'missing']))->status === 404, "ChatController::createConversation returns 404 for unknown customer");
    $convRes = $chatCtrl->createConversation($chatReq('POST', [], ['customerId' => 'c-1', 'subject' => 'Ants', 'initialMessage' => 'Help!']));
    $convId = $convRes->data['id'];
    assertOk($convRes->status === 201 && $convRes->data['initialMessage'] !== null, "ChatController::createConversation creates conversation + initial message + contact log");

    // Attach customer & messages collection to seeded conv for list/get/send
    ChatConversation::$seed[0]->customer = Customer::$seed[0];
    ChatConversation::$seed[0]->messages = new Batch3Query(ChatMessage::$seed);
    assertOk(count($chatCtrl->getConversations($chatReq('GET', ['status' => 'WAITING_ON_AGENT']))->data->all()) === 1, "ChatController::getConversations lists conversations with unread counts");
    assertOk($chatCtrl->getConversation($chatReq('GET'), 'missing')->status === 404, "ChatController::getConversation returns 404 when missing");
    assertOk($chatCtrl->getConversation($chatReq('GET'), $convId)->status === 200, "ChatController::getConversation returns 200 and marks messages read");

    assertOk($chatCtrl->sendMessage($chatReq('POST', [], ['messageText' => '   ']), $convId)->status === 400, "ChatController::sendMessage rejects empty text");
    assertOk($chatCtrl->sendMessage($chatReq('POST', [], ['messageText' => 'Hi']), 'missing')->status === 404, "ChatController::sendMessage returns 404 when missing");
    $msgRes = $chatCtrl->sendMessage($chatReq('POST', [], ['messageText' => 'On our way!', 'senderType' => 'CSR', 'senderId' => $actorId]), $convId);
    assertOk($msgRes->status === 201 && ChatConversation::$seed[0]->status === 'WAITING_ON_CUSTOMER', "ChatController::sendMessage creates CSR reply & updates status");

    assertOk($chatCtrl->updateConversation($chatReq('PATCH', [], ['status' => 'RESOLVED', 'assignedCsrId' => $actorId, 'subject' => 'Done']), $convId)->status === 200, "ChatController::updateConversation updates status, assignee & subject");
    try {
        $chatCtrl->updateConversation($chatReq('PATCH', [], ['assignedCsrId' => 'bad-csr']), $convId);
        assertOk(false, "ChatController::updateConversation aborts 404 on invalid assignee");
    } catch (TestHttpException $e) {
        assertOk($e->getStatusCode() === 404, "ChatController::updateConversation aborts 404 on invalid assignee");
    }

    assertOk($chatCtrl->createCannedResponse($chatReq('POST', [], ['shortcut' => 'hi']))->status === 400, "ChatController::createCannedResponse returns 400 on missing fields");
    $cannedRes = $chatCtrl->createCannedResponse($chatReq('POST', [], ['shortcut' => 'eta', 'title' => 'ETA', 'content' => '15 mins']));
    assertOk($cannedRes->status === 201 && $cannedRes->data->shortcut === '/eta', "ChatController::createCannedResponse prepends slash");
    assertOk(count($chatCtrl->getCannedResponses($chatReq('GET'))->data->all()) === 1, "ChatController::getCannedResponses lists canned responses");

    // ------------------------------------------------------------------------
    // 7. CustomerController
    // ------------------------------------------------------------------------
    $custCtrl = new CustomerController();
    Customer::reset(); NotificationPreference::reset();
    Customer::create([
        'id' => 'cust-1', 'name' => 'Bob', 'user_id' => 'u-1', 'created_at' => '2026-01-01 00:00:00',
        'user' => (object)['tenant_id' => $tenantId, 'email' => 'bob@example.com'],
        'properties' => [], 'healthScore' => new Batch3Query([]),
    ]);
    assertOk(count($custCtrl->index($chatReq('GET'))->data->all()) === 1, "CustomerController::index lists customers");
    assertOk($custCtrl->show($chatReq('GET'), 'missing')->status === 404 && $custCtrl->show($chatReq('GET'), 'cust-1')->status === 200, "CustomerController::show handles 404 & 200");
    assertOk($custCtrl->getPreferences($chatReq('GET'), 'missing')->status === 404 && $custCtrl->getPreferences($chatReq('GET'), 'cust-1')->status === 200, "CustomerController::getPreferences handles 404 & 200");
    assertOk($custCtrl->updatePreferences($chatReq('PATCH', [], ['smsEnabled' => false]), 'cust-1')->status === 200, "CustomerController::updatePreferences updates preferences");
    assertOk($custCtrl->updatePreferences($chatReq('PATCH', [], ['smsEnabled' => false]), 'missing')->status === 404, "CustomerController::updatePreferences returns 404 when missing");

    // ------------------------------------------------------------------------
    // 8. AgreementController
    // ------------------------------------------------------------------------
    $agCtrl = new AgreementController();
    ServiceAgreement::reset(); ServiceContract::reset(); Storage::reset();
    $genRes = $agCtrl->generate(new Request('POST', [], [
        'tenant_id' => $tenantId, 'customer_id' => 'cust-1', 'property_id' => 'p-1',
        'cadence' => 'monthly', 'start_date' => '2026-06-01', 'recurring_amount' => 149.0,
    ]));
    $agId = $genRes->data->id;
    assertOk($genRes->status === 201 && !empty($agId), "AgreementController::generate creates draft agreement");

    assertOk($agCtrl->download($agId)->status === 404, "AgreementController::download returns 404 before PDF exists");
    $signRes = $agCtrl->sign(new Request('POST', [], ['signature_data' => ['signatureSvg' => '<svg/>', 'name' => 'Bob']]), $agId);
    assertOk($signRes->status === 200 && !empty($signRes->data['contract_id']), "AgreementController::sign signs agreement, generates PDF, provisions contract");
    assertOk($agCtrl->sign(new Request('POST', [], ['signature_data' => '<svg/>']), 'missing')->status === 404, "AgreementController::sign returns 404 when missing");
    assertOk($agCtrl->download($agId)->status === 200, "AgreementController::download streams stored PDF");

    // ------------------------------------------------------------------------
    // 9. CanvassController
    // ------------------------------------------------------------------------
    $canvCtrl = new CanvassController();
    CanvassPin::reset();
    CanvassPin::create(['id' => 'pin-1', 'status' => 'SOLD']);
    assertOk(count($canvCtrl->pins()->data->all()) === 1, "CanvassController::pins returns canvass pins");

    // ------------------------------------------------------------------------
    // 10. TerritoryController
    // ------------------------------------------------------------------------
    $terrCtrl = new TerritoryController();
    Territory::reset(); DoNotKnockRecord::reset();
    $terrRes = $terrCtrl->store(new Request('POST', [], [
        'name' => 'South Zone', 'polygon_coordinates' => [[0, 0], [0, 1], [1, 1]], 'quota_target' => 10,
    ], null, $userObj));
    $terrId = $terrRes->data->id;
    Territory::$seed[0]->assignedRep = (object)['id' => 'rep-1', 'email' => 'rep@example.com'];
    Territory::$seed[0]->canvassPins = new Batch3Query([
        (object)['status' => 'PITCHED', 'is_do_not_knock' => false],
        (object)['status' => 'SOLD', 'is_do_not_knock' => false],
    ]);
    Territory::$seed[0]->doNotKnockRecords = new Batch3Query([(object)['id' => 'dnk-1']]);
    assertOk($terrRes->status === 201, "TerritoryController::store creates territory");
    assertOk($terrCtrl->index(new Request('GET', [], [], null, $userObj))->data->all()[0]['stats']['sold'] === 1, "TerritoryController::index enriches territory stats");
    assertOk($terrCtrl->show('missing')->status === 404 && $terrCtrl->show($terrId)->status === 200, "TerritoryController::show handles 404 & 200");
    assertOk($terrCtrl->update(new Request('PATCH', [], ['name' => 'South Zone Updated']), $terrId)->status === 200, "TerritoryController::update updates territory");
    assertOk($terrCtrl->getAnalytics($terrId)->data['dealsClosed'] === 1, "TerritoryController::getAnalytics computes dealsClosed & quota attainment");
    assertOk($terrCtrl->destroy($terrId)->status === 200 && $terrCtrl->destroy('missing')->status === 404, "TerritoryController::destroy handles 200 & 404");

    $dnkRes = $terrCtrl->storeDoNotKnock(new Request('POST', [], ['address' => '999 No Knock Ln'], null, $userObj));
    assertOk($dnkRes->status === 201 && count($terrCtrl->getDoNotKnock(new Request('GET', [], [], null, $userObj))->data->all()) === 1, "TerritoryController storeDoNotKnock & getDoNotKnock");
    assertOk($terrCtrl->destroyDoNotKnock($dnkRes->data->id)->status === 200 && $terrCtrl->destroyDoNotKnock('missing')->status === 404, "TerritoryController::destroyDoNotKnock handles 200 & 404");

    echo "\nSummary: $passed passed, $failed failed.\n";
    exit($failed > 0 ? 1 : 0);
}
