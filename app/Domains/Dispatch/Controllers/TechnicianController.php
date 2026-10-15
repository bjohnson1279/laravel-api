<?php
namespace App\Domains\Dispatch\Controllers;
use Illuminate\Http\Request;
class TechnicianController extends JobController {
    public function index(Request $request) { return response()->json($this->run($request,'technicians')); }
    public function schedule(Request $request,$id) {
        return response()->json(array_values(array_filter($this->run($request,'list',['technician_id'=>$id]),fn($j)=>!in_array($j['status'],['completed','cancelled']))));
    }
    public function updateLocation(Request $request,$id) { return response()->json($this->run($request,'location',array_merge($request->json()->all(),['id'=>$id]))); }
}
