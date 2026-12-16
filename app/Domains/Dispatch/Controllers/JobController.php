<?php
namespace App\Domains\Dispatch\Controllers;
use App\Domains\CRM\Controllers\CallbackController;
use App\Domains\CRM\Services\PostServiceSurvey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class JobController extends CallbackController
{
    protected function run(Request $request, string $action, array $body = [])
    {
        [$tenant,$actor] = $this->actor($request);
        $aliases = ['jobIds'=>'job_ids','jobId'=>'job_id','startLat'=>'start_lat','startLng'=>'start_lng','tenantId'=>'tenant_id','customerId'=>'customer_id','propertyId'=>'property_id','technicianId'=>'technician_id','scheduledStart'=>'scheduled_start','scheduledEnd'=>'scheduled_end','contractId'=>'contract_id','activeOnly'=>'active_only','includeUnscheduled'=>'include_unscheduled'];
        $normalized = [];
        foreach ($body as $key=>$value) $normalized[$aliases[$key] ?? $key]=$value;
        try {
            $function=in_array($action,['list','calendar'],true)?'job_page':'job_api';
            $row=DB::transaction(fn()=>DB::selectOne('SELECT '.$function.'(CAST(? AS text),CAST(? AS uuid),CAST(? AS uuid),CAST(? AS jsonb)) AS result',[$action,$tenant,$actor,json_encode((object)$normalized,JSON_THROW_ON_ERROR)]));
            $result=json_decode($row->result,true);
        } catch (QueryException $e) {
            $status=['P0400'=>400,'P0401'=>401,'P0403'=>403,'P0404'=>404,'P0409'=>409,'22P02'=>400,'22007'=>400,'23502'=>400,'23514'=>400][$e->errorInfo[0] ?? ''] ?? 500;
            abort($status,$status===500?'Job operation failed':'Job request denied or invalid');
        }
        // Feature #20: a job that this call completed gets its post-service survey.
        if (in_array($action,['update','clock_out'],true) && is_array($result) && ($result['status'] ?? null)==='completed') {
            PostServiceSurvey::queueForJob($result['id'] ?? null);
        }
        return $result;
    }
    public function index(Request $request) { return $this->pageResponse($this->run($request,'list',$request->query())); }
    protected function pageResponse(array $page) { return response()->json($page['items'])->withHeaders(['X-Page-Limit'=>(string)$page['limit'],'X-Has-More'=>$page['has_more']?'true':'false','X-Next-Cursor'=>$page['next_cursor']??'','Access-Control-Expose-Headers'=>'X-Page-Limit,X-Has-More,X-Next-Cursor','Cache-Control'=>'no-store']); }
    public function store(Request $request) { return response()->json($this->run($request,'create',$request->json()->all()),201); }
    public function update(Request $request,$id) { return response()->json($this->run($request,'update',array_merge($request->json()->all(),['id'=>$id]))); }
    public function clockIn(Request $request,$id) { return response()->json($this->run($request,'clock_in',['id'=>$id])); }
    public function clockOut(Request $request,$id) { return response()->json($this->run($request,'clock_out',['id'=>$id])); }
    public function recordSignature(Request $request,$id) { return response()->json($this->run($request,'record_signature',array_merge($request->json()->all(),['id'=>$id]))); }
    public function getSignature(Request $request,$id) { return response()->json($this->run($request,'get_signature',['id'=>$id])); }
    public function calendar(Request $request) { return $this->pageResponse($this->run($request,'calendar',$request->query())); }
}
