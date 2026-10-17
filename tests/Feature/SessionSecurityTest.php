<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
class SessionSecurityTest extends TestCase
{
    private function token(array $changes=[]): string {
        $encode=fn($v)=>rtrim(strtr(base64_encode(json_encode($v)),'+/','-_'),'=');
        $data=$encode(['alg'=>'HS256']).'.'.$encode(array_merge(['id'=>'11111111-1111-4111-8111-111111111111','tenantId'=>'22222222-2222-4222-8222-222222222222','role'=>'MANAGER','exp'=>time()+3600],$changes));
        return $data.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256',$data,'test-secret',true)),'+/','-_'),'=');
    }
    public function test_missing_and_expired_tokens_fail_before_controller_queries(): void {
        putenv('JWT_SECRET=test-secret');
        DB::shouldReceive('table')->never();
        $this->getJson('/api/v1/customers')->assertStatus(401);
        $this->withToken($this->token(['exp'=>0]))->getJson('/api/v1/customers')->assertStatus(401);
        $this->withHeader('X-Tenant-Id','22222222-2222-4222-8222-222222222222')->withHeader('Authorization','')->getJson('/api/v1/hr/staff')->assertStatus(401);
    }
    public function test_changed_database_role_invalidates_token(): void {
        putenv('JWT_SECRET=test-secret');
        DB::shouldReceive('connection')->with('authentication')->andReturnSelf();
        DB::shouldReceive('table')->with('users')->andReturnSelf();
        DB::shouldReceive('select')->andReturnSelf(); DB::shouldReceive('where')->andReturnSelf();
        DB::shouldReceive('first')->andReturn((object)['id'=>'11111111-1111-4111-8111-111111111111','tenant_id'=>'22222222-2222-4222-8222-222222222222','role'=>'TECHNICIAN','email'=>'test@example.invalid']);
        $this->withToken($this->token())->getJson('/api/v1/hr/staff')->assertStatus(401);
    }
    public function test_technician_role_is_denied_staff_route(): void {
        putenv('JWT_SECRET=test-secret');
        DB::shouldReceive('connection')->with('authentication')->andReturnSelf();
        DB::shouldReceive('table')->with('users')->andReturnSelf();
        DB::shouldReceive('select')->andReturnSelf(); DB::shouldReceive('where')->andReturnSelf();
        DB::shouldReceive('first')->andReturn((object)['id'=>'11111111-1111-4111-8111-111111111111','tenant_id'=>'22222222-2222-4222-8222-222222222222','role'=>'TECHNICIAN','email'=>'test@example.invalid']);
        $this->withToken($this->token(['role'=>'TECHNICIAN']))->getJson('/api/v1/hr/staff')->assertStatus(403);
    }
}
