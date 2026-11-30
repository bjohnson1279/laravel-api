<?php
namespace App\Domains\CRM\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class InspectionController extends CallbackController {
 public function handle(Request $request,string $path='') {
  [$tenant,$actor]=$this->actor($request);
  abort_if(strlen($request->getContent())>1500000,413,'Request too large');
  $method=$request->method();$path=trim($path,'/');
  $body=$method==='GET'?$request->query():$request->json()->all();
  $action=['GET:'=>'list','POST:'=>'create','GET:settings'=>'settings','POST:settings'=>'settings','GET:options'=>'options'][$method.':'.$path]??null;
  if (!$action && preg_match('/^([0-9a-f-]{36})(?:\/(.*))?$/i',$path,$m)) {
   $body['id']=$m[1];$suffix=$m[2]??'';
   if ($method==='GET' && $suffix==='') $action='get';
   if ($method==='GET' && $suffix==='proposals') $action='list_proposals';
   if ($method==='POST' && in_array($suffix,['start','save','submit','review','cancel','attachment','propose_treatment','record_consent','decline_proposal'],true)) $action=$suffix;
   if ($method==='GET' && preg_match('/^attachments\/([0-9a-f-]{36})$/i',$suffix,$a)) {$action='attachment_get';$body['attachment_id']=$a[1];}
  }
  abort_unless($action,404,'Inspection endpoint not found');
  try {
   $result=DB::transaction(fn()=>DB::selectOne('SELECT inspection_api(CAST(? AS text),CAST(? AS uuid),CAST(? AS uuid),CAST(? AS jsonb)) AS result',[$action,$tenant,$actor,json_encode((object)$body,JSON_THROW_ON_ERROR)]));
   return response()->json(json_decode($result->result,true),200,['Cache-Control'=>'no-store']);
  } catch(QueryException $e) {
   $status=['P0400'=>400,'P0401'=>401,'P0403'=>403,'P0404'=>404,'P0409'=>409,'P0503'=>503,'22P02'=>400,'22023'=>400,'23502'=>400,'23514'=>400,'23505'=>409][$e->errorInfo[0]??'']??500;
   return response()->json(['error'=>$status===500?'Inspection operation failed':'Inspection request denied or invalid; reload if it changed'],$status);
  }
 }
}
