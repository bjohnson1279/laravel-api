<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class AuthController extends Controller
{
    public function me(Request $request) { return response()->json(['user'=>$request->attributes->get('actor')])->header('Cache-Control','no-store'); }
    public function login(Request $request) {
        $secret = getenv('JWT_SECRET');
        abort_unless($secret,503,'Sign-in is not configured');
        $email=$request->input('email'); $password=$request->input('password');
        abort_unless(is_string($email) && is_string($password) && strlen($email)<=255 && strlen($password)<=1024,400,'Email and password are required');
        $user=DB::connection('authentication')->table('users')->where('email',strtolower(trim($email)))->first();
        $hash=$user->password_hash ?? '';
        $valid=false;
        if (preg_match('/^pbkdf2_sha256:600000:([a-f0-9]{32}):([a-f0-9]{64})$/',$hash,$parts)) {
            $valid=hash_equals($parts[2],hash_pbkdf2('sha256',$password,$parts[1],600000,64));
        } else { hash_pbkdf2('sha256',$password,str_repeat('0',32),600000,64); }
        abort_unless($user && $valid && in_array($user->role,AuthenticateSession::STAFF,true),401,'Invalid email or password');
        $actor=['id'=>$user->id,'tenantId'=>$user->tenant_id,'role'=>$user->role,'email'=>$user->email];
        $encode=fn($v)=>rtrim(strtr(base64_encode(json_encode($v,JSON_THROW_ON_ERROR)),'+/','-_'),'=');
        $now=time(); $data=$encode(['alg'=>'HS256','typ'=>'JWT']).'.'.$encode(array_merge($actor,['iat'=>$now,'exp'=>$now+3600]));
        $token=$data.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256',$data,$secret,true)),'+/','-_'),'=');
        return response()->json(['token'=>$token,'user'=>$actor])->header('Cache-Control','no-store');
    }
}
