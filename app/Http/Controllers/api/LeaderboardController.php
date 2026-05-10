<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;

class LeaderboardController extends Controller
{
    public function index()
    {
        $rows = User::where('status', 'active')
            ->where('is_admin', false)        // ← EXCLUDE ADMIN
            ->orderByDesc('xp_points')
            ->limit(20)
            ->withCount('certificates')
            ->get()
            ->map(fn($u) => [
                'id'          => $u->id,
                'name'        => $u->name,
                'institution' => $u->institution,
                'avatar_url'  => $u->avatar_url,
                'xp_points'   => $u->xp_points,
                'level'       => $u->level,
                'level_name'  => $u->level_name,
                'badges_count'=> $u->badges()->count(),
                'certs_count' => $u->certificates_count,
            ]);

        return response()->json($rows);
    }
}
