<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{User, Exchange};
use Illuminate\Http\Request;

class UserController extends Controller
{
    private function regularUsers()
    {
        return User::where('is_admin', false)->where('status', 'active');
    }

    public function index(Request $request)
    {
        return response()->json(
            $this->regularUsers()
                ->where('id','!=',$request->user()->id)
                ->with(['skillOffers.skill','skillWants.skill'])
                ->withAvg('ratings as avg_rating','score')
                ->paginate(12)
        );
    }

    public function show($id)
    {
        $u = User::with(['skillOffers.skill','skillWants.skill','badges','certificates.skill'])
            ->withAvg('ratings as avg_rating','score')
            ->withCount(['ratings as rating_count','certificates'])
            ->findOrFail($id);
        $u->append('level','level_name','avatar_url','is_premium_active','match_quota_remaining');
        return response()->json($u);
    }

    public function update(Request $request)
    {
        $request->validate([
            'name'        =>'string|max:255',
            'bio'         =>'nullable|string|max:500',
            'institution' =>'string|max:255',
            'location'    =>'nullable|string|max:255',
            'social_links'=>'nullable|array',
        ]);
        $u = $request->user();
        $u->update($request->only(['name','bio','institution','location','social_links']));
        return response()->json($u->fresh()->append('level','level_name','avatar_url','is_premium_active','match_quota_remaining'));
    }

    public function uploadAvatar(Request $request)
    {
        $request->validate(['avatar'=>'required|image|max:3072']);
        $path = $request->file('avatar')->store('avatars','public');
        $request->user()->update(['avatar'=>$path]);
        return response()->json(['avatar_url'=>$request->user()->fresh()->avatar_url]);
    }

    public function publicCount()
    {
        return response()->json(['count'=>$this->regularUsers()->count()]);
    }

    public function dashboardStats(Request $request)
    {
        $user = $request->user()->load(['skillOffers','skillWants','badges','certificates']);
        $user->append('level','level_name','is_premium_active','match_quota_remaining');
        $uid  = $user->id;
        $base = Exchange::where('requester_id',$uid)->orWhere('provider_id',$uid);

        return response()->json([
            'xp_points'           => $user->xp_points,
            'level'               => $user->level,
            'level_name'          => $user->level_name,
            'xp_to_next'          => ($user->level*100)-$user->xp_points,
            'total_exchanges'     => (clone $base)->count(),
            'completed'           => (clone $base)->where('status','completed')->count(),
            'pending_requests'    => Exchange::where('provider_id',$uid)->where('status','pending')->count(),
            'skills_offered'      => $user->skillOffers->count(),
            'badges_count'        => $user->badges->count(),
            'certificates_count'  => $user->certificates->count(),
            // Premium info
            'is_premium'          => $user->is_premium_active,
            'premium_plan'        => $user->premium_plan,
            'premium_expires_at'  => $user->premium_expires_at,
            'match_quota_remaining'=> $user->match_quota_remaining,
        ]);
    }

    public function suggestions(Request $request)
    {
        $user    = $request->user();
        $wantIds = $user->skillWants()->pluck('skill_id')->toArray();
        $q       = $this->regularUsers()
            ->where('id','!=',$user->id)
            ->with(['skillOffers.skill'])
            ->withAvg('ratings as avg_rating','score');
        if (!empty($wantIds))
            $q->whereHas('skillOffers',fn($r)=>$r->whereIn('skill_id',$wantIds));
        return response()->json(
            $q->inRandomOrder()->limit(6)->get()
                ->map(fn($u)=>$u->append('avatar_url','level','level_name','is_premium_active'))
        );
    }
}
