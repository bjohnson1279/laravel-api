<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Domains\Analytics\Controllers\AnalyticsController;
class SummaryReadsTest extends TestCase
{
    public function test_dashboard_uses_signed_identity_and_one_sql_aggregate(): void
    {
        $previous=getenv('JWT_SECRET');putenv('JWT_SECRET=summary-unit-key');
        try {
            $tenant='11111111-1111-4111-8111-111111111111';$actor='22222222-2222-4222-8222-222222222222';
            $encode=fn($value)=>rtrim(strtr(base64_encode(json_encode($value)),'+/','-_'),'=');
            $data=$encode(['alg'=>'HS256']).'.'.$encode(['id'=>$actor,'tenantId'=>$tenant,'exp'=>time()+300]);
            $jwt=$data.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256',$data,'summary-unit-key',true)),'+/','-_'),'=');
            DB::shouldReceive('selectOne')->once()->with('SELECT dashboard_summary(CAST(? AS uuid),CAST(? AS uuid)) AS result',[$tenant,$actor])->andReturn((object)['result'=>'{"mrr":250,"activeContractsCount":6}']);
            $request=Request::create('/analytics/dashboard','GET',[],[],[],['HTTP_AUTHORIZATION'=>'Bearer '.$jwt]);
            $response=(new AnalyticsController())->dashboard($request);
            $this->assertSame(250,$response->getData(true)['mrr']);
            $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        } finally {putenv($previous===false?'JWT_SECRET':'JWT_SECRET='.$previous);}
    }
}
