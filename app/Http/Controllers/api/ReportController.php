<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Report;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'reported_user_id' => 'nullable|exists:users,id',
            'type'             => 'required|in:rating_abuse,skill_request,content_violation,other',
            'subject'          => 'required|string|max:255',
            'description'      => 'required|string|max:2000',
            'evidence'         => 'nullable|array',
        ]);

        $report = Report::create([
            'reporter_id'      => $request->user()->id,
            'reported_user_id' => $request->reported_user_id,
            'type'             => $request->type,
            'subject'          => $request->subject,
            'description'      => $request->description,
            'evidence'         => $request->evidence,
        ]);

        return response()->json($report, 201);
    }

    public function myReports(Request $request)
    {
        return response()->json(
            Report::where('reporter_id',$request->user()->id)->with('reportedUser:id,name,avatar')->latest()->get()
        );
    }
}
