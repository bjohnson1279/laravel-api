<?php
declare(strict_types=1);

// ============================================================================
// Quick-Win Parity Tests for Laravel:
// - Kernel schedule (billing:auto-charge, inventory:check-low-stock, marketing:process-followups)
// - ProcessLowStockInventory & ProcessAutomatedFollowups commands
// - ProcessNotificationQueue preference opt-out enforcement
// - TwilioWebhookController STOP opt-out persistence
// ============================================================================

namespace {
    if (!function_exists('env')) {
        function env(string $key, mixed $default = null): mixed {
            $val = getenv($key);
            return $val !== false ? $val : $default;
        }
    }
    if (!function_exists('now')) {
        function now(): string { return '2026-12-15 12:00:00'; }
    }
    if (!function_exists('response')) {
        function response(mixed $body = '', int $status = 200): object {
            return new class($body, $status) {
                public array $headers = [];
                public function __construct(public mixed $body, public int $status) {}
                public function header(string $k, string $v): self { $this->headers[$k] = $v; return $this; }
            };
        }
    }
}

namespace Illuminate\Console {
    if (!class_exists(Command::class)) {
        class Command {
            public array $infos = [];
            public function __construct() {}
            public function info(string $msg): void { $this->infos[] = $msg; }
        }
    }
}

namespace Illuminate\Console\Scheduling {
    if (!class_exists(Schedule::class)) {
        class Schedule {
            public array $events = [];
            public function command(string $cmd): object {
                $entry = (object)['command' => $cmd, 'frequency' => null];
                $this->events[] = $entry;
                return new class($entry) {
                    public function __construct(private object $e) {}
                    public function everyMinute(): self { $this->e->frequency = 'everyMinute'; return $this; }
                    public function hourly(): self { $this->e->frequency = 'hourly'; return $this; }
                    public function daily(): self { $this->e->frequency = 'daily'; return $this; }
                    public function dailyAt(string $time): self { $this->e->frequency = "dailyAt:{$time}"; return $this; }
                };
            }
        }
    }
}

namespace Illuminate\Foundation\Console {
    if (!class_exists(Kernel::class)) { class Kernel {} }
}

namespace Illuminate\Http {
    if (!class_exists(Request::class)) {
        class Request {
            public function __construct(private array $data = []) {}
            public function input(string $k, mixed $d = null): mixed { return $this->data[$k] ?? $d; }
        }
    }
}

namespace Illuminate\Support\Facades {
    if (!class_exists(DB::class)) {
        class DB {
            public static array $upserts = [];
            public static function table(string $table): object {
                return new class($table) {
                    public function __construct(private string $t) {}
                    public function updateOrInsert(array $match, array $vals): bool {
                        DB::$upserts[] = ['table' => $this->t, 'match' => $match, 'values' => $vals];
                        return true;
                    }
                };
            }
        }
    }
}

namespace App\Http\Controllers {
    if (!class_exists(Controller::class)) { class Controller {} }
}

namespace Twilio\TwiML {
    if (!class_exists(MessagingResponse::class)) {
        class MessagingResponse {
            public array $messages = [];
            public function message(string $m): void { $this->messages[] = $m; }
            public function __toString(): string {
                return '<Response>' . implode('', array_map(fn($m) => "<Message>{$m}</Message>", $this->messages)) . '</Response>';
            }
        }
    }
    if (!class_exists(VoiceResponse::class)) {
        class VoiceResponse {
            public function say(string $m): void {}
            public function dial(string $n): void {}
            public function __toString(): string { return '<Response/>'; }
        }
    }
}

namespace App\Domains\Comms\Services {
    if (!class_exists(NotificationService::class)) {
        class NotificationService {
            public array $sent = [];
            public function sendSMS(string $to, string $body): void { $this->sent[] = ['sms', $to, $body]; }
            public function sendEmail(string $to, ?string $subject, string $body): void { $this->sent[] = ['email', $to, $subject, $body]; }
            public function sendRobocall(string $to, string $body): void { $this->sent[] = ['voice', $to, $body]; }
        }
    }
    if (!class_exists(EventBus::class)) {
        class EventBus {
            public static array $events = [];
            public static function broadcastEvent(string $type, array $payload, ?string $tenantId = null): void {
                self::$events[] = [$type, $payload, $tenantId];
            }
        }
    }
}

