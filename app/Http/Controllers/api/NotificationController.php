<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(
            AppNotification::where('user_id',$request->user()->id)
                ->orderByDesc('created_at')->limit(50)->get()
        );
    }

    public function markRead(Request $request, $id)
    {
        AppNotification::where('id',$id)->where('user_id',$request->user()->id)
            ->update(['read_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function markAllRead(Request $request)
    {
        AppNotification::where('user_id',$request->user()->id)
            ->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function unreadCount(Request $request)
    {
        return response()->json([
            'count' => AppNotification::where('user_id',$request->user()->id)->whereNull('read_at')->count()
        ]);
    }
}
