<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{XpReward, XpRedemption};
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class XpController extends Controller
{
    public function rewards()
    {
        return response()->json(
            XpReward::where('is_active',true)->where('stock','>',0)->orderBy('xp_cost')->get()
                ->map(fn($r)=>array_merge($r->toArray(),['banner_url'=>$r->banner_url]))
        );
    }

    public function redeem(Request $request)
    {
        $request->validate(['reward_id'=>'required|exists:xp_rewards,id']);
        $reward = XpReward::findOrFail($request->reward_id);
        $user   = $request->user();

        if ($user->xp_points < $reward->xp_cost)
            return response()->json(['message'=>'XP tidak cukup.'],422);
        if ($reward->stock <= 0)
            return response()->json(['message'=>'Reward habis.'],422);

        $user->decrement('xp_points',$reward->xp_cost);
        $reward->decrement('stock');

        $redemption = XpRedemption::create([
            'user_id'      => $user->id,
            'xp_reward_id' => $reward->id,
            'code'         => strtoupper(Str::random(12)),
            'status'       => 'pending',
        ]);

        $user->sendNotification('xp_redeemed','Reward Berhasil Ditukar! 🎁',
            'Kode kamu: '.$redemption->code.' ('.$reward->title.')');

        return response()->json(['redemption'=>$redemption->load('xpReward'),'code'=>$redemption->code]);
    }

    public function myRedemptions(Request $request)
    {
        return response()->json(
            $request->user()->xpRedemptions()->with('xpReward')->latest()->get()
                ->map(fn($r)=>array_merge($r->toArray(),['banner_url'=>$r->xpReward?->banner_url]))
        );
    }
}
