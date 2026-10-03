<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class AuditMiddleware {
    public function handle(Request \, Closure \) {
        \ = \(\);
        try {
            if (in_array(\->method(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
                if (\->is('api/*') && !\->is('api/auth/*') && !\->is('api/health')) {
                    \ = \->user() ? \->user()->tenant_id : '00000000-0000-0000-0000-000000000000';
                    \ = \->user() ? \->user()->id : null;
                    \ = \->user() ? \->user()->role : null;
                    
                    \ = explode('/', trim(\->path(), '/'));
                    \ = 'unknown';
                    \ = '00000000-0000-0000-0000-000000000000';
                    foreach (\ as \) {
                        if (in_array(\, ['api', 'v1'])) continue;
                        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', \)) {
                            \ = \;
                        } elseif (\ === 'unknown') {
                            \ = \;
                        }
                    }

                    DB::statement('
                        INSERT INTO audit_logs (id, tenant_id, actor_id, actor_role, action, entity_type, entity_id, new_values, ip_address, user_agent, created_at)
                        VALUES (gen_random_uuid(), ?::uuid, ?::uuid, ?, ?, ?, ?::uuid, ?::jsonb, ?, ?, NOW())
                    ', [
                        \, \, \, \->method(), \, \, 
                        json_encode(\->all()), \->ip(), \->userAgent()
                    ]);
                }
            }
        } catch (\Exception \) {}
        return \;
    }
}
