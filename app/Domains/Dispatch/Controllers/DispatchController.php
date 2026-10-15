<?php
namespace App\Domains\Dispatch\Controllers;
use Illuminate\Http\Request;
class DispatchController extends JobController {
 public function optimizeRoute(Request $request) {return response()->json($this->run($request,'optimize',$request->json()->all()));}
 public function emergencyDispatch(Request $request) {return response()->json($this->run($request,'emergency',$request->json()->all()));}
 public function autoSchedule(Request $request) {return response()->json($this->run($request,'auto_schedule'));}
 public function commitSchedule(Request $request) {return response()->json($this->run($request,'commit_schedule',$request->json()->all()));}
}
