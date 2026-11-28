<?php
declare(strict_types=1);

// ============================================================================
// Lightweight Eloquent & HttpKernel Stubs for All 79 Models + CanonicalSchema
// ============================================================================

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

namespace Illuminate\Database\Eloquent\Factories {
    if (!trait_exists(HasFactory::class)) { trait HasFactory {} }
}
namespace Illuminate\Database\Eloquent\Concerns {
    if (!trait_exists(HasUuids::class)) { trait HasUuids {} }
}
namespace Illuminate\Notifications {
    if (!trait_exists(Notifiable::class)) { trait Notifiable {} }
}
namespace Laravel\Sanctum {
    if (!trait_exists(HasApiTokens::class)) { trait HasApiTokens {} }
}

namespace Illuminate\Database\Eloquent\Relations {
    if (!class_exists(Relation::class)) {
        class Relation {
            public function __construct(public string $type, public string $related, public ?string $foreignKey = null) {}
            public function withPivot(string ...$cols): self { return $this; }
            public function withTimestamps(): self { return $this; }
            public function orderBy(string $col, string $dir = 'asc'): self { return $this; }
        }
    }
    if (!class_exists(BelongsTo::class)) { class BelongsTo extends Relation {} }
    if (!class_exists(HasMany::class)) { class HasMany extends Relation {} }
    if (!class_exists(HasOne::class)) { class HasOne extends Relation {} }
    if (!class_exists(BelongsToMany::class)) { class BelongsToMany extends Relation {} }
}

namespace Illuminate\Database\Eloquent {
    use Illuminate\Database\Eloquent\Relations\BelongsTo;
    use Illuminate\Database\Eloquent\Relations\BelongsToMany;
    use Illuminate\Database\Eloquent\Relations\HasMany;
    use Illuminate\Database\Eloquent\Relations\HasOne;

    if (!class_exists(Model::class)) {
        abstract class Model {
            protected $table = null;
            protected $primaryKey = 'id';
            protected $keyType = 'int';
            public $incrementing = true;
            public $timestamps = true;
            protected $casts = [];
            protected $fillable = [];
            protected $guarded = ['*'];
            protected array $attributes = [];

            public static array $hooks = [];

            public function __construct(array $attrs = []) {
                $this->attributes = $attrs;
                if (method_exists($this, 'initializeHasCanonicalSchema')) {
                    $this->initializeHasCanonicalSchema();
                }
            }

            public function getTable(): string { return (string)$this->table; }
            public function getKeyName(): string { return (string)$this->primaryKey; }
            public function getKey(): mixed { return $this->attributes[$this->primaryKey] ?? null; }
            public function setAttribute(string $k, mixed $v): void { $this->attributes[$k] = $v; }
            public function getCasts(): array { return $this->casts; }

            public static function saving(callable $cb): void { static::$hooks[static::class]['saving'][] = $cb; }
            public static function deleting(callable $cb): void { static::$hooks[static::class]['deleting'][] = $cb; }
            public static function creating(callable $cb): void { static::$hooks[static::class]['creating'][] = $cb; }

            public function belongsTo(string $related, ?string $fk = null, ?string $ownerKey = null): BelongsTo {
                return new BelongsTo('belongsTo', $related, $fk);
            }
            public function hasMany(string $related, ?string $fk = null, ?string $localKey = null): HasMany {
                return new HasMany('hasMany', $related, $fk);
            }
            public function hasOne(string $related, ?string $fk = null, ?string $localKey = null): HasOne {
                return new HasOne('hasOne', $related, $fk);
            }
            public function belongsToMany(string $related, ?string $table = null, ?string $fk = null, ?string $rk = null): BelongsToMany {
                return new BelongsToMany('belongsToMany', $related, $fk);
            }
        }
    }
}

namespace Illuminate\Foundation\Auth {
    if (!class_exists(User::class)) {
        class User extends \Illuminate\Database\Eloquent\Model {}
    }
}

namespace Illuminate\Foundation\Http {
    if (!class_exists(Kernel::class)) {
        class Kernel {}
    }
}

namespace Illuminate\Routing\Middleware {
    if (!class_exists(SubstituteBindings::class)) { class SubstituteBindings {} }
    if (!class_exists(ThrottleRequests::class)) { class ThrottleRequests {} }
}