namespace App\Models {
    class QwRecord {
        public function __construct(array $props = []) { foreach ($props as $k => $v) $this->$k = $v; }
        public function __get(string $k): mixed { return null; }
        public function update(array $a): bool { foreach ($a as $k => $v) $this->$k = $v; return true; }
        public function toArray(): array { return get_object_vars($this); }
    }
    class QwQuery {
        public function __construct(private array $items = []) {}
        public function where(...$a): self { return $this; }
        public function whereIn(...$a): self { return $this; }
        public function orderBy(...$a): self { return $this; }
        public function limit(...$a): self { return $this; }
        public function with(...$a): self { return $this; }
        public function get(): array { return $this->items; }
        public function first(): mixed { return $this->items[0] ?? null; }
    }
    class NotificationQueue {
        public static array $rows = [];
        public static function where(...$a): QwQuery { return new QwQuery(self::$rows); }
    }
    class NotificationPreference {
        public static array $byCustomer = [];
        public static function where(string $col, mixed $val): QwQuery {
            $row = self::$byCustomer[$val] ?? null;
            return new QwQuery($row ? [$row] : []);
        }
    }
    class InventoryItem {
        public static array $rows = [];
        public static function all(): array { return self::$rows; }
    }
    class PurchaseOrder {
        public static array $existing = [];
        public static array $created = [];
        public static function where(...$a): QwQuery { return new QwQuery(self::$existing); }
        public static function create(array $data): QwRecord { $r = new QwRecord($data); self::$created[] = $r; return $r; }
    }
    class User {
        public static array $rows = [];
        public static function where(...$a): QwQuery { return new QwQuery(self::$rows); }
    }
    class AutomatedFollowup {
        public static array $rows = [];
        public static function where(...$a): QwQuery { return new QwQuery(self::$rows); }
    }
    class CustomerEmail {
        public static array $rows = [];
        public static function where(...$a): QwQuery { return new QwQuery(self::$rows); }
    }
    class CustomerPhone {
        public static array $rows = [];
        public static function where(...$a): QwQuery { return new QwQuery(self::$rows); }
    }
    class ContactLog {
        public static array $created = [];
        public static function create(array $data): QwRecord { $r = new QwRecord($data); self::$created[] = $r; return $r; }
    }
}

namespace {
    require_once __DIR__ . '/../../../app/Console/Kernel.php';
    require_once __DIR__ . '/../../../app/Domains/Comms/Commands/ProcessNotificationQueue.php';
    require_once __DIR__ . '/../../../app/Domains/Comms/Controllers/TwilioWebhookController.php';
    require_once __DIR__ . '/../../../app/Domains/Dispatch/Commands/ProcessLowStockInventory.php';
    require_once __DIR__ . '/../../../app/Domains/Sales/Commands/ProcessAutomatedFollowups.php';

    $passed = 0; $failed = 0;
    function assertEq(mixed $actual, mixed $expected, string $msg): void {
        global $passed, $failed;
        if ($actual === $expected) { $passed++; }
        else { $failed++; echo "FAIL: {$msg} (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")\n"; }
    }
    function assertTrue(bool $cond, string $msg): void {
        global $passed, $failed;
        if ($cond) { $passed++; } else { $failed++; echo "FAIL: {$msg}\n"; }
    }

    // 1. Kernel schedules all 7 commands including new billing/inventory/marketing crons
    $kernel = new \App\Console\Kernel();
    $schedule = new \Illuminate\Console\Scheduling\Schedule();
    $ref = new \ReflectionMethod($kernel, 'schedule');
    $ref->setAccessible(true);
    $ref->invoke($kernel, $schedule);
    $cmds = array_map(fn($e) => $e->command, $schedule->events);
    assertEq(count($cmds), 7, 'Kernel schedules 7 commands');
    assertTrue(in_array('billing:auto-charge', $cmds, true), 'billing:auto-charge scheduled');
    assertTrue(in_array('inventory:check-low-stock', $cmds, true), 'inventory:check-low-stock scheduled');
    assertTrue(in_array('marketing:process-followups', $cmds, true), 'marketing:process-followups scheduled');

