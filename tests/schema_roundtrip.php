<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Customer;
use App\Models\Property;

function requireSchema(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
DB::beginTransaction();
try {
    $files = glob(app_path('Models/*.php'));
    foreach ($files as $file) {
        $class = 'App\\Models\\'.basename($file, '.php');
        $class::query()->first();
    }
    $tenant = new Tenant; $tenant->name = 'Schema rollback fixture'; $tenant->business_hours = ['test'=>true]; $tenant->save();
    $user = new User; $user->tenant_id = $tenant->id; $user->email = Illuminate\Support\Str::uuid().'@schema.invalid';
    $user->password_hash = 'schema-test-placeholder'; $user->role = 'MANAGER'; $user->save();
    $customer = new Customer; $customer->user_id = $user->id; $customer->name = 'Schema fixture'; $customer->save();
    $second = new Customer; $second->user_id = $user->id; $second->name = 'Second SQL profile'; $second->save();
    $property = new Property; $property->customer_id = $customer->id; $property->address = 'Schema fixture';
    $property->lat = '12.3456789'; $property->lng = '-45.1234567'; $property->save(); $property->refresh(); $tenant->refresh();
    requireSchema(Illuminate\Support\Str::isUuid($tenant->id), 'UUID key mismatch');
    requireSchema($tenant->business_hours === ['test'=>true], 'JSON roundtrip mismatch');
    requireSchema($property->lat === '12.3456789', 'Numeric precision mismatch');
    requireSchema($tenant->created_at !== null, 'Timestamp roundtrip mismatch');
    requireSchema(Customer::where('user_id', $user->id)->count() === 2, 'Profile cardinality mismatch');
    requireSchema(!array_key_exists('password_hash', $user->toArray()), 'Password hash exposed');
} finally {
    DB::rollBack();
}
echo 'PASS: '.count($files).' Eloquent table reads and rolled-back UUID/JSON/decimal/cardinality writes'.PHP_EOL;
