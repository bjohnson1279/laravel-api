<?php
namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\CatalogVersion;
use LogicException;

class SchemaContractTest extends TestCase
{
    public function test_all_models_use_canonical_columns_keys_and_casts(): void
    {
        $contract = json_decode(file_get_contents(resource_path('schema-contract.json')), true, 512, JSON_THROW_ON_ERROR);
        $tables = [];
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            $model = new $class;
            $table = $model->getTable();
            $tables[] = $table;
            $this->assertSame($contract['tables'][$table], $model->canonicalSchema());
            $columns = $contract['tables'][$table]['columns'];
            $this->assertFalse($model->getIncrementing());
            $this->assertSame([], array_values(array_diff($model->getFillable(), array_keys($columns))), $class);
            $this->assertSame([], array_values(array_diff(array_keys($model->getCasts()), array_keys($columns))), $class);
            foreach ($columns as $name => $column) {
                if (preg_match('/^numeric\(\d+,(\d+)\)$/', $column['type'], $match)) $this->assertSame('decimal:'.$match[1], $model->getCasts()[$name]);
                if ($column['type'] === 'jsonb') $this->assertSame('array', $model->getCasts()[$name]);
                if ($column['type'] === 'boolean') $this->assertSame('boolean', $model->getCasts()[$name]);
            }
            $this->assertSame(isset($columns['created_at']) ? 'created_at' : null, $model->getCreatedAtColumn());
            $this->assertSame(isset($columns['updated_at']) ? 'updated_at' : null, $model->getUpdatedAtColumn());
        }
        sort($tables); $expected = array_keys($contract['tables']); sort($expected);
        $this->assertSame($expected, $tables);
        $user = new User; $user->password_hash = 'schema-test-placeholder';
        $this->assertArrayNotHasKey('password_hash', $user->toArray());
        $this->assertSame('password_hash', $user->getAuthPasswordName());
    }

    public function test_composite_key_writes_require_the_canonical_commands(): void
    {
        config(['database.default' => 'pgsql']);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Composite-key records must be changed through canonical SQL commands.');
        (new CatalogVersion)->save();
    }
    public function test_employee_relationships_reference_canonical_columns(): void
    {
        $this->assertSame('user_id',(new \App\Models\EmployeeDocument)->user()->getForeignKeyName());
        $task=new \App\Models\EmployeeOnboardingTask;
        $this->assertSame('user_id',$task->user()->getForeignKeyName());
        $this->assertSame('checklist_id',$task->checklist()->getForeignKeyName());
        $this->assertSame('task_id',$task->documents()->getForeignKeyName());
        $this->assertSame('course_id',(new \App\Models\EmployeeCertification)->course()->getForeignKeyName());
        $this->assertSame('author_id',(new \App\Models\InternalNote)->author()->getForeignKeyName());
    }

    public function test_legacy_controllers_extend_the_application_base(): void
    {
        foreach ([\App\Domains\Billing\Controllers\FinanceController::class,\App\Domains\Billing\Controllers\StripeWebhookController::class,\App\Domains\Sales\Controllers\AgreementController::class,\App\Domains\Sales\Controllers\MarketingController::class] as $controller) {
            $this->assertTrue(is_subclass_of($controller,\App\Http\Controllers\Controller::class));
        }
    }
}
