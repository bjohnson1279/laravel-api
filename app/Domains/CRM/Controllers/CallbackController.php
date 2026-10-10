<?php

namespace App\Domains\CRM\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class CallbackController extends Controller
{
    private function actor(Request $request): array
    {
        $secret = getenv('JWT_SECRET');
        abort_unless($secret, 503, 'Callback authentication is not configured');
        $token = $request->bearerToken();
        abort_unless($token, 401, 'Sign in to use callbacks');
        $parts = explode('.', $token);
        abort_unless(count($parts) === 3, 401, 'Invalid token');
        foreach ($parts as $part) abort_unless(preg_match('/^[A-Za-z0-9_-]+$/', $part), 401, 'Invalid token');
        $decode = static fn($value) => base64_decode(strtr($value, '-_', '+/'), true);
        $header = json_decode($decode($parts[0]) ?: '', true);
        $claims = json_decode($decode($parts[1]) ?: '', true);
        $signature = $decode($parts[2]);
        abort_unless(is_array($header) && ($header['alg'] ?? '') === 'HS256' && is_string($signature)
            && hash_equals(hash_hmac('sha256', $parts[0].'.'.$parts[1], $secret, true), $signature), 401, 'Invalid token');
        abort_unless(is_array($claims) && (is_int($claims['exp'] ?? null) || is_float($claims['exp'] ?? null)) && is_finite((float)$claims['exp']) && $claims['exp'] > time(), 401, 'Expired token');
        if (isset($claims['nbf'])) abort_unless((is_int($claims['nbf']) || is_float($claims['nbf'])) && is_finite((float)$claims['nbf']) && $claims['nbf'] <= time(), 401, 'Invalid token');
        $uuid = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
        abort_unless(is_string($claims['id'] ?? null) && is_string($claims['tenantId'] ?? null)
            && preg_match($uuid, $claims['id']) && preg_match($uuid, $claims['tenantId']), 401, 'Invalid identity');
        return [$claims['tenantId'], $claims['id']];
    }

    public function handle(Request $request, string $path = '')
    {
        [$tenant, $actor] = $this->actor($request);
        if ($request->method() === 'GET' && trim($path, '/') === 'events') {
            $load = fn() => DB::transaction(fn() => DB::selectOne('SELECT callback_api(?, CAST(? AS uuid), CAST(? AS uuid), CAST(? AS jsonb)) AS result', ['list',$tenant,$actor,'{}'])->result);
            $first = $load();
            return response()->stream(function () use ($request, $load, $first) {
                set_time_limit(0); $last = $first;
                echo "event: callbacks\ndata: ".$last."\n\n";
                if (ob_get_level()) ob_flush(); flush();
                while (!connection_aborted()) {
                    sleep(15);
                    try { $this->actor($request); $value = $load(); } catch (\Throwable $e) { break; }
                    if ($value !== $last) { $last = $value; echo "event: callbacks\ndata: ".$value."\n\n"; }
                    else echo ": keepalive\n\n";
                    if (ob_get_level()) ob_flush(); flush();
                }
            },200,['Content-Type'=>'text/event-stream','Cache-Control'=>'no-cache','X-Accel-Buffering'=>'no']);
        }
        abort_if(strlen($request->getContent()) > 1500000, 413, 'Request too large');
        $method = $request->method();
        $paths = [
            'GET:' => 'list', 'POST:' => 'create',
            'GET:settings' => 'settings', 'POST:settings' => 'settings', 'GET:options' => 'options',
            'GET:report' => 'report',
            'GET:policies' => 'policies', 'POST:policies' => 'create_policy', 'POST:policies/assign' => 'assign_policy',
        ];
        $body = $method === 'GET' ? $request->query() : $request->json()->all();
        $action = $paths[$method.':'.trim($path, '/')] ?? null;
        if (!$action && preg_match('/^([0-9a-f-]{36})(?:\/(.*))?$/i', trim($path, '/'), $match)) {
            $body['id'] = $match[1];
            $suffix = $match[2] ?? '';
            if ($method === 'GET' && $suffix === '') $action = 'get';
            if ($method === 'GET' && preg_match('/^attachments\/([0-9a-f-]{36})$/i', $suffix, $attachment)) {
                $action = 'attachment_get'; $body['attachment_id'] = $attachment[1];
            }
            if ($method === 'POST') $action = [
                'assess-coverage' => 'assess', 'decision' => 'decision', 'visits' => 'visit', 'outcome' => 'outcome',
                'visit-cost' => 'visit_cost',
                'visit-update' => 'visit_update',
                'quotes' => 'quote',
                'resolution' => 'resolve', 'reopen' => 'reopen', 'cancel' => 'cancel', 'reply' => 'reply',
                'accept-quote' => 'accept_quote', 'attachments' => 'attachment',
            ][$suffix] ?? null;
        }
        abort_unless($action, 404, 'Callback endpoint not found');
        try {
            $result = DB::transaction(fn() => DB::selectOne(
                'SELECT callback_api(CAST(? AS text), CAST(? AS uuid), CAST(? AS uuid), CAST(? AS jsonb)) AS result',
                [$action, $tenant, $actor, json_encode((object)$body, JSON_THROW_ON_ERROR)]
            ));
            return response()->json(json_decode($result->result, true));
        } catch (QueryException $exception) {
            $code = $exception->errorInfo[0] ?? '';
            $status = ['P0400'=>400, 'P0401'=>401, 'P0403'=>403, 'P0404'=>404, 'P0409'=>409, 'P0503'=>503,
                '22P02'=>400, '22007'=>400, '22008'=>400, '22023'=>400, '23502'=>400, '23514'=>400, '23505'=>409][$code] ?? 500;
            $message = str_starts_with($code, 'P0') ? preg_replace('/^.*ERROR:\s*/', '', explode("\n", $exception->errorInfo[2] ?? '')[0])
                : ($status === 400 ? 'Invalid callback fields' : 'Callback operation failed');
            return response()->json(['error' => $message], $status);
        }
    }
}
