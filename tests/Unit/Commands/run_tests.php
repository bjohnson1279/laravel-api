<?php
declare(strict_types=1);

// ============================================================================
// Lightweight Framework Stubs for Laravel Artisan Commands & Console Kernel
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
}

namespace Illuminate\Console {
    if (!class_exists(Command::class)) {
        class Command {
            public array $infos = [];
            public array $errors = [];
            public function __construct() {}
            public function info(string $msg): void { $this->infos[] = $msg; }
            public function error(string $msg): void { $this->errors[] = $msg; }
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
    if (!class_exists(Kernel::class)) {
        class Kernel {}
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

namespace Carbon {
    if (!class_exists(Carbon::class)) {
        class Carbon {
            private \DateTimeImmutable $dt;
            public static ?string $mockNow = null;
            public function __construct(string $time = 'now') { $this->dt = new \DateTimeImmutable($time); }
            public static function now(): self { return new self(self::$mockNow ?? 'now'); }
            public static function parse(string $time): self { return new self($time); }
            public function copy(): self { return clone $this; }
            public function addHours(int $h): self { $this->dt = $this->dt->modify("+{$h} hours"); return $this; }
            public function addDays(int $d): self { $this->dt = $this->dt->modify("+{$d} days"); return $this; }
            public function addMonth(): self { $this->dt = $this->dt->modify('+1 month'); return $this; }
            public function addMonths(int $m): self { $this->dt = $this->dt->modify("+{$m} months"); return $this; }
            public function addYear(): self { $this->dt = $this->dt->modify('+1 year'); return $this; }
            public function addYears(int $y): self { $this->dt = $this->dt->modify("+{$y} years"); return $this; }
            public function startOfDay(): self { $this->dt = $this->dt->setTime(0, 0, 0); return $this; }
            public function endOfDay(): self { $this->dt = $this->dt->setTime(23, 59, 59); return $this; }
            public function lt(self $other): bool { return $this->dt < $other->dt; }
            public function lte(self $other): bool { return $this->dt <= $other->dt; }
            public function toDateString(): string { return $this->dt->format('Y-m-d'); }
            public function __toString(): string { return $this->dt->format('Y-m-d H:i:s'); }
        }
    }
}

namespace Stripe {
    if (!class_exists(StripeClient::class)) {
        class StripeClient { public function __construct(public ?string $key = null) {} }
    }
}

namespace Twilio\Rest {
    if (!class_exists(Client::class)) {
        class Client { public function __construct(public string $sid, public string $token) {} }
    }
}

namespace App\Models {
    class CmdRecord {
        public function __construct(array $props = []) {
            foreach ($props as $k => $v) $this->$k = $v;
        }
        public function __get(string $name): mixed { return null; }
        public function update(array $attrs): bool {
            foreach ($attrs as $k => $v) $this->$k = $v;
            return true;
        }
    }

    class CmdQuery implements \IteratorAggregate {
        public function __construct(private array $items = []) {}
        public function getIterator(): \Traversable { return new \ArrayIterator($this->items); }
        public function with(mixed $rels): self { return $this; }
        public function where(string $k, mixed $v): self {
            return new self(array_values(array_filter($this->items, fn($r) => ($r->$k ?? null) === $v)));
        }
        public function whereBetween(string $k, array $range): self { return $this; }
        public function orderBy(string $k, string $dir = 'asc'): self { return $this; }
        public function limit(int $n): self { return new self(array_slice($this->items, 0, $n)); }
        public function get(): self { return $this; }
        public function first(): mixed { return $this->items[0] ?? null; }
    }

    trait CmdModel {
        public static array $seed = [];
        public static array $created = [];
        public static function reset(): void { static::$seed = []; static::$created = []; }
        public static function with(mixed $rels): CmdQuery { return new CmdQuery(static::$seed); }
        public static function where(string $k, mixed $v): CmdQuery { return (new CmdQuery(static::$seed))->where($k, $v); }
        public static function create(array $attrs): object {
            $cls = static::class;
            $obj = new $cls(array_merge(['id' => 'id-' . (count(static::$created) + 1)], $attrs));
            static::$created[] = $obj;
            static::$seed[] = $obj;
            return $obj;
        }
    }

    if (!class_exists(NotificationQueue::class)) { class NotificationQueue extends CmdRecord { use CmdModel; } }
    if (!class_exists(Job::class)) { class Job extends CmdRecord { use CmdModel; } }
    if (!class_exists(ServiceContract::class)) { class ServiceContract extends CmdRecord { use CmdModel; } }
    if (!class_exists(CustomerEmail::class)) { class CustomerEmail extends CmdRecord { use CmdModel; } }
}

// ============================================================================
// Command & Console Kernel Test Runner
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

    use App\Console\Kernel;
    use App\Domains\Billing\Commands\AutoChargeRecurringContracts;
    use App\Domains\Billing\Services\StripeService;
    use App\Domains\Comms\Commands\GeneratePreVisitNotifications;
    use App\Domains\Comms\Commands\ProcessNotificationQueue;
    use App\Domains\Comms\Services\NotificationService;
    use App\Domains\CRM\Commands\CalculateHealthScores;
    use App\Domains\CRM\Services\HealthScoreService;
    use App\Domains\Dispatch\Commands\GenerateRecurringJobs;
    use App\Models\CustomerEmail;
    use App\Models\Job;
    use App\Models\NotificationQueue;
    use App\Models\ServiceContract;
    use Carbon\Carbon;
    use Illuminate\Console\Scheduling\Schedule;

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

    echo "Running Laravel Artisan Commands & Console Kernel Unit Tests...\n";

    // ------------------------------------------------------------------------
    // 1. ProcessNotificationQueue
    // ------------------------------------------------------------------------
    NotificationQueue::reset();
    $smsN = NotificationQueue::create(['id' => 'n-sms', 'status' => 'pending', 'type' => 'sms', 'to' => '+15551112222', 'body' => 'Hello SMS']);
    $emailN = NotificationQueue::create(['id' => 'n-email', 'status' => 'pending', 'type' => 'email', 'to' => 'a@b.com', 'subject' => 'Subj', 'body' => 'Body']);
    $callN = NotificationQueue::create(['id' => 'n-call', 'status' => 'pending', 'type' => 'robocall', 'to' => '+15551112222', 'body' => 'Call msg']);
    $failN = NotificationQueue::create(['id' => 'n-fail', 'status' => 'pending', 'type' => 'sms', 'to' => 'FAIL', 'body' => 'Boom']);

    $fakeNotifSvc = new class extends NotificationService {
        public array $dispatched = [];
        public function __construct() {}
        public function sendSMS($to, $body) {
            if ($to === 'FAIL') throw new \Exception('Twilio error');
            $this->dispatched[] = ['sms', $to, $body];
            return ['success' => true];
        }
        public function sendEmail($to, $subject, $text, $html = null) {
            $this->dispatched[] = ['email', $to, $subject, $text];
            return ['success' => true];
        }
        public function sendRobocall($to, $message) {
            $this->dispatched[] = ['robocall', $to, $message];
            return ['success' => true];
        }
    };

    $procCmd = new ProcessNotificationQueue();
    $rc = $procCmd->handle($fakeNotifSvc);
    assertOk($rc === 0 && count($fakeNotifSvc->dispatched) === 3, "ProcessNotificationQueue dispatches sms, email, and robocall");
    assertOk($smsN->status === 'sent' && $emailN->status === 'sent' && $callN->status === 'sent', "ProcessNotificationQueue marks dispatched notifications sent");
    assertOk($failN->status === 'failed' && $failN->error === 'Twilio error', "ProcessNotificationQueue marks failing notification failed with error");

    // ------------------------------------------------------------------------
    // 2. GeneratePreVisitNotifications
    // ------------------------------------------------------------------------
    Job::reset();
    NotificationQueue::reset();
    Job::create([
        'id' => 'job-upcoming-1', 'tenant_id' => 't-1', 'customer_id' => 'c-1',
        'status' => 'scheduled', 'scheduled_start' => '2026-06-10 10:00:00',
        'customer' => (object)['name' => 'Alice Smith'],
    ]);
    Job::create([
        'id' => 'job-already-notified', 'tenant_id' => 't-1', 'customer_id' => 'c-2',
        'status' => 'scheduled', 'scheduled_start' => '2026-06-10 10:30:00',
        'customer' => (object)['name' => 'Bob Jones'],
    ]);
    NotificationQueue::create(['id' => 'existing', 'job_id' => 'job-already-notified', 'type' => 'pre_visit_reminder', 'status' => 'pending']);

    $preVisitCmd = new GeneratePreVisitNotifications();
    $preVisitCmd->handle();
    assertOk(count(NotificationQueue::$created) === 2, "GeneratePreVisitNotifications creates reminder only for un-notified upcoming job");
    assertOk(NotificationQueue::$created[1]->job_id === 'job-upcoming-1' && NotificationQueue::$created[1]->contact_target === 'Alice Smith', "GeneratePreVisitNotifications sets job_id and contact_target");

    // ------------------------------------------------------------------------
    // 3. CalculateHealthScores
    // ------------------------------------------------------------------------
    $hsCmd = new CalculateHealthScores();
    $okHsSvc = new class extends HealthScoreService {
        public bool $called = false;
        public function calculateForAllCustomers() { $this->called = true; }
    };
    $hsCmd->handle($okHsSvc);
    assertOk($okHsSvc->called && count($hsCmd->infos) === 2 && count($hsCmd->errors) === 0, "CalculateHealthScores invokes HealthScoreService and logs completion");

    $badHsSvc = new class extends HealthScoreService {
        public function calculateForAllCustomers() { throw new \Exception('DB timeout'); }
    };
    $hsCmd->handle($badHsSvc);
    assertOk(count($hsCmd->errors) === 1 && str_contains($hsCmd->errors[0], 'DB timeout'), "CalculateHealthScores catches exception and logs error");

    // ------------------------------------------------------------------------
    // 4. GenerateRecurringJobs (all 6 cadences + email fallback)
    // ------------------------------------------------------------------------
    Carbon::$mockNow = '2026-06-01 09:00:00';
    ServiceContract::reset();
    Job::reset();
    NotificationQueue::reset();
    CustomerEmail::reset();

    CustomerEmail::create(['customer_id' => 'c-1', 'is_primary' => true, 'email_address' => 'alice@example.com']);
    $cadences = [
        ['id' => 'sc-mon', 'cadence' => 'MONTHLY', 'start_date' => '2026-05-15', 'customer_id' => 'c-1', 'name' => 'Alice'],
        ['id' => 'sc-bi', 'cadence' => 'BI_MONTHLY', 'start_date' => '2026-04-15', 'customer_id' => 'c-2', 'name' => 'Bob'],
        ['id' => 'sc-qtr', 'cadence' => 'QUARTERLY', 'start_date' => '2026-03-15', 'customer_id' => 'c-2', 'name' => 'Bob'],
        ['id' => 'sc-semi', 'cadence' => 'SEMI_ANNUALLY', 'start_date' => '2025-12-15', 'customer_id' => 'c-2', 'name' => 'Bob'],
        ['id' => 'sc-ann', 'cadence' => 'ANNUALLY', 'start_date' => '2025-06-15', 'customer_id' => 'c-2', 'name' => 'Bob'],
        ['id' => 'sc-once', 'cadence' => 'ONE_TIME', 'start_date' => '2025-01-01', 'customer_id' => 'c-2', 'name' => 'Bob'],
    ];
    foreach ($cadences as $c) {
        ServiceContract::create([
            'id' => $c['id'], 'tenant_id' => 't-1', 'customer_id' => $c['customer_id'],
            'property_id' => 'p-1', 'status' => 'active', 'cadence' => $c['cadence'],
            'start_date' => $c['start_date'], 'customer' => (object)['name' => $c['name']],
        ]);
    }

    $genJobsCmd = new GenerateRecurringJobs();
    $genJobsCmd->handle();
    assertOk(count(Job::$created) === 5, "GenerateRecurringJobs creates 5 jobs across MONTHLY/BI_MONTHLY/QUARTERLY/SEMI_ANNUALLY/ANNUALLY and skips ONE_TIME");
    assertOk(NotificationQueue::$created[0]->contact_target === 'alice@example.com', "GenerateRecurringJobs uses primary CustomerEmail when present");
    assertOk(NotificationQueue::$created[1]->contact_target === 'Bob', "GenerateRecurringJobs falls back to customer name when no primary email");
    Carbon::$mockNow = null;

    // ------------------------------------------------------------------------
    // 5. AutoChargeRecurringContracts
    // ------------------------------------------------------------------------
    $autoChargeCmd = new AutoChargeRecurringContracts(new StripeService());
    $autoChargeCmd->handle();
    assertOk(count($autoChargeCmd->infos) === 1, "AutoChargeRecurringContracts executes handle() cleanly");

    // ------------------------------------------------------------------------
    // 6. Console Kernel Schedule & Registered Commands
    // ------------------------------------------------------------------------
    $kernel = new Kernel();
    $ref = new \ReflectionClass($kernel);
    $cmdsProp = $ref->getProperty('commands');
    $cmdsProp->setAccessible(true);
    assertOk(count($cmdsProp->getValue($kernel)) === 7, "Console Kernel registers all 7 Artisan commands");

    $schedMethod = $ref->getMethod('schedule');
    $schedMethod->setAccessible(true);
    $schedule = new Schedule();
    $schedMethod->invoke($kernel, $schedule);
    assertOk(count($schedule->events) === 7, "Console Kernel schedules all 7 recurring commands");
    assertOk($schedule->events[0]->command === 'notifications:process' && $schedule->events[0]->frequency === 'everyMinute', "Console Kernel schedules notifications:process everyMinute");
    assertOk($schedule->events[3]->command === 'jobs:generate' && $schedule->events[3]->frequency === 'daily', "Console Kernel schedules jobs:generate daily");

    echo "\nSummary: $passed passed, $failed failed.\n";
    exit($failed > 0 ? 1 : 0);
}
