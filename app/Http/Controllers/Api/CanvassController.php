<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CanvassPin;

class CanvassController extends Controller
{
    public function pins()
    {
        $pins = CanvassPin::with('salesRep')->get();
        return response()->json($pins);
    }
}
