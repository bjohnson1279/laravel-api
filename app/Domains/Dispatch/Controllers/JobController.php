<?php
namespace App\Domains\Dispatch\Controllers;
use App\Domains\CRM\Controllers\CallbackController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class JobController extends CallbackController
{
    protected function run(Request $request, string $action, array $body = [])
    {
        [$tenant,$actor] = $this->actor($request);
        $aliases = ['jobIds'=>'job_ids','jobId'=>'job_id','startLat'=>'start_lat','startLng'=>'start_lng','tenantId'=>'tenant_id','customerId'=>'customer_id','propertyId'=>'property_id','technicianId'=>'technician_id','scheduledStart'=>'scheduled_start','scheduledEnd'=>'scheduled_end','contractId'=>'contract_id'];
        $normalized = [];
        foreach ($body as $key=>$value) $normalized[$aliases[$key] ?? $key]=$value;
        try {
            $row=DB::transaction(fn()=>DB::selectOne('SELECT job_api(CAST(? AS text),CAST(? AS uuid),CAST(? AS uuid),CAST(? AS jsonb)) AS result',[$action,$tenant,$actor,json_encode((object)$normalized,JSON_THROW_ON_ERROR)]));
            return json_decode($row->result,true);
        } catch (QueryException $e) {
            $status=['P0400'=>400,'P0401'=>401,'P0403'=>403,'P0404'=>404,'P0409'=>409,'22P02'=>400,'22007'=>400,'23502'=>400,'23514'=>400][$e->errorInfo[0] ?? ''] ?? 500;
            abort($status,$status===500?'Job operation failed':'Job request denied or invalid');
        }
    }
    public function index(Request $request) { return response()->json($this->run($request,'list',$request->query())); }
    public function store(Request $request) { return response()->json($this->run($request,'create',$request->json()->all()),201); }
    public function update(Request $request,$id) { return response()->json($this->run($request,'update',array_merge($request->json()->all(),['id'=>$id]))); }
    public function clockIn(Request $request,$id) { return response()->json($this->run($request,'clock_in',['id'=>$id])); }
    public function clockOut(Request $request,$id) { return response()->json($this->run($request,'clock_out',['id'=>$id])); }
    public function calendar(Request $request) {
        $jobs=$this->run($request,'list',$request->query());
        return response()->json(array_values(array_map(function($j) {
            return ['id'=>$j['id'],'title'=>$j['customer']['name'].' - '.$j['property']['address'],'start'=>$j['scheduled_start'],
                'end'=>$j['scheduled_end'] ?? \Carbon\Carbon::parse($j['scheduled_start'])->addHour()->toIso8601String(),
                'status'=>$j['status'],'color'=>['completed'=>'#10b981','invoiced'=>'#10b981','in_progress'=>'#f59e0b','cancelled'=>'#ef4444'][$j['status']] ?? '#3b82f6'];
        },array_filter($jobs,fn($j)=>$j['scheduled_start']))));
    }
}