// ============================================================================
// All 79 Eloquent Models + CanonicalSchema + Http Kernel Test Runner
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

    use App\Http\Kernel as HttpKernel;
    use App\Models\Concerns\CanonicalSchema;
    use App\Models\Customer;
    use App\Models\User;
    use Illuminate\Database\Eloquent\Model;
    use Illuminate\Database\Eloquent\Relations\Relation;
    use Illuminate\Routing\Middleware\SubstituteBindings;
    use Illuminate\Routing\Middleware\ThrottleRequests;

    $passed = 0;
    $failed = 0;

    function assertOk(bool $cond, string $msg): void {
        global $passed, $failed;
        if ($cond) {
            $passed++;
        } else {
            $failed++;
            fwrite(STDERR, "  [FAIL] $msg\n");
        }
    }

    echo "Running Laravel Models, CanonicalSchema & Http Kernel Suite...\n";

    // 1. CanonicalSchema unknown table throws LogicException
    try {
        CanonicalSchema::table('non_existent_table_xyz');
        assertOk(false, 'CanonicalSchema::table throws LogicException for unknown table');
    } catch (\LogicException $e) {
        assertOk(str_contains($e->getMessage(), 'Unknown canonical SQL table'), 'CanonicalSchema::table throws LogicException for unknown table');
    }

    // 2. Discover and instantiate ALL Eloquent models in app/Models/*.php
    $modelFiles = glob(__DIR__ . '/../../../app/Models/*.php');
    sort($modelFiles);
    assertOk(count($modelFiles) >= 75, 'Discovered at least 75 Eloquent models (' . count($modelFiles) . ')');

    $modelsChecked = 0;
    $relationsChecked = 0;
    $compositeModelFound = null;

    foreach ($modelFiles as $file) {
        $short = basename($file, '.php');
        $fqcn = "App\\Models\\{$short}";
        require_once $file;
        assertOk(class_exists($fqcn), "Model class {$fqcn} exists");

        $instance = new $fqcn();
        assertOk($instance instanceof Model, "{$short} extends Eloquent Model");
        $modelsChecked++;

        // Verify HasCanonicalSchema metadata initialized cleanly
        $schema = $instance->canonicalSchema();
        assertOk(isset($schema['columns']) && count($schema['columns']) > 0, "{$short} maps to canonical SQL table {$instance->getTable()}");
        assertOk($instance->incrementing === false && $instance->getAuthPasswordName() === 'password_hash', "{$short} initializes canonical schema metadata");
        $instance->getCreatedAtColumn();
        $instance->getUpdatedAtColumn();

        foreach ($schema['constraints'] as $c) {
            if ($c['kind'] === 'p' && count($c['columns']) > 1) {
                $compositeModelFound = $fqcn;
            }
        }

        // Invoke every zero-arg relationship method declared directly on the model
        $ref = new \ReflectionClass($fqcn);
        foreach ($ref->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
            if ($m->getDeclaringClass()->getName() !== $fqcn) continue;
            if ($m->isStatic() || $m->isConstructor() || $m->getNumberOfRequiredParameters() > 0) continue;
            $res = $m->invoke($instance);
            if ($res instanceof Relation) {
                assertOk(class_exists($res->related), "{$short}::{$m->getName()}() relates to existing class {$res->related}");
                $relationsChecked++;
            }
        }
    }

    // 3. Test HasCanonicalSchema::bootHasCanonicalSchema() hooks (UUID creation + composite-key guard)
    Customer::bootHasCanonicalSchema();
    $cust = new Customer();
    foreach (Model::$hooks[Customer::class]['creating'] ?? [] as $cb) {
        $cb($cust);
    }
    assertOk(is_string($cust->getKey()) && strlen($cust->getKey()) === 36, 'HasCanonicalSchema creating hook auto-generates UUID primary key');

    if ($compositeModelFound) {
        $compositeModelFound::bootHasCanonicalSchema();
        $comp = new $compositeModelFound();
        $caughtSave = false;
        try {
            foreach (Model::$hooks[$compositeModelFound]['saving'] ?? [] as $cb) { $cb($comp); }
        } catch (\LogicException $e) {
            $caughtSave = str_contains($e->getMessage(), 'Composite-key');
        }
        assertOk($caughtSave, "HasCanonicalSchema saving hook blocks direct write on composite-key model {$compositeModelFound}");

        $caughtDel = false;
        try {
            foreach (Model::$hooks[$compositeModelFound]['deleting'] ?? [] as $cb) { $cb($comp); }
        } catch (\LogicException $e) {
            $caughtDel = str_contains($e->getMessage(), 'Composite-key');
        }
        assertOk($caughtDel, "HasCanonicalSchema deleting hook blocks direct delete on composite-key model {$compositeModelFound}");
    }

    // 4. Test App\Http\Kernel configuration
    $httpKernel = new HttpKernel();
    $kRef = new \ReflectionClass($httpKernel);
    $groups = $kRef->getProperty('middlewareGroups');
    $groups->setAccessible(true);
    $aliases = $kRef->getProperty('middlewareAliases');
    $aliases->setAccessible(true);
    assertOk(in_array(SubstituteBindings::class, $groups->getValue($httpKernel)['api'] ?? [], true), 'Http\\Kernel registers SubstituteBindings in api group');
    assertOk(($aliases->getValue($httpKernel)['throttle'] ?? null) === ThrottleRequests::class, 'Http\\Kernel registers throttle alias');

    echo "Models checked: {$modelsChecked}, Relationships verified: {$relationsChecked}\n";
    echo "Summary: $passed passed, $failed failed.\n";
    exit($failed > 0 ? 1 : 0);
}
