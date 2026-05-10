<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Badge;
use Illuminate\Http\Request;

class BadgeController extends Controller
{
    public function index()
    {
        return response()->json(Badge::all());
    }

    public function myBadges(Request $request)
    {
        return response()->json(
            $request->user()->badges()->withPivot('earned_at')->get()
        );
    }
}
