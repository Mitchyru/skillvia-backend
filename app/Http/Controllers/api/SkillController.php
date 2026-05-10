<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Skill;
use App\Models\UserSkillOffer;
use App\Models\UserSkillWant;
use Illuminate\Http\Request;

class SkillController extends Controller
{
    public function index()
    {
        return response()->json(Skill::all());
    }

    public function categories()
    {
        return response()->json(Skill::select('category')->distinct()->pluck('category'));
    }

    public function mySkills(Request $request)
    {
        $user = $request->user()->load(['skillOffers.skill', 'skillWants.skill']);
        return response()->json([
            'offers' => $user->skillOffers,
            'wants'  => $user->skillWants,
        ]);
    }

    public function addOffer(Request $request)
    {
        $request->validate([
            'skill_id'    => 'required|exists:skills,id',
            'description' => 'nullable|string|max:300',
            'level'       => 'in:beginner,intermediate,advanced',
        ]);

        $exists = UserSkillOffer::where('user_id', $request->user()->id)
            ->where('skill_id', $request->skill_id)->exists();
        if ($exists) return response()->json(['message' => 'Skill sudah ada.'], 422);

        $offer = UserSkillOffer::create([
            'user_id'     => $request->user()->id,
            'skill_id'    => $request->skill_id,
            'description' => $request->description,
            'level'       => $request->level ?? 'intermediate',
        ]);

        return response()->json($offer->load('skill'), 201);
    }

    public function addWant(Request $request)
    {
        $request->validate(['skill_id' => 'required|exists:skills,id']);
        $exists = UserSkillWant::where('user_id', $request->user()->id)
            ->where('skill_id', $request->skill_id)->exists();
        if ($exists) return response()->json(['message' => 'Skill sudah ada.'], 422);

        $want = UserSkillWant::create(['user_id' => $request->user()->id, 'skill_id' => $request->skill_id]);
        return response()->json($want->load('skill'), 201);
    }

    public function removeOffer(Request $request, $id)
    {
        UserSkillOffer::where('id', $id)->where('user_id', $request->user()->id)->delete();
        return response()->json(['message' => 'Skill offer dihapus.']);
    }

    public function removeWant(Request $request, $id)
    {
        UserSkillWant::where('id', $id)->where('user_id', $request->user()->id)->delete();
        return response()->json(['message' => 'Skill want dihapus.']);
    }
}
