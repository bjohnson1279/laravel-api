<?php
namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Http\Request;
use App\Domains\Dispatch\Controllers\JobController;

class JobPaginationTest extends TestCase
{
    public function test_lists_keep_array_contract_and_expose_cursor_headers(): void
    {
        $controller=new class extends JobController {
            public array $calls=[];
            protected function run(Request $request,string $action,array $body=[]) {
                $this->calls[]=[$action,$body];
                return ['items'=>[['id'=>'one']],'limit'=>10,'has_more'=>true,'next_cursor'=>'next'];
            }
        };
        $response=$controller->index(Request::create('/jobs?limit=10&cursor=prior','GET'));
        $this->assertSame([['id'=>'one']],$response->getData(true));
        $this->assertSame('next',$response->headers->get('X-Next-Cursor'));
        $this->assertSame('true',$response->headers->get('X-Has-More'));
        $this->assertSame(['list',['limit'=>'10','cursor'=>'prior']],$controller->calls[0]);
        $controller->calendar(Request::create('/jobs/calendar?from=2026-11-01&through=2026-12-01','GET'));
        $this->assertSame(['calendar',['from'=>'2026-11-01','through'=>'2026-12-01']],$controller->calls[1]);
    }
}
