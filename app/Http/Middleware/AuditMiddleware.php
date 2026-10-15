<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        try {
            if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
                if ($request->is('api/*') && !$request->is('api/auth/*') && !$request->is('api/v1/auth/*') && !$request->is('api/health')) {
                    $tenantId = $request->user() ? $request->user()->tenant_id : '00000000-0000-0000-0000-000000000000';
                    $actorId = $request->user() ? $request->user()->id : null;
                    $actorRole = $request->user() ? $request->user()->role : null;
                    
                    $segments = explode('/', trim($request->path(), '/'));
                    $entityType = 'unknown';
                    $entityId = '00000000-0000-0000-0000-000000000000';
                    foreach ($segments as $segment) {
                        if (in_array($segment, ['api', 'v1'])) continue;
                        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $segment)) {
                            $entityId = $segment;
                        } elseif ($entityType === 'unknown') {
                            $entityType = $segment;
                        }
                    }

                    DB::statement('
                        INSERT INTO audit_logs (id, tenant_id, actor_id, actor_role, action, entity_type, entity_id, new_values, ip_address, user_agent, created_at)
                        VALUES (gen_random_uuid(), ?::uuid, ?::uuid, ?, ?, ?, ?::uuid, ?::jsonb, ?, ?, NOW())
                    ', [
                        $tenantId, $actorId, $actorRole, $request->method(), $entityType, $entityId, 
                        json_encode($request->all()), $request->ip(), $request->userAgent()
                    ]);
                }
            }
        } catch (\Exception $e) {}
        return $response;
    }
}
