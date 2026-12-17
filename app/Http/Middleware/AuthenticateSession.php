<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AuthenticateSession
{
    public const STAFF = ['SUPER_ADMIN','MANAGER','DISPATCHER','CUSTOMER_SERVICE_REP','DOOR_TO_DOOR_SALES'];
    public function handle($request, $next = null)
    {
        $path = '/'.trim($request->path(), '/');
        if ($request->method() === 'OPTIONS' || in_array($path, ['/health','/api/v1/health','/api/v1/auth/login','/api/docs','/api/docs/json','/api/v1/webhooks/twilio/sms','/api/v1/webhooks/twilio/voice-gather','/api/v1/public/unsubscribe','/api/v1/webhooks/stripe'], true)) return $next($request);
        try {
            [$tenant, $id] = (new \App\Domains\CRM\Controllers\CallbackController)->actor($request);
            $claims = json_decode(base64_decode(strtr(explode('.', $request->bearerToken())[1], '-_', '+/')), true);
            $user = DB::connection('authentication')->table('users')->select('id','tenant_id','role','email')->where('id',$id)->first();
            abort_unless($user && $user->tenant_id === $tenant && $user->role === ($claims['role'] ?? null),401,'Session is no longer valid');
            $actor = ['id'=>$user->id, 'tenantId'=>$user->tenant_id, 'role'=>$user->role, 'email'=>$user->email];
            $request->attributes->set('actor', $actor);
            $request->attributes->set('tenant_id', $user->tenant_id);
            $request->attributes->set('user_id', $user->id);
            $request->attributes->set('user_role', $user->role);
            $request->setUserResolver(fn() => (object)array_merge($actor, ['tenant_id'=>$tenant]));
            $canonical = preg_match('#^/api/v1/(callbacks|inspections|devices|catalog|recurring|profitability|commercial|jobs|playbooks|safety|visit-calendar|inventory-scan|pricing|fleet|triage|voip|offline-sync)(/|$)#', $path);
            $roles = preg_match('#^/api/v1/(hr|finance|inventory|marketing|quotes|invoices|payments|commissions|expenses|accounting)(/|$)#', $path) ? ['SUPER_ADMIN','MANAGER'] : self::STAFF;
            abort_if(!$canonical && !in_array($user->role,$roles,true),403,'Insufficient permissions');
        } catch (HttpExceptionInterface $e) {
            return response()->json(['error'=>$e->getMessage()], $e->getStatusCode());
        } catch (\Throwable $e) {
            return response()->json(['error'=>'Authentication unavailable'],503);
        }
        $run = function ($operation) use ($request) {
            return DB::transaction(function () use ($request, $operation) {
                if (DB::getDriverName() === 'pgsql') {
                    if (getenv('DATABASE_ISOLATION_REQUIRED') === 'true') {
                        $role = DB::selectOne('SELECT current_user AS name, rolsuper, rolbypassrls FROM pg_roles WHERE rolname=current_user');
                        abort_unless($role->name === 'servicing_crm_runtime' && !$role->rolsuper && !$role->rolbypassrls,503,'Unsafe database role configuration');
                    }
                    DB::selectOne("SELECT set_config('app.jwt', ?, true)", [$request->bearerToken() ?? '']);
                }
                return $operation();
            });
        };
        $response = $run(fn() => $next($request));
        if ($response instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
            $callback = $response->getCallback();
            $response->setCallback(fn() => $run($callback));
        }
        return $response;
    }
}
