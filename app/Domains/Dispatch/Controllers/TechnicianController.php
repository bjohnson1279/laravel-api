<?php
namespace App\Domains\Dispatch\Controllers;
use Illuminate\Http\Request;
class TechnicianController extends JobController {
    public function index(Request $request) { return response()->json($this->run($request,'technicians')); }
    public function schedule(Request $request,$id) {
        return $this->pageResponse($this->run($request,'list',array_merge($request->query(),['technician_id'=>$id,'status'=>'scheduled,in_progress'])));
    }
    public function updateLocation(Request $request,$id) { return response()->json($this->run($request,'location',array_merge($request->json()->all(),['id'=>$id]))); }
}
