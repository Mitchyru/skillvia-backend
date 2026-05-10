<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Rating;
use Illuminate\Http\Request;

class RatingController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'exchange_id' => 'required|exists:exchanges,id',
            'session_id'  => 'nullable|exists:sessions,id',
            'rated_id'    => 'required|exists:users,id',
            'score'       => 'required|integer|min:1|max:5',
            'comment'     => 'nullable|string|max:500',
        ]);

        // Satu rating per exchange per user (tidak bisa rating dua kali)
        $exists = Rating::where('exchange_id', $request->exchange_id)
            ->where('rater_id', $request->user()->id)
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'Kamu sudah memberikan rating untuk exchange ini.'
            ], 422);
        }

        $rating = Rating::create([
            'exchange_id' => $request->exchange_id,
            'session_id'  => $request->session_id,
            'rater_id'    => $request->user()->id,
            'rated_id'    => $request->rated_id,
            'score'       => $request->score,
            'comment'     => $request->comment,
        ]);

        $request->user()->addXP(10, 'rating_given');

        // Notifikasi ke user yang diberi rating
        $rated = \App\Models\User::find($request->rated_id);
        if ($rated) {
            $rated->sendNotification(
                'rating_received',
                'Kamu mendapat rating baru!',
                $request->user()->name . ' memberi kamu rating ' . str_repeat('⭐', $request->score),
                ['exchange_id' => $request->exchange_id]
            );
        }

        return response()->json($rating->load('rater:id,name,avatar'), 201);
    }

    public function userRatings($userId)
    {
        $ratings = Rating::where('rated_id', $userId)
            ->with('rater:id,name,avatar')
            ->latest()
            ->get();

        return response()->json([
            'ratings' => $ratings,
            'average' => $ratings->count() > 0 ? round($ratings->avg('score'), 1) : null,
            'count'   => $ratings->count(),
        ]);
    }

    public function hasRated(Request $request, $exchangeId)
    {
        $has = Rating::where('exchange_id', $exchangeId)
            ->where('rater_id', $request->user()->id)
            ->exists();

        return response()->json(['has_rated' => $has]);
    }
}
