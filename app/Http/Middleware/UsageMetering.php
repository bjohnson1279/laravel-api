<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UsageMetering
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        try {
            $tenantId = $request->user() ? $request->user()->tenant_id : '00000000-0000-0000-0000-000000000000';
            if ($tenantId && $request->is('api/*')) {
                DB::statement('
                    INSERT INTO api_usage_metrics (id, tenant_id, endpoint, method, date, request_count)
                    VALUES (gen_random_uuid(), ?::uuid, ?, ?, CURRENT_DATE, 1)
                    ON CONFLICT (tenant_id, endpoint, method, date) 
                    DO UPDATE SET request_count = api_usage_metrics.request_count + 1
                ', [$tenantId, $request->path(), $request->method()]);
            }
        } catch (\Exception $e) {}
        return $response;
    }
}
