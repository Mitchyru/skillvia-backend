<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Exchange, Certificate, User};
use Illuminate\Http\Request;

class ExchangeController extends Controller
{
    private function userQuery(int $excludeId, array $alsoExclude = [])
    {
        return User::where('id', '!=', $excludeId)
            ->whereNotIn('id', $alsoExclude)
            ->where('is_admin', false)
            ->where('status', 'active')
            ->with(['skillOffers.skill', 'skillWants.skill', 'badges'])
            ->withAvg('ratings as avg_rating', 'score')
            ->withCount(['ratings as rating_count']);
    }

    private function decorate($user, array $myOfferIds, array $myWantIds, string $type)
    {
        $user->matching_offers = $user->skillOffers->filter(fn($s) => in_array($s->skill_id, $myWantIds))->values();
        $user->matching_wants  = $user->skillWants->filter(fn($s) => in_array($s->skill_id, $myOfferIds))->values();
        $user->match_score     = ($user->matching_offers->count() * 2) + $user->matching_wants->count();
        $user->match_type      = $type;
        $user->append('level', 'level_name', 'avatar_url', 'is_premium_active');
        return $user;
    }

    /**
     * FIX: getMatches does NOT consume quota — browsing is always free.
     * Quota is consumed in store() when the user actually SENDS a request.
     * This also fixes the "refresh reduces quota" bug.
     */
    public function getMatches(Request $request)
    {
        $user       = $request->user();
        $uid        = $user->id;
        $myOfferIds = $user->skillOffers()->pluck('skill_id')->toArray();
        $myWantIds  = $user->skillWants()->pluck('skill_id')->toArray();

        $perfect = collect();
        $partial = collect();
        $explore = collect();

        // Tier 1: Perfect match
        if (!empty($myOfferIds) && !empty($myWantIds)) {
            $perfect = $this->userQuery($uid)
                ->whereHas('skillWants',  fn($q) => $q->whereIn('skill_id', $myOfferIds))
                ->whereHas('skillOffers', fn($q) => $q->whereIn('skill_id', $myWantIds))
                ->get()
                ->map(fn($m) => $this->decorate($m, $myOfferIds, $myWantIds, 'perfect'))
                ->sortByDesc('match_score')->values();
        }

        $usedIds = $perfect->pluck('id')->toArray();

        // Tier 2: Partial
        $side1 = collect();
        if (!empty($myWantIds)) {
            $side1 = $this->userQuery($uid, $usedIds)
                ->whereHas('skillOffers', fn($q) => $q->whereIn('skill_id', $myWantIds))
                ->limit(9)->get()
                ->map(fn($m) => $this->decorate($m, $myOfferIds, $myWantIds, 'partial'));
        }
        $usedIds = array_merge($usedIds, $side1->pluck('id')->toArray());

        $side2 = collect();
        if (!empty($myOfferIds)) {
            $side2 = $this->userQuery($uid, $usedIds)
                ->whereHas('skillWants', fn($q) => $q->whereIn('skill_id', $myOfferIds))
                ->limit(9)->get()
                ->map(fn($m) => $this->decorate($m, $myOfferIds, $myWantIds, 'partial'));
        }
        $partial = $side1->merge($side2)->unique('id')->sortByDesc('match_score')->values();
        $usedIds = array_merge($usedIds, $partial->pluck('id')->toArray());

        // Tier 3: Explore
        if ($perfect->count() + $partial->count() < 6) {
            $explore = $this->userQuery($uid, $usedIds)
                ->whereHas('skillOffers')->inRandomOrder()->limit(6)->get()
                ->map(fn($m) => $this->decorate($m, $myOfferIds, $myWantIds, 'explore'))->values();
        }

        $all = $perfect->merge($partial)->merge($explore)->values();

        // Show remaining quota info but DO NOT consume
        $user->resetMonthlyQuotaIfNeeded();

        return response()->json([
            'data'           => $all,
            'quota_exceeded' => false,
            'is_premium'     => $user->is_premium_active,
            'remaining'      => $user->match_quota_remaining,
        ]);
    }

