<?php

namespace Tests\Feature;

use App\Domains\CRM\Controllers\ContractController;
use App\Domains\CRM\Controllers\PropertyController;
use App\Domains\HR\Controllers\HrController;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\CanonicalTables;
use Tests\TestCase;

/** HR staff, training and onboarding documents; property photos; service contracts. */
class HrPropertyContractTest extends TestCase
{
    use CanonicalTables;

    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const OTHER_TENANT = '10000000-0000-4000-8000-000000000002';
    private const TECH = '20000000-0000-4000-8000-000000000001';
    private const OUTSIDER = '20000000-0000-4000-8000-000000000009';
    private const COURSE = '30000000-0000-4000-8000-000000000001';
    private const TASK = '40000000-0000-4000-8000-000000000001';
    private const CUSTOMER = '50000000-0000-4000-8000-000000000001';
    private const PROPERTY = '60000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->canonicalTables('users', 'training_courses', 'employee_certifications', 'employee_onboarding_tasks', 'employee_documents',
            'onboarding_checklists', 'commissions', 'property_photos', 'service_contracts', 'customers', 'properties');
        DB::table('users')->insert([
            ['id' => self::TECH, 'tenant_id' => self::TENANT, 'email' => 'b-tech@example.com', 'role' => 'TECHNICIAN', 'password_hash' => 'x'],
            ['id' => '20000000-0000-4000-8000-000000000002', 'tenant_id' => self::TENANT, 'email' => 'a-admin@example.com', 'role' => 'SUPER_ADMIN', 'password_hash' => 'x'],
            ['id' => '20000000-0000-4000-8000-000000000003', 'tenant_id' => self::TENANT, 'email' => 'customer@example.com', 'role' => 'CUSTOMER', 'password_hash' => 'x'],
            ['id' => self::OUTSIDER, 'tenant_id' => self::OTHER_TENANT, 'email' => 'other@example.com', 'role' => 'TECHNICIAN', 'password_hash' => 'x'],
        ]);
        DB::table('training_courses')->insert([
            ['id' => self::COURSE, 'tenant_id' => self::TENANT, 'title' => 'Ladder safety', 'is_mandatory' => true, 'validity_months' => 12],
            ['id' => '30000000-0000-4000-8000-000000000002', 'tenant_id' => self::OTHER_TENANT, 'title' => 'Not ours', 'is_mandatory' => false, 'validity_months' => 12],
        ]);
    }

    protected function tearDown(): void
    {
        // Uploads land in the real storage/app/private/uploads, the only place downloads are served from.
        foreach (DB::table('employee_documents')->pluck('file_path') as $path) {
            if (str_starts_with((string) $path, storage_path('app'))) @unlink($path);
        }
        parent::tearDown();
    }

    private function request(string $method = 'GET', array $data = [], array $files = [], string $role = 'SUPER_ADMIN'): Request
    {
        $request = Request::create('/api/v1/x', $method, $data, [], $files);
        $request->attributes->set('tenant_id', self::TENANT);
        $request->attributes->set('user_role', $role);
        return $request;
    }

    private function httpStatus(callable $call): int
    {
        try {
            $call();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
        $this->fail('Expected an HTTP exception');
    }

    public function test_staff_lists_non_customers_of_the_tenant_by_email(): void
    {
        $staff = (new HrController())->staff($this->request())->getData(true);
        $this->assertSame(['a-admin@example.com', 'b-tech@example.com'], array_column($staff, 'email'));
        $this->assertArrayNotHasKey('password_hash', $staff[0]);
        $this->assertSame(['Ladder safety'], array_column((new HrController())->courses($this->request())->getData(true), 'title'));
    }

    public function test_certifications_are_recorded_for_tenant_users_and_courses(): void
    {
        $hr = new HrController();
        $response = $hr->certifications($this->request('POST', ['userId' => self::TECH, 'courseId' => self::COURSE, 'expiresAt' => '2027-12-01']));
        $this->assertSame(201, $response->getStatusCode());
        $cert = $response->getData(true);
        $this->assertSame(['active', 'Ladder safety'], [$cert['status'], $cert['course']['title']]);
        $this->assertStringStartsWith('2027-12-01', DB::table('employee_certifications')->value('expires_at'));

        $this->assertSame(404, $this->httpStatus(fn () => $hr->certifications($this->request('POST', ['userId' => self::OUTSIDER, 'courseId' => self::COURSE]))));
        $this->assertSame(404, $this->httpStatus(fn () => $hr->certifications($this->request('POST', ['userId' => self::TECH, 'courseId' => '30000000-0000-4000-8000-000000000002']))));

        $staff = $hr->staff($this->request())->getData(true);
        $this->assertSame('Ladder safety', $staff[1]['certifications'][0]['course']['title']);
    }

    public function test_onboarding_upload_completes_the_task_and_downloads_back(): void
    {
        DB::table('onboarding_checklists')->insert(['id' => '70000000-0000-4000-8000-000000000001', 'tenant_id' => self::TENANT, 'role' => 'TECHNICIAN', 'task_name' => 'W-4', 'requires_document' => true]);
        DB::table('employee_onboarding_tasks')->insert(['id' => self::TASK, 'user_id' => self::TECH, 'checklist_id' => '70000000-0000-4000-8000-000000000001', 'status' => 'pending']);
        $hr = new HrController();

        $response = $hr->uploadDocument($this->request('POST', ['userId' => self::TECH, 'taskId' => self::TASK, 'documentType' => 'W4'], ['document' => UploadedFile::fake()->create('w4.pdf', 10, 'application/pdf')]));
        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame('completed', DB::table('employee_onboarding_tasks')->value('status'));

        $tasks = $hr->onboardingTasks($this->request(), self::TECH)->getData(true)['tasks'];
        $this->assertSame(['W-4', 'W4'], [$tasks[0]['checklist']['task_name'], $tasks[0]['documents'][0]['document_type']]);
        $this->assertSame([], $hr->onboardingTasks($this->request(), self::OUTSIDER)->getData(true)['tasks']);

        $documentId = $response->getData(true)['document']['id'];
        $download = $hr->downloadDocument($this->request(), $documentId);
        $this->assertInstanceOf(BinaryFileResponse::class, $download);
        $this->assertStringContainsString('no-store', $download->headers->get('Cache-Control'));
    }

    public function test_onboarding_upload_and_download_refuse_other_tenants_and_paths(): void
    {
        $hr = new HrController();
        $file = fn () => ['file' => UploadedFile::fake()->create('id.png', 5)];
        $this->assertSame(404, $this->httpStatus(fn () => $hr->uploadDocument($this->request('POST', ['userId' => self::OUTSIDER], $file()))));
        $this->assertSame(404, $this->httpStatus(fn () => $hr->uploadDocument($this->request('POST', ['userId' => self::TECH, 'taskId' => self::TASK], $file()))));

        $plain = $hr->uploadDocument($this->request('POST', ['userId' => self::TECH, 'documentType' => 'ID'], $file()));
        $this->assertNull($plain->getData(true)['document']['task_id']);

        DB::table('employee_documents')->insert([
            ['id' => '80000000-0000-4000-8000-000000000001', 'user_id' => self::TECH, 'document_type' => 'ID', 'file_path' => '/etc/passwd'],
            ['id' => '80000000-0000-4000-8000-000000000002', 'user_id' => self::OUTSIDER, 'document_type' => 'ID', 'file_path' => '/etc/passwd'],
        ]);
        $this->assertSame(404, $this->httpStatus(fn () => $hr->downloadDocument($this->request(), '80000000-0000-4000-8000-000000000001')), 'Files outside uploads are never served');
        $this->assertSame(404, $this->httpStatus(fn () => $hr->downloadDocument($this->request(), '80000000-0000-4000-8000-000000000002')));
    }

    public function test_property_photos_upload_and_list_newest_first(): void
    {
        Storage::fake('public');
        $properties = new PropertyController();
        DB::table('property_photos')->insert(['id' => '90000000-0000-4000-8000-000000000001', 'property_id' => self::PROPERTY, 'url' => '/old.jpg', 'uploaded_at' => '2026-01-01 00:00:00']);

        $response = $properties->uploadPhoto($this->request('POST', ['caption' => 'Wasp nest', 'tags' => '["exterior","eave"]'], ['photo' => UploadedFile::fake()->image('nest.jpg')]), self::PROPERTY);
        $this->assertSame(201, $response->getStatusCode());
        $photo = $response->getData(true);
        $this->assertStringStartsWith('/storage/uploads/photos/', $photo['url']);
        $this->assertSame(['exterior', 'eave'], json_decode($photo['tags'], true));
        Storage::disk('public')->assertExists(substr($photo['url'], strlen('/storage/')));

        $this->assertSame([$photo['url'], '/old.jpg'], array_column($properties->getPhotos(self::PROPERTY)->getData(true), 'url'));

        $untagged = $properties->uploadPhoto($this->request('POST', [], ['photo' => UploadedFile::fake()->image('a.png')]), self::PROPERTY)->getData(true);
        $this->assertNull($untagged['tags']);
    }

    public function test_contracts_are_tenant_scoped_and_checked_before_create(): void
    {
        DB::table('customers')->insert(['id' => self::CUSTOMER, 'user_id' => '20000000-0000-4000-8000-000000000003', 'name' => 'Pat']);
        DB::table('properties')->insert(['id' => self::PROPERTY, 'customer_id' => self::CUSTOMER, 'address' => '1 Main']);
        $contracts = new ContractController();
        $body = ['tenant_id' => self::OTHER_TENANT, 'customer_id' => self::CUSTOMER, 'property_id' => self::PROPERTY, 'cadence' => 'MONTHLY', 'start_date' => '2027-01-01', 'recurring_amount' => 49];

        $created = $contracts->store($this->request('POST', $body));
        $this->assertSame(201, $created->getStatusCode());
        $this->assertSame(self::TENANT, $created->getData(true)['tenant_id'], 'Tenant comes from the session, not the body');
        $this->assertCount(1, $contracts->index($this->request())->getData(true));

        $this->assertSame(403, $this->httpStatus(fn () => $contracts->store($this->request('POST', $body, [], 'TECHNICIAN'))));
        $this->assertSame(404, $this->httpStatus(fn () => $contracts->store($this->request('POST', ['property_id' => '60000000-0000-4000-8000-00000000dead'] + $body))));
        $this->assertSame(404, $this->httpStatus(fn () => $contracts->store($this->request('POST', ['customer_id' => '50000000-0000-4000-8000-00000000dead'] + $body))));
    }
}