    // 2. ProcessLowStockInventory drafts PO and emails SUPER_ADMIN
    \App\Models\InventoryItem::$rows = [
        new \App\Models\QwRecord(['id' => 'i1', 'tenant_id' => 't1', 'name' => 'Termidor', 'sku' => 'TRM-1', 'quantity' => 3, 'minimum_threshold' => 10]),
        new \App\Models\QwRecord(['id' => 'i2', 'tenant_id' => 't1', 'name' => 'Gloves', 'sku' => 'GLV-1', 'quantity' => 50, 'minimum_threshold' => 10]),
    ];
    \App\Models\User::$rows = [new \App\Models\QwRecord(['email' => 'admin@example.com'])];
    $notif = new \App\Domains\Comms\Services\NotificationService();
    $invCmd = new \App\Domains\Dispatch\Commands\ProcessLowStockInventory();
    assertEq($invCmd->handle($notif), 0, 'ProcessLowStockInventory exits 0');
    assertEq(count(\App\Models\PurchaseOrder::$created), 1, 'Creates 1 draft PO for low-stock item');
    assertEq(\App\Models\PurchaseOrder::$created[0]->quantity, 20, 'Suggested quantity is 2x threshold');
    assertEq(count($notif->sent), 1, 'Emails admin on low stock');

    // 3. ProcessAutomatedFollowups sends due follow-up and marks sent
    $followup = new \App\Models\QwRecord([
        'id' => 'f1', 'customer_id' => 'c1', 'sent_status' => 'pending',
        'customer' => (object)['name' => 'Jane'], 'campaign' => (object)['name' => 'Spring'],
    ]);
    \App\Models\AutomatedFollowup::$rows = [$followup];
    \App\Models\CustomerEmail::$rows = [new \App\Models\QwRecord(['email_address' => 'jane@example.com'])];
    $notif2 = new \App\Domains\Comms\Services\NotificationService();
    $fuCmd = new \App\Domains\Sales\Commands\ProcessAutomatedFollowups();
    assertEq($fuCmd->handle($notif2), 0, 'ProcessAutomatedFollowups exits 0');
    assertEq($followup->sent_status, 'sent', 'Followup marked sent');
    assertEq(count($notif2->sent), 1, 'Followup email dispatched');

    // 4. ProcessNotificationQueue respects NotificationPreference opt-out
    $nBlocked = new \App\Models\QwRecord(['customer_id' => 'c-optout', 'type' => 'sms', 'to' => '+1555', 'body' => 'Hi', 'status' => 'pending']);
    $nAllowed = new \App\Models\QwRecord(['customer_id' => 'c-ok', 'type' => 'email', 'to' => 'a@b.com', 'subject' => 'Sub', 'body' => 'Hi', 'status' => 'pending']);
    \App\Models\NotificationQueue::$rows = [$nBlocked, $nAllowed];
    \App\Models\NotificationPreference::$byCustomer = [
        'c-optout' => new \App\Models\QwRecord(['sms_enabled' => false, 'email_enabled' => true, 'voice_enabled' => false]),
        'c-ok' => new \App\Models\QwRecord(['sms_enabled' => true, 'email_enabled' => true, 'voice_enabled' => false]),
    ];
    $notif3 = new \App\Domains\Comms\Services\NotificationService();
    $qCmd = new \App\Domains\Comms\Commands\ProcessNotificationQueue();
    assertEq($qCmd->handle($notif3), 0, 'ProcessNotificationQueue exits 0');
    assertEq($nBlocked->status, 'skipped', 'Opted-out SMS marked skipped');
    assertEq($nBlocked->error, 'Opted out', 'Opted-out error recorded');
    assertEq($nAllowed->status, 'sent', 'Allowed email marked sent');
    assertEq(count($notif3->sent), 1, 'Only allowed notification sent');

    // 5. TwilioWebhookController handles STOP opt-out
    \App\Models\CustomerPhone::$rows = [
        new \App\Models\QwRecord([
            'customerId' => 'c-stop',
            'customer' => (object)['user' => (object)['tenantId' => 't1']],
        ]),
    ];
    $ctrl = new \App\Domains\Comms\Controllers\TwilioWebhookController();
    $resp = $ctrl->handleInboundSms(new \Illuminate\Http\Request(['From' => '+15551111', 'Body' => ' STOP ']));
    assertEq($resp->status, 200, 'Twilio STOP returns 200');
    assertTrue(str_contains((string)$resp->body, 'unsubscribed'), 'Twilio STOP returns unsubscribe TwiML');
    assertEq(count(\Illuminate\Support\Facades\DB::$upserts), 1, 'Persisted notification_preferences opt-out');
    assertEq(\Illuminate\Support\Facades\DB::$upserts[0]['values']['sms_enabled'], false, 'sms_enabled set to false');

    echo "Laravel Quick-Win Parity Tests: {$passed} passed, {$failed} failed\n";
    exit($failed > 0 ? 1 : 0);
}
