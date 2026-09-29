<?php

namespace App\Domains\CRM\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class PropertyController extends Controller
{
    public function getPhotos($propertyId)
    {
        $photos = DB::table('property_photos')
            ->where('property_id', $propertyId)
            ->orderBy('uploaded_at', 'desc')
            ->get();
            
        return response()->json($photos);
    }

    public function uploadPhoto(Request $request, $propertyId)
    {
        $request->validate([
            'photo' => 'required|file',
            'job_id' => 'nullable|uuid',
            'caption' => 'nullable|string',
            'tags' => 'nullable|string'
        ]);

        if (!$request->hasFile('photo')) {
            return response()->json(['error' => 'No photo uploaded'], 400);
        }

        $file = $request->file('photo');
        $filename = time() . '-' . Str::uuid() . '.' . $file->getClientOriginalExtension();
        
        $path = $file->storeAs('uploads/photos', $filename, 'public');
        
        $tags = $request->input('tags') ? json_decode($request->input('tags')) : null;

        $id = (string) Str::uuid();
        $now = Carbon::now();

        DB::table('property_photos')->insert([
            'id' => $id,
            'property_id' => $propertyId,
            'job_id' => $request->input('job_id'),
            'url' => '/storage/' . $path,
            'caption' => $request->input('caption'),
            'tags' => $tags ? json_encode($tags) : null,
            'uploaded_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $photo = DB::table('property_photos')->where('id', $id)->first();

        return response()->json($photo, 201);
    }
}
