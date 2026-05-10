<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{PremiumPlan, Subscription, User};
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PremiumController extends Controller
{
    // ── Plans ─────────────────────────────────────────────────────────────
    public function plans()
    {
        return response()->json(
            PremiumPlan::where('is_active', true)
                ->orderBy('sort_order')
                ->get()
        );
    }

    // ── Create Midtrans transaction & return Snap token ───────────────────
    public function createOrder(Request $request)
    {
        $request->validate(['plan_id' => 'required|exists:premium_plans,id']);

        $plan = PremiumPlan::findOrFail($request->plan_id);
        $user = $request->user();

        // Check already has active subscription
        if ($user->is_premium && $user->premium_expires_at && $user->premium_expires_at->isFuture()) {
            return response()->json(['message' => 'Kamu sudah memiliki langganan aktif.'], 422);
        }

        $orderId = 'SV-' . strtoupper(Str::random(8)) . '-' . time();

        $subscription = Subscription::create([
            'user_id'           => $user->id,
            'plan_id'           => $plan->id,
            'midtrans_order_id' => $orderId,
            'amount'            => $plan->price,
            'status'            => 'pending',
        ]);

        // Midtrans Snap API
        $serverKey = config('services.midtrans.server_key');
        $isProduction = config('services.midtrans.is_production', false);
        $snapUrl = $isProduction
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

        $payload = [
            'transaction_details' => [
                'order_id'     => $orderId,
                'gross_amount' => $plan->price,
            ],
            'item_details' => [[
                'id'       => 'plan-' . $plan->id,
                'price'    => $plan->price,
                'quantity' => 1,
                'name'     => 'SkillVia ' . $plan->name . ' — ' . $plan->duration_days . ' hari',
            ]],
            'customer_details' => [
                'first_name' => $user->name,
                'email'      => $user->email,
            ],
            'callbacks' => [
                'finish' => config('app.frontend_url', 'http://localhost:5173') . '/premium/success',
            ],
        ];

        $response = \Illuminate\Support\Facades\Http::withBasicAuth($serverKey, '')
            ->post($snapUrl, $payload);

        if (!$response->successful()) {
            return response()->json([
                'message' => 'Gagal membuat transaksi: ' . ($response->json('error_messages.0') ?? 'Unknown error'),
            ], 500);
        }

        $data = $response->json();

        return response()->json([
            'snap_token'     => $data['token'],
            'snap_redirect'  => $data['redirect_url'],
            'order_id'       => $orderId,
            'subscription_id'=> $subscription->id,
            'amount'         => $plan->price,
            'plan'           => $plan,
        ]);
    }

    // ── Midtrans webhook / notification ───────────────────────────────────
    public function webhook(Request $request)
    {
        $serverKey  = config('services.midtrans.server_key');
        $data       = $request->all();
        $orderId    = $data['order_id']          ?? '';
        $statusCode = $data['status_code']       ?? '';
        $grossAmount= $data['gross_amount']      ?? '';
        $signKey    = $data['signature_key']     ?? '';

        // Verify signature
        $expected = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);
        if ($signKey !== $expected) {
            return response()->json(['message' => 'Invalid signature'], 403);
        }

        $subscription = Subscription::where('midtrans_order_id', $orderId)->first();
        if (!$subscription) return response()->json(['ok' => true]);

        $txStatus     = $data['transaction_status'] ?? '';
        $fraudStatus  = $data['fraud_status']       ?? 'accept';
        $txId         = $data['transaction_id']     ?? null;

        if (in_array($txStatus, ['capture','settlement']) && $fraudStatus !== 'deny') {
            $this->activatePremium($subscription, $txId, $data);
        } elseif (in_array($txStatus, ['cancel','deny','expire'])) {
            $subscription->update(['status' => $txStatus === 'expire' ? 'expired' : 'failed']);
        }

        return response()->json(['ok' => true]);
    }

    // ── Manual check (frontend polls after payment) ───────────────────────
    public function checkStatus(Request $request, $orderId)
    {
        $subscription = Subscription::where('midtrans_order_id', $orderId)
            ->where('user_id', $request->user()->id)
            ->with('plan')
            ->firstOrFail();

        // If still pending, check with Midtrans API
        if ($subscription->status === 'pending') {
            $serverKey    = config('services.midtrans.server_key');
            $isProduction = config('services.midtrans.is_production', false);
            $statusUrl    = $isProduction
                ? "https://api.midtrans.com/v2/{$orderId}/status"
                : "https://api.sandbox.midtrans.com/v2/{$orderId}/status";

            $res = \Illuminate\Support\Facades\Http::withBasicAuth($serverKey, '')->get($statusUrl);

            if ($res->successful()) {
                $d = $res->json();
                $tx = $d['transaction_status'] ?? '';
                $fraud = $d['fraud_status'] ?? 'accept';
                $txId  = $d['transaction_id'] ?? null;

                if (in_array($tx, ['capture','settlement']) && $fraud !== 'deny') {
                    $this->activatePremium($subscription, $txId, $d);
                    $subscription->refresh();
                }
            }
        }

        return response()->json([
            'status'   => $subscription->status,
            'is_paid'  => $subscription->status === 'paid',
            'expires'  => $subscription->expires_at,
            'plan'     => $subscription->plan,
        ]);
    }

    // ── My subscription history ───────────────────────────────────────────
    public function mySubscriptions(Request $request)
    {
        return response()->json(
            Subscription::where('user_id', $request->user()->id)
                ->with('plan')
                ->latest()
                ->get()
        );
    }

    // ── Internal: activate premium ────────────────────────────────────────
    private function activatePremium(Subscription $sub, ?string $txId, array $data): void
    {
        $plan      = PremiumPlan::find($sub->plan_id);
        $expiresAt = now()->addDays($plan->duration_days);

        $sub->update([
            'status'                  => 'paid',
            'midtrans_transaction_id' => $txId,
            'paid_at'                 => now(),
            'expires_at'              => $expiresAt,
            'payment_detail'          => $data,
        ]);

        $sub->user->update([
            'is_premium'         => true,
            'premium_expires_at' => $expiresAt,
            'premium_plan'       => $plan->slug,
        ]);

        $sub->user->addXP(100, 'premium_activated');
        $sub->user->sendNotification('premium_activated',
            '⭐ Premium Aktif!',
            'Selamat! Langganan ' . $plan->name . ' kamu aktif hingga ' . $expiresAt->format('d M Y') . '. Nikmati semua fitur premium!',
            ['subscription_id' => $sub->id]
        );
    }

    // ── Admin: manage subscriptions ───────────────────────────────────────
    public function adminSubscriptions(Request $request)
    {
        if (!$request->user()->is_admin) abort(403);
        return response()->json(
            Subscription::with(['user:id,name,email','plan'])
                ->latest()->paginate(20)
        );
    }

    public function adminRevoke(Request $request, $userId)
    {
        if (!$request->user()->is_admin) abort(403);
        User::findOrFail($userId)->update([
            'is_premium'         => false,
            'premium_expires_at' => null,
            'premium_plan'       => null,
        ]);
        return response()->json(['message' => 'Premium dicabut.']);
    }

    public function adminGrant(Request $request, $userId)
    {
        if (!$request->user()->is_admin) abort(403);
        $request->validate(['plan_id' => 'required|exists:premium_plans,id', 'days' => 'integer|min:1|max:365']);
        $plan    = PremiumPlan::findOrFail($request->plan_id);
        $days    = $request->days ?? $plan->duration_days;
        $expires = now()->addDays($days);
        $user    = User::findOrFail($userId);
        $user->update(['is_premium' => true, 'premium_expires_at' => $expires, 'premium_plan' => $plan->slug]);
        $user->sendNotification('premium_activated','⭐ Premium Aktif!','Admin mengaktifkan premium '.$plan->name.' untukmu.');
        return response()->json(['message' => 'Premium diberikan hingga '.$expires->format('d M Y')]);
    }
}