    /**
     * FIX: Consume quota HERE — only when user actually sends a request.
     * Limit changed to 10/month.
     */
    public function store(Request $request)
    {
        $request->validate([
            'provider_id'    => 'required|exists:users,id',
            'offer_skill_id' => 'required|exists:skills,id',
            'want_skill_id'  => 'required|exists:skills,id',
            'message'        => 'nullable|string|max:500',
        ]);

        $user     = $request->user();
        $provider = User::findOrFail($request->provider_id);

        if ($provider->is_admin)
            return response()->json(['message' => 'Tidak bisa bertukar dengan admin.'], 422);

        // Check and consume quota on actual request
        if (!$user->is_premium_active) {
            $user->resetMonthlyQuotaIfNeeded();
            if (($user->monthly_match_count ?? 0) >= 10) {
                return response()->json([
                    'message'       => 'Kamu telah menggunakan 10 match gratis bulan ini. Upgrade ke Premium!',
                    'quota_exceeded' => true,
                ], 403);
            }
            $user->increment('monthly_match_count');
        }

        $existing = Exchange::where('requester_id', $user->id)
            ->where('provider_id', $request->provider_id)
            ->whereIn('status', ['pending', 'accepted'])->first();
        if ($existing)
            return response()->json(['message' => 'Kamu sudah memiliki exchange aktif dengan user ini.'], 422);

        $exchange = Exchange::create([
            'requester_id'   => $user->id,
            'provider_id'    => $request->provider_id,
            'offer_skill_id' => $request->offer_skill_id,
            'want_skill_id'  => $request->want_skill_id,
            'message'        => $request->message,
            'status'         => 'pending',
        ]);

        $exchange->load(['requester', 'provider', 'offerSkill', 'wantSkill']);
        $exchange->provider->sendNotification(
            'exchange_request', 'Permintaan Exchange Baru',
            $exchange->requester->name . ' ingin bertukar ' . $exchange->offerSkill->name . ' dengan ' . $exchange->wantSkill->name,
            ['exchange_id' => $exchange->id]
        );

        return response()->json($exchange, 201);
    }

    public function index(Request $request)
    {
        $uid = $request->user()->id;
        return response()->json(
            Exchange::where('requester_id', $uid)->orWhere('provider_id', $uid)
                ->with(['requester', 'provider', 'offerSkill', 'wantSkill'])
                ->latest()->get()
        );
    }

    public function show($id)
    {
        return response()->json(
            Exchange::with(['requester', 'provider', 'offerSkill', 'wantSkill', 'sessions', 'ratings.rater'])->findOrFail($id)
        );
    }

    public function accept(Request $request, $id)
    {
        $exchange = Exchange::where('provider_id', $request->user()->id)->where('status', 'pending')->findOrFail($id);
        $exchange->update(['status' => 'accepted']);
        $exchange->load(['requester', 'provider', 'offerSkill', 'wantSkill']);
        $exchange->requester->addXP(20, 'exchange_accepted');
        $exchange->provider->addXP(20, 'exchange_accepted');
        $exchange->requester->sendNotification('exchange_accepted', 'Exchange Diterima! 🎉',
            $exchange->provider->name . ' menerima pertukaranmu.', ['exchange_id' => $exchange->id]);
        return response()->json($exchange->fresh(['requester', 'provider', 'offerSkill', 'wantSkill']));
    }

    public function reject(Request $request, $id)
    {
        $exchange = Exchange::where('provider_id', $request->user()->id)->where('status', 'pending')->findOrFail($id);
        $exchange->update(['status' => 'rejected']);
        $exchange->load(['requester', 'provider']);
        $exchange->requester->sendNotification('exchange_rejected', 'Exchange Ditolak',
            $exchange->provider->name . ' menolak permintaan pertukaran.', ['exchange_id' => $exchange->id]);
        return response()->json(['message' => 'Pertukaran ditolak.']);
    }

    public function complete(Request $request, $id)
    {
        $uid      = $request->user()->id;
        $exchange = Exchange::where(fn($q) => $q->where('requester_id', $uid)->orWhere('provider_id', $uid))
            ->where('status', 'accepted')->findOrFail($id);
        $exchange->update(['status' => 'completed']);
        $exchange->load(['requester', 'provider', 'offerSkill', 'wantSkill']);
        $exchange->requester->addXP(50, 'exchange_completed');
        $exchange->provider->addXP(50, 'exchange_completed');
        \App\Http\Controllers\Api\CertificateController::issueAuto($exchange);
        foreach ([$exchange->requester, $exchange->provider] as $u) {
            $u->sendNotification('exchange_completed', 'Exchange Selesai! 🎓',
                'Sertifikat digital berhasil diterbitkan. +50 XP!', ['exchange_id' => $exchange->id]);
        }
        return response()->json(['message' => 'Exchange selesai! Sertifikat diterbitkan. +50 XP 🎉']);
    }

    public function cancel(Request $request, $id)
    {
        $exchange = Exchange::where('requester_id', $request->user()->id)
            ->whereIn('status', ['pending', 'accepted'])->findOrFail($id);
        $exchange->update(['status' => 'cancelled']);
        return response()->json(['message' => 'Exchange dibatalkan.']);
    }
}
