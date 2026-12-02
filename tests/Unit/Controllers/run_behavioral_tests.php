<?php
declare(strict_types=1);

// ============================================================================
// Lightweight Framework & SDK Stubs for Behavioral Controller Execution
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
    if (!function_exists('abort_unless')) {
        function abort_unless(mixed $cond, int $code, string $msg = ''): void {
            if (!$cond) {
                throw new \Symfony\Component\HttpKernel\Exception\TestHttpException($code, $msg);
            }
        }
    }
    if (!function_exists('abort_if')) {
        function abort_if(mixed $cond, int $code, string $msg = ''): void {
            if ($cond) {
                throw new \Symfony\Component\HttpKernel\Exception\TestHttpException($code, $msg);
            }
        }
    }
    if (!function_exists('response')) {
        function response(mixed $content = null, int $status = 200): object {
            return new class($content, $status) {
                public array $headers = [];
                public mixed $data = null;
                public mixed $callback = null;
                public function __construct(public mixed $content, public int $status) {}
                public function getStatusCode(): int { return $this->status; }
                public function header(string $k, string $v): self {
                    $this->headers[$k] = $v;
                    return $this;
                }
                public function json(mixed $data, int $status = 200, array $headers = []): self {
                    $this->data = $data;
                    $this->status = $status;
                    $this->headers = array_merge($this->headers, $headers);
                    return $this;
                }
                public function stream(callable $cb, int $status = 200, array $headers = []): self {
                    $this->callback = $cb;
                    $this->status = $status;
                    $this->headers = array_merge($this->headers, $headers);
                    return $this;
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

namespace Illuminate\Http {
    if (!class_exists(Request::class)) {
        class Request {
            public object $attributes;
            public function __construct(
                private string $method = 'GET',
                private array $queryParams = [],
                private array $jsonBody = [],
                private array $headersMap = [],
                private ?string $rawContent = null,
                private ?string $token = null,
                private array $inputs = []
            ) {
                $this->attributes = new class {
                    public array $bag = [];
                    public function set(string $k, mixed $v): void { $this->bag[$k] = $v; }
                    public function get(string $k, mixed $default = null): mixed { return $this->bag[$k] ?? $default; }
                };
            }
            public function __get(string $name): mixed {
                return $this->inputs[$name] ?? $this->jsonBody[$name] ?? $this->queryParams[$name] ?? null;
            }
            public function method(): string { return $this->method; }
            public function bearerToken(): ?string { return $this->token; }
            public function getContent(): string {
                return $this->rawContent ?? json_encode($this->jsonBody);
            }
            public function query(?string $key = null, mixed $default = null): mixed {
                if ($key === null) return $this->queryParams;
                return $this->queryParams[$key] ?? $default;
            }
            public function json(): object {
                $data = $this->jsonBody;
                return new class($data) {
                    public function __construct(private array $d) {}
                    public function all(): array { return $this->d; }
                };
            }
            public function header(string $key, mixed $default = null): mixed {
                $lower = strtolower($key);
                foreach ($this->headersMap as $k => $v) {
                    if (strtolower($k) === $lower) return $v;
                }
                return $default;
            }
            public function input(?string $key = null, mixed $default = null): mixed {
                if ($key === null) return $this->inputs;
                return $this->inputs[$key] ?? $this->jsonBody[$key] ?? $default;
            }
        }
    }
}

namespace Illuminate\Support\Facades {
    if (!class_exists(DB::class)) {
        class DB {
            public static array $calls = [];
            public static mixed $nextSelectOne = null;
            public static array $nextSelect = [];
            public static ?\Throwable $nextError = null;
            public static function reset(): void {
                self::$calls = [];
                self::$nextSelectOne = (object)['result' => json_encode(['ok' => true])];
                self::$nextSelect = [];
                self::$nextError = null;
            }
            public static function transaction(callable $fn): mixed { return $fn(); }
            public static function selectOne(string $sql, array $bindings = []): mixed {
                self::$calls[] = ['selectOne', $sql, $bindings];
                if (self::$nextError !== null) {
                    $err = self::$nextError;
                    self::$nextError = null;
                    throw $err;
                }
                return self::$nextSelectOne;
            }
            public static function select(string $sql, array $bindings = []): array {
                self::$calls[] = ['select', $sql, $bindings];
                return self::$nextSelect;
            }
            public static function statement(string $sql, array $bindings = []): bool {
                self::$calls[] = ['statement', $sql, $bindings];
                return true;
            }
        }
    }

    if (!class_exists(Cache::class)) {
        class Cache {
            public static array $store = [];
            public static function reset(): void { self::$store = []; }
            public static function get(string $k, mixed $d = null): mixed { return self::$store[$k] ?? $d; }
            public static function put(string $k, mixed $v, int $ttl = 60): bool { self::$store[$k] = $v; return true; }
            public static function increment(string $k): int {
                $val = (int)(self::$store[$k] ?? 0) + 1;
                self::$store[$k] = $val;
                return $val;
            }
        }
    }
}

namespace Carbon {
    if (!class_exists(Carbon::class)) {
        class Carbon {
            private \DateTimeImmutable $dt;
            public function __construct(string $time = 'now') { $this->dt = new \DateTimeImmutable($time); }
            public static function parse(string $time): self { return new self($time); }
            public function copy(): self { return clone $this; }
            public function addHours(int $h): self {
                $clone = clone $this;
                $clone->dt = $clone->dt->modify("+{$h} hours");
                return $clone;
            }
            public function __toString(): string { return $this->dt->format('Y-m-d H:i:s'); }
        }
    }
}

namespace Stripe\Exception {
    if (!class_exists(SignatureVerificationException::class)) {
        class SignatureVerificationException extends \RuntimeException {}
    }
}

namespace Stripe {
    if (!class_exists(StripeClient::class)) {
        class StripeClient {
            public function __construct(public ?string $key = null) {}
        }
    }
    if (!class_exists(Webhook::class)) {
        class Webhook {
            public static mixed $nextEvent = null;
            public static ?\Throwable $nextError = null;
            public static function constructEvent(string $payload, string $sig, ?string $secret): mixed {
                if (self::$nextError !== null) {
                    $e = self::$nextError;
                    self::$nextError = null;
                    throw $e;
                }
                return self::$nextEvent;
            }
        }
    }
}

namespace Twilio\TwiML {
    if (!class_exists(MessagingResponse::class)) {
        class MessagingResponse {
            public function __toString(): string { return '<Response/>'; }
        }
    }
    if (!class_exists(VoiceResponse::class)) {
        class VoiceResponse {
            public array $actions = [];
            public function say(string $msg): self { $this->actions[] = ['say', $msg]; return $this; }
            public function dial(string $num): self { $this->actions[] = ['dial', $num]; return $this; }
            public function __toString(): string { return '<Response/>'; }
        }
    }
}

namespace App\Models {
    if (!class_exists(CustomerPhone::class)) {
        class CustomerPhone {
            public static ?object $found = null;
            public static function where(string $k, mixed $v): object {
                return new class {
                    public function with(string $rel): self { return $this; }
                    public function first(): ?object { return CustomerPhone::$found; }
                };
            }
        }
    }
    if (!class_exists(ContactLog::class)) {
        class ContactLog {
            public static array $created = [];
            public static function create(array $attrs): object {
                self::$created[] = $attrs;
                return new class($attrs) {
                    public function __construct(private array $a) {}
                    public function toArray(): array { return $this->a; }
                };
            }
        }
    }
}

// ============================================================================
// Behavioral Controller Test Runner (13 Controllers)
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

    use App\Domains\Billing\Controllers\StripeWebhookController;
    use App\Domains\Billing\Services\StripeService;
    use App\Domains\Comms\Controllers\EventController;
    use App\Domains\Comms\Controllers\TwilioWebhookController;
    use App\Domains\CRM\Controllers\CallbackController;
    use App\Domains\CRM\Controllers\CatalogController;
    use App\Domains\CRM\Controllers\CommercialController;
    use App\Domains\CRM\Controllers\DeviceController;
    use App\Domains\CRM\Controllers\InspectionController;
    use App\Domains\CRM\Controllers\PlaybookController;
    use App\Domains\CRM\Controllers\ProfitabilityController;
    use App\Domains\CRM\Controllers\RecurringController;
    use App\Http\Controllers\Api\BookingController;
    use App\Http\Controllers\Api\SurveyController;
    use App\Models\ContactLog;
    use App\Models\CustomerPhone;
    use Illuminate\Database\QueryException;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\DB;
    use Stripe\Exception\SignatureVerificationException;
    use Stripe\Webhook;
    use Symfony\Component\HttpKernel\Exception\TestHttpException;

    $passed = 0;
    $failed = 0;

    function assertTrue(bool $cond, string $msg): void {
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

    echo "Running Laravel Behavioral Controller Tests (13 Controllers)...\n";

    $tenantUuid = '11111111-1111-1111-1111-111111111111';
    $actorUuid = '22222222-2222-2222-2222-222222222222';
    $itemUuid = '33333333-3333-3333-3333-333333333333';
    $subUuid = '44444444-4444-4444-4444-444444444444';

    putenv('JWT_SECRET=test-jwt-secret');
    $validJwt = makeJwt([
        'id' => $actorUuid,
        'tenantId' => $tenantUuid,
        'exp' => time() + 3600,
        'nbf' => time() - 60,
    ]);

    // ------------------------------------------------------------------------
    // 1. CallbackController::actor() + handle() (auth guards, actions, SSE, errors)
    // ------------------------------------------------------------------------
    $cbCtrl = new CallbackController();
    [$t, $a] = $cbCtrl->actor(new Request('GET', [], [], [], null, $validJwt));
    assertTrue($t === $tenantUuid && $a === $actorUuid, "CallbackController::actor validates HS256 JWT and extracts UUIDs");

    // Expired JWT -> 401
    try {
        $cbCtrl->actor(new Request('GET', [], [], [], null, makeJwt(['id' => $actorUuid, 'tenantId' => $tenantUuid, 'exp' => time() - 10])));
        assertTrue(false, "CallbackController::actor rejects expired JWT");
    } catch (TestHttpException $e) {
        assertTrue($e->getStatusCode() === 401, "CallbackController::actor rejects expired JWT with 401");
    }

    // Future nbf -> 401
    try {
        $cbCtrl->actor(new Request('GET', [], [], [], null, makeJwt(['id' => $actorUuid, 'tenantId' => $tenantUuid, 'exp' => time() + 3600, 'nbf' => time() + 600])));
        assertTrue(false, "CallbackController::actor rejects future nbf");
    } catch (TestHttpException $e) {
        assertTrue($e->getStatusCode() === 401, "CallbackController::actor rejects future nbf with 401");
    }

    // Missing secret -> 503
    putenv('JWT_SECRET=');
    try {
        $cbCtrl->actor(new Request('GET', [], [], [], null, $validJwt));
        assertTrue(false, "CallbackController::actor returns 503 when JWT_SECRET missing");
    } catch (TestHttpException $e) {
        assertTrue($e->getStatusCode() === 503, "CallbackController::actor returns 503 when JWT_SECRET missing");
    }
    putenv('JWT_SECRET=test-jwt-secret');

    // CallbackController routes & SQL error mapping
    DB::reset();
    $res = $cbCtrl->handle(new Request('GET', ['status' => 'open'], [], [], null, $validJwt), '');
    assertTrue($res->status === 200 && DB::$calls[0][2][0] === 'list', "CallbackController GET '' dispatches list");

    DB::reset();
    $res = $cbCtrl->handle(new Request('GET', [], [], [], null, $validJwt), "{$itemUuid}/attachments/{$subUuid}");
    assertTrue($res->status === 200 && DB::$calls[0][2][0] === 'attachment_get', "CallbackController GET uuid/attachments/uuid dispatches attachment_get");

    DB::reset();
    $res = $cbCtrl->handle(new Request('POST', [], ['note' => 'ok'], [], null, $validJwt), "{$itemUuid}/assess-coverage");
    assertTrue($res->status === 200 && DB::$calls[0][2][0] === 'assess', "CallbackController POST uuid/assess-coverage dispatches assess");

    DB::reset();
    $sseRes = $cbCtrl->handle(new Request('GET', [], [], [], null, $validJwt), 'events');
    assertTrue($sseRes->status === 200 && $sseRes->headers['Content-Type'] === 'text/event-stream', "CallbackController GET events returns SSE stream");

    DB::reset();
    DB::$nextError = new QueryException('P0409', 'SQLSTATE[P0409]: ERROR: Callback already resolved');
    $errRes = $cbCtrl->handle(new Request('POST', [], [], [], null, $validJwt), '');
    assertTrue($errRes->status === 409 && $errRes->data['error'] === 'Callback already resolved', "CallbackController maps P0409 QueryException to 409");

    try {
        $cbCtrl->handle(new Request('DELETE', [], [], [], null, $validJwt), 'unknown');
        assertTrue(false, "CallbackController returns 404 on unknown route");
    } catch (TestHttpException $e) {
        assertTrue($e->getStatusCode() === 404, "CallbackController returns 404 on unknown route");
    }

    // ------------------------------------------------------------------------
    // 2. PlaybookController
    // ------------------------------------------------------------------------
    $pbCtrl = new PlaybookController();
    DB::reset();
    $pbCtrl->handle(new Request('GET', [], [], [], null, $validJwt), 'completion-check');
    assertTrue(DB::$calls[0][2][0] === 'completion_check', "PlaybookController GET completion-check dispatches completion_check");

    DB::reset();
    $pbCtrl->handle(new Request('POST', [], ['notes' => 'done'], [], null, $validJwt), "{$itemUuid}/submit");
    assertTrue(DB::$calls[0][2][0] === 'submit', "PlaybookController POST uuid/submit dispatches submit");

    DB::reset();
    DB::$nextError = new QueryException('P0403', 'Forbidden');
    $pbErr = $pbCtrl->handle(new Request('GET', [], [], [], null, $validJwt), '');
    assertTrue($pbErr->status === 403, "PlaybookController maps P0403 to 403");

    // ------------------------------------------------------------------------
    // 3. CatalogController
    // ------------------------------------------------------------------------
    $catCtrl = new CatalogController();
    DB::reset();
    $catCtrl->handle(new Request('GET', [], [], [], null, $validJwt), 'compliance-summary');
    assertTrue(DB::$calls[0][2][0] === 'compliance_summary', "CatalogController GET compliance-summary dispatches compliance_summary");

    DB::reset();
    $catCtrl->handle(new Request('GET', [], [], [], null, $validJwt), "{$itemUuid}/documents/{$subUuid}");
    assertTrue(DB::$calls[0][2][0] === 'document_get', "CatalogController GET uuid/documents/uuid dispatches document_get");

    DB::reset();
    $catCtrl->handle(new Request('POST', [], [], [], null, $validJwt), "{$itemUuid}/activate");
    assertTrue(DB::$calls[0][2][0] === 'activate', "CatalogController POST uuid/activate dispatches activate");

    DB::reset();
    DB::$nextError = new QueryException('23505', 'Unique violation');
    assertTrue($catCtrl->handle(new Request('POST', [], [], [], null, $validJwt), '')->status === 409, "CatalogController maps 23505 to 409");

    // ------------------------------------------------------------------------
    // 4. RecurringController
    // ------------------------------------------------------------------------
    $recCtrl = new RecurringController();
    DB::reset();
    $recCtrl->handle(new Request('GET', [], [], [], null, $validJwt), 'settings');
    assertTrue(DB::$calls[0][2][0] === 'settings_read', "RecurringController GET settings dispatches settings_read");

    DB::reset();
    $recCtrl->handle(new Request('POST', [], [], [], null, $validJwt), "{$itemUuid}/resolve");
    assertTrue(DB::$calls[0][2][0] === 'resolve', "RecurringController POST uuid/resolve dispatches resolve");

    DB::reset();
    DB::$nextError = new QueryException('22P02', 'Bad UUID');
    assertTrue($recCtrl->handle(new Request('GET', [], [], [], null, $validJwt), '')->status === 400, "RecurringController maps 22P02 to 400");

    // ------------------------------------------------------------------------
    // 5. CommercialController
    // ------------------------------------------------------------------------
    $comCtrl = new CommercialController();
    DB::reset();
    $comCtrl->handle(new Request('GET', [], [], [], null, $validJwt), "{$itemUuid}/summary");
    assertTrue(DB::$calls[0][2][0] === 'summary', "CommercialController GET uuid/summary dispatches summary");

    DB::reset();
    $comCtrl->handle(new Request('POST', [], [], [], null, $validJwt), "{$itemUuid}/sites/{$subUuid}/archive");
    assertTrue(DB::$calls[0][2][0] === 'archive_site', "CommercialController POST uuid/sites/uuid/archive dispatches archive_site");

    DB::reset();
    $comCtrl->handle(new Request('POST', [], [], [], null, $validJwt), "{$itemUuid}/contacts/{$subUuid}/archive");
    assertTrue(DB::$calls[0][2][0] === 'archive_contact', "CommercialController POST uuid/contacts/uuid/archive dispatches archive_contact");

    DB::reset();
    DB::$nextError = new QueryException('P0404', 'Not found');
    assertTrue($comCtrl->handle(new Request('GET', [], [], [], null, $validJwt), '')->status === 404, "CommercialController maps P0404 to 404");

    // ------------------------------------------------------------------------
    // 6. DeviceController
    // ------------------------------------------------------------------------
    $devCtrl = new DeviceController();
    DB::reset();
    $devCtrl->handle(new Request('GET', [], [], [], null, $validJwt), 'lookup');
    assertTrue(DB::$calls[0][2][0] === 'lookup', "DeviceController GET lookup dispatches lookup");

    DB::reset();
    $devCtrl->handle(new Request('POST', [], [], [], null, $validJwt), "{$itemUuid}/record_service");
    assertTrue(DB::$calls[0][2][0] === 'record_service', "DeviceController POST uuid/record_service dispatches record_service");

    DB::reset();
    DB::$nextError = new QueryException('99999', 'Unknown');
    assertTrue($devCtrl->handle(new Request('GET', [], [], [], null, $validJwt), '')->status === 500, "DeviceController maps unknown SQLSTATE to 500");

    // ------------------------------------------------------------------------
    // 7. InspectionController
    // ------------------------------------------------------------------------
    $inspCtrl = new InspectionController();
    DB::reset();
    $inspCtrl->handle(new Request('POST', [], [], [], null, $validJwt), "{$itemUuid}/propose_treatment");
    assertTrue(DB::$calls[0][2][0] === 'propose_treatment', "InspectionController POST uuid/propose_treatment dispatches propose_treatment");

    DB::reset();
    $inspCtrl->handle(new Request('GET', [], [], [], null, $validJwt), "{$itemUuid}/attachments/{$subUuid}");
    assertTrue(DB::$calls[0][2][0] === 'attachment_get', "InspectionController GET uuid/attachments/uuid dispatches attachment_get");

    DB::reset();
    DB::$nextError = new QueryException('P0400', 'Invalid');
    assertTrue($inspCtrl->handle(new Request('GET', [], [], [], null, $validJwt), '')->status === 400, "InspectionController maps P0400 to 400");

    // ------------------------------------------------------------------------
    // 8. ProfitabilityController
    // ------------------------------------------------------------------------
    $profCtrl = new ProfitabilityController();
    DB::reset();
    $profCtrl->handle(new Request('GET', [], [], [], null, $validJwt), 'rollup');
    assertTrue(DB::$calls[0][2][0] === 'rollup', "ProfitabilityController GET rollup dispatches rollup");

    DB::reset();
    $profCtrl->handle(new Request('POST', [], ['amount' => 42], [], null, $validJwt), "{$itemUuid}/costs");
    assertTrue(DB::$calls[0][2][0] === 'record', "ProfitabilityController POST uuid/costs dispatches record");

    DB::reset();
    DB::$nextError = new QueryException('P0503', 'Unavailable');
    assertTrue($profCtrl->handle(new Request('GET', [], [], [], null, $validJwt), '')->status === 503, "ProfitabilityController maps P0503 to 503");

    // ------------------------------------------------------------------------
    // 9. StripeWebhookController
    // ------------------------------------------------------------------------
    $stripeCtrl = new StripeWebhookController(new StripeService());
    $missingSig = $stripeCtrl->handleWebhook(new Request('POST', [], [], [], '{}'));
    assertTrue($missingSig->status === 400 && $missingSig->data['error'] === 'Missing signature', "StripeWebhookController returns 400 on missing stripe-signature");

    Webhook::$nextError = new \UnexpectedValueException('Bad JSON');
    $badPayload = $stripeCtrl->handleWebhook(new Request('POST', [], [], ['stripe-signature' => 'sig'], '{bad'));
    assertTrue($badPayload->status === 400 && $badPayload->data['error'] === 'Invalid payload', "StripeWebhookController returns 400 on UnexpectedValueException");

    Webhook::$nextError = new SignatureVerificationException('Bad sig');
    $badSig = $stripeCtrl->handleWebhook(new Request('POST', [], [], ['stripe-signature' => 'sig'], '{}'));
    assertTrue($badSig->status === 400 && $badSig->data['error'] === 'Invalid signature', "StripeWebhookController returns 400 on SignatureVerificationException");

    Webhook::$nextEvent = (object)['type' => 'payment_intent.succeeded', 'data' => (object)['object' => (object)['id' => 'pi_1']]];
    $okPaid = $stripeCtrl->handleWebhook(new Request('POST', [], [], ['stripe-signature' => 'sig'], '{}'));
    assertTrue($okPaid->status === 200 && $okPaid->data['status'] === 'success', "StripeWebhookController handles payment_intent.succeeded");

    Webhook::$nextEvent = (object)['type' => 'payment_intent.payment_failed', 'data' => (object)['object' => (object)['id' => 'pi_2']]];
    $okFail = $stripeCtrl->handleWebhook(new Request('POST', [], [], ['stripe-signature' => 'sig'], '{}'));
    assertTrue($okFail->status === 200 && $okFail->data['status'] === 'success', "StripeWebhookController handles payment_intent.payment_failed");

    // ------------------------------------------------------------------------
    // 10. TwilioWebhookController
    // ------------------------------------------------------------------------
    $twilioCtrl = new TwilioWebhookController();
    Cache::reset();
    ContactLog::$created = [];
    CustomerPhone::$found = (object)[
        'customerId' => 'c-1',
        'customer' => (object)['user' => (object)['tenantId' => 't-1']],
    ];
    $smsResp = $twilioCtrl->handleInboundSms(new Request('POST', [], [], [], null, null, ['From' => '+15551234567', 'Body' => 'Need service']));
    assertTrue($smsResp->status === 200 && $smsResp->headers['Content-Type'] === 'text/xml' && count(ContactLog::$created) === 1, "TwilioWebhookController logs inbound SMS, broadcasts EventBus, returns TwiML XML");

    $voice1 = $twilioCtrl->handleVoiceGather(new Request('POST', [], [], [], null, null, ['Digits' => '1']));
    assertTrue($voice1->status === 200 && count($voice1->content->actions) === 2 && $voice1->content->actions[1][0] === 'dial', "TwilioWebhookController voice gather digit 1 dials customer service");

    $voiceBad = $twilioCtrl->handleVoiceGather(new Request('POST', [], [], [], null, null, ['Digits' => '9']));
    assertTrue($voiceBad->status === 200 && count($voiceBad->content->actions) === 1, "TwilioWebhookController voice gather invalid digit says goodbye");

    // ------------------------------------------------------------------------
    // 11. EventController
    // ------------------------------------------------------------------------
    $evtCtrl = new EventController();
    $evtStream = $evtCtrl->stream(new Request('GET'));
    assertTrue($evtStream->status === 200 && $evtStream->headers['Content-Type'] === 'text/event-stream' && is_callable($evtStream->callback), "EventController::stream returns SSE StreamedResponse with headers");

    // ------------------------------------------------------------------------
    // 12. BookingController
    // ------------------------------------------------------------------------
    $bookCtrl = new BookingController();
    $slotsRes = $bookCtrl->slots(new Request('GET', ['date' => '2026-06-15']));
    assertTrue($slotsRes->status === 200 && count($slotsRes->data) === 4 && $slotsRes->data[0]['time'] === '08:00', "BookingController::slots returns 4 available time slots");

    DB::reset();
    DB::$nextSelectOne = (object)['is_repeat' => true];
    $bookRes = $bookCtrl->store(new Request('POST', [], [], [], null, null, [
        'date' => '2026-06-15', 'time' => '10:00',
        'tenantId' => $tenantUuid, 'customerId' => 'c-1', 'propertyId' => 'p-1',
    ]));
    assertTrue($bookRes->status === 201 && $bookRes->data['status'] === 'booked' && $bookRes->data['jobStatus'] === 'scheduled' && $bookRes->data['autoApproved'] === true && count(DB::$calls) === 2, "BookingController::store auto-approves repeat customer as scheduled and returns 201");

    DB::reset();
    DB::$nextSelectOne = (object)['is_repeat' => false];
    $newBookRes = $bookCtrl->store(new Request('POST', [], [], [], null, null, [
        'date' => '2026-06-15', 'time' => '12:00',
        'tenantId' => $tenantUuid, 'customerId' => 'c-new', 'propertyId' => 'p-1',
    ]));
    assertTrue($newBookRes->status === 201 && $newBookRes->data['status'] === 'booked' && $newBookRes->data['jobStatus'] === 'draft' && $newBookRes->data['autoApproved'] === false && count(DB::$calls) === 2, "BookingController::store creates draft booking for new customer and returns 201");

    // ------------------------------------------------------------------------
    // 13. SurveyController
    // ------------------------------------------------------------------------
    $surveyCtrl = new SurveyController();
    DB::reset();
    DB::$nextSelect = [(object)['id' => 's-1', 'customer_name' => 'Alice', 'nps_score' => 10]];
    assertTrue(count($surveyCtrl->index()->data) === 1, "SurveyController::index returns surveys");

    DB::$nextSelectOne = null;
    assertTrue($surveyCtrl->show('missing')->status === 404, "SurveyController::show returns 404 when missing");
    DB::$nextSelectOne = (object)['id' => 's-1', 'nps_score' => 9];
    assertTrue($surveyCtrl->show('s-1')->status === 200, "SurveyController::show returns 200 when found");

    $createdSurvey = $surveyCtrl->store(new Request('POST', [], [], [], null, null, [
        'tenantId' => $tenantUuid, 'customerId' => 'c-1', 'jobId' => 'j-1', 'technicianId' => 'tech-1',
    ]));
    assertTrue($createdSurvey->status === 201 && $createdSurvey->data['status'] === 'created', "SurveyController::store returns 201");

    $badNps = $surveyCtrl->respond('s-1', new Request('POST', [], [], [], null, null, ['npsScore' => 11]));
    assertTrue($badNps->status === 400, "SurveyController::respond rejects out-of-range NPS score");

    $goodNps = $surveyCtrl->respond('s-1', new Request('POST', [], [], [], null, null, ['npsScore' => 9, 'comments' => 'Great!']));
    assertTrue($goodNps->status === 201 && $goodNps->data['status'] === 'submitted', "SurveyController::respond inserts response and marks completed");

    DB::$nextSelect = [(object)['nps_score' => 10], (object)['nps_score' => 8], (object)['nps_score' => 5], (object)['nps_score' => 9]];
    $dash = $surveyCtrl->npsDashboard()->data;
    assertTrue($dash['total'] === 4 && $dash['promoters'] === 2 && $dash['passives'] === 1 && $dash['detractors'] === 1 && (int)$dash['nps'] === 25, "SurveyController::npsDashboard computes NPS=25, promoters/passives/detractors");

    echo "\nSummary: $passed passed, $failed failed.\n";
    exit($failed > 0 ? 1 : 0);
}
