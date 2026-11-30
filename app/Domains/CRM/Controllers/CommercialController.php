<?php
namespace App\Domains\CRM\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
class CommercialController extends CallbackController {
 public function handle(Request $request,string $path='') {
  [$tenant,$actor]=$this->actor($request);abort_if(strlen($request->getContent())>100000,413,'Request too large');
  $method=$request->method();$path=trim($path,'/');$body=$method==='GET'?$request->query():$request->json()->all();
  $action=['GET:'=>'list','POST:'=>'create','GET:settings'=>'settings_read','POST:settings'=>'settings','GET:options'=>'options'][$method.':'.$path]??null;
  if(!$action && preg_match('/^([0-9a-f-]{36})(?:\/(.*))?$/i',$path,$m)){
   $body['id']=$m[1];$suffix=$m[2]??'';
   $action=['GET:'=>'get','POST:'=>'update','POST:archive'=>'archive','POST:reopen'=>'reopen','GET:sites'=>'sites','POST:sites'=>'link_site','GET:contacts'=>'contacts','POST:contacts'=>'save_contact','GET:events'=>'events','GET:summary'=>'summary','GET:billing-statement'=>'billing_statement'][$method.':'.$suffix]??null;
   if(!$action && preg_match('/^(sites|contacts)\/([0-9a-f-]{36})(?:\/(archive|reopen|transfer))?$/i',$suffix,$n)){
    $body[$n[1]==='sites'?'site_id':'contact_id']=$n[2];$tail=$n[3]??'';
    if($n[1]==='sites')$action=['GET:'=>'site_get','POST:'=>'update_site','POST:archive'=>'archive_site','POST:reopen'=>'reopen_site','POST:transfer'=>'transfer_site'][$method.':'.$tail]??null;
    else $action=['POST:'=>'save_contact','POST:archive'=>'archive_contact'][$method.':'.$tail]??null;
   }
  }
  abort_unless($action,404,'Commercial endpoint not found');
  try{$row=DB::transaction(fn()=>DB::selectOne('SELECT commercial_api(CAST(? AS text),CAST(? AS uuid),CAST(? AS uuid),CAST(? AS jsonb)) AS result',[$action,$tenant,$actor,json_encode((object)$body,JSON_THROW_ON_ERROR)]));return response()->json(json_decode($row->result,true),200,['Cache-Control'=>'no-store']);}
  catch(QueryException $e){$status=['P0400'=>400,'P0401'=>401,'P0403'=>403,'P0404'=>404,'P0409'=>409,'P0503'=>503,'22P02'=>400,'22007'=>400,'22008'=>400,'22023'=>400,'23502'=>400,'23514'=>400,'23505'=>409][$e->errorInfo[0]??'']??500;return response()->json(['error'=>$status===500?'Commercial request failed':'Commercial request denied or invalid; reload if it changed'],$status);}
 }
}
