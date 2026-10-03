<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class UsageMetering {
    public function handle(Request \, Closure \) {
        \ = \(\);
        try {
            \ = \->user() ? \->user()->tenant_id : '00000000-0000-0000-0000-000000000000';
            if (\ && \->is('api/*')) {
                DB::statement('
                    INSERT INTO api_usage_metrics (id, tenant_id, endpoint, method, date, request_count)
                    VALUES (gen_random_uuid(), ?::uuid, ?, ?, CURRENT_DATE, 1)
                    ON CONFLICT (tenant_id, endpoint, method, date) 
                    DO UPDATE SET request_count = api_usage_metrics.request_count + 1
                ', [\, \->path(), \->method()]);
            }
        } catch (\Exception \) {}
        return \;
    }
}
