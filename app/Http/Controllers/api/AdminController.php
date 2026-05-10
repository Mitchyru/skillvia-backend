<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{User, Exchange, Skill, Report, XpReward, AppNotification};
use Illuminate\Http\Request;

class AdminController extends Controller
{
    protected function guard(Request $r)
    {
        if (!$r->user()?->is_admin)
            abort(403, 'Unauthorized');
    }

    public function stats(Request $r)
    {
        $this->guard($r);
        return response()->json([
            'users'          => User::count(),
            'active_users'   => User::where('status','active')->count(),
            'banned_users'   => User::where('status','banned')->count(),
            'exchanges'      => Exchange::count(),
            'completed'      => Exchange::where('status','completed')->count(),
            'pending_reports'=> Report::where('status','pending')->count(),
            'skills'         => Skill::count(),
        ]);
    }

    // ── Users ──────────────────────────────────────────────────────────────
    public function users(Request $r)
    {
        $this->guard($r);
        return response()->json(
            User::withCount(['exchangesAsRequester','exchangesAsProvider','certificates'])
                ->orderByDesc('created_at')->paginate(20)
        );
    }

    public function warnUser(Request $r, $id)
    {
        $this->guard($r);
        $r->validate(['reason'=>'required|string|max:500']);
        $user = User::findOrFail($id);
        $user->update(['status'=>'warned']);
        $user->sendNotification('admin_warning','Peringatan dari Admin',$r->reason);
        return response()->json(['message'=>'Peringatan dikirim.']);
    }

    public function banUser(Request $r, $id)
    {
        $this->guard($r);
        $r->validate(['reason'=>'required|string|max:500']);
        $user = User::findOrFail($id);
        $user->update(['status'=>'banned']);
        $user->tokens()->delete();
        $user->sendNotification('admin_ban','Akun Dibekukan',$r->reason);
        return response()->json(['message'=>'Pengguna diblokir.']);
    }

    public function unbanUser(Request $r, $id)
    {
        $this->guard($r);
        User::findOrFail($id)->update(['status'=>'active']);
        return response()->json(['message'=>'Akun dipulihkan.']);
    }

    public function deleteUser(Request $r, $id)
    {
        $this->guard($r);
        User::findOrFail($id)->delete();
        return response()->json(['message'=>'Akun dihapus.']);
    }

    /**
     * Set XP user secara langsung (admin only)
     */
    public function setUserXp(Request $r, $id)
    {
        $this->guard($r);
        $r->validate([
            'xp_points' => 'required|integer|min:0|max:999999',
            'reason'    => 'nullable|string|max:255',
        ]);
        $user = User::findOrFail($id);
        $old  = $user->xp_points;
        $user->update(['xp_points' => $r->xp_points]);
        $user->refresh();
        $user->checkAndAwardBadgesPublic();

        $diff   = $r->xp_points - $old;
        $prefix = $diff >= 0 ? '+' : '';
        $reason = $r->reason ?: 'Penyesuaian XP oleh Admin';
        $user->sendNotification('xp_earned',
            "XP diperbarui oleh Admin",
            "{$reason} ({$prefix}{$diff} XP → total {$r->xp_points} XP)"
        );

        return response()->json([
            'user'    => $user->fresh()->append('level','level_name'),
            'message' => "XP berhasil diubah dari {$old} → {$r->xp_points}",
        ]);
    }

    // ── Skills ─────────────────────────────────────────────────────────────
    public function skills(Request $r)
    {
        $this->guard($r);
        return response()->json(Skill::withCount(['offers','wants'])->get());
    }

    public function addSkill(Request $r)
    {
        $this->guard($r);
        $r->validate(['name'=>'required|string|max:100|unique:skills,name','category'=>'required|string|max:100']);
        return response()->json(Skill::create($r->only(['name','category','description','icon'])), 201);
    }

    public function deleteSkill(Request $r, $id)
    {
        $this->guard($r);
        Skill::findOrFail($id)->delete();
        return response()->json(['message'=>'Skill dihapus.']);
    }

    // ── Reports ────────────────────────────────────────────────────────────
    public function reports(Request $r)
    {
        $this->guard($r);
        return response()->json(
            Report::with(['reporter:id,name,avatar','reportedUser:id,name,avatar'])
                ->orderByDesc('created_at')->paginate(20)
        );
    }

    public function resolveReport(Request $r, $id)
    {
        $this->guard($r);
        $r->validate(['status'=>'required|in:resolved,dismissed','admin_note'=>'nullable|string|max:500']);
        $report = Report::findOrFail($id);
        $report->update(['status'=>$r->status,'admin_note'=>$r->admin_note]);
        $report->reporter->sendNotification('report_resolved','Laporan Diproses',
            'Laporan kamu ('.$report->subject.') telah diproses oleh admin.');
        return response()->json(['message'=>'Laporan diperbarui.']);
    }

    // ── XP Rewards ─────────────────────────────────────────────────────────
    public function xpRewards(Request $r)
    {
        $this->guard($r);
        return response()->json(XpReward::all()->map(fn($rw)=>array_merge($rw->toArray(),['banner_url'=>$rw->banner_url])));
    }

    public function addXpReward(Request $r)
    {
        $this->guard($r);
        $r->validate([
            'title'        => 'required|string|max:255',
            'description'  => 'required|string',
            'icon'         => 'nullable|string|max:10',
            'banner'       => 'nullable|image|max:2048',
            'xp_cost'      => 'required|integer|min:1',
            'voucher_type' => 'required|string',
            'stock'        => 'integer|min:0',
        ]);

        $bannerPath = null;
        if ($r->hasFile('banner')) {
            $bannerPath = $r->file('banner')->store('reward-banners','public');
        }

        $reward = XpReward::create([
            'title'        => $r->title,
            'description'  => $r->description,
            'icon'         => $r->icon ?? '🎁',
            'banner_path'  => $bannerPath,
            'xp_cost'      => $r->xp_cost,
            'voucher_type' => $r->voucher_type,
            'stock'        => $r->stock ?? 50,
            'is_active'    => true,
        ]);

        return response()->json(array_merge($reward->toArray(),['banner_url'=>$reward->banner_url]), 201);
    }

    public function updateXpReward(Request $r, $id)
    {
        $this->guard($r);
        $reward = XpReward::findOrFail($id);
        if ($r->hasFile('banner')) {
            $reward->banner_path = $r->file('banner')->store('reward-banners','public');
        }
        $reward->fill($r->only(['title','description','icon','xp_cost','voucher_type','stock','is_active']));
        $reward->save();
        return response()->json(array_merge($reward->toArray(),['banner_url'=>$reward->banner_url]));
    }

    public function deleteXpReward(Request $r, $id)
    {
        $this->guard($r);
        XpReward::findOrFail($id)->delete();
        return response()->json(['message'=>'Reward dihapus.']);
    }

    public function broadcast(Request $r)
    {
        $this->guard($r);
        $r->validate(['title'=>'required|string','body'=>'required|string']);
        $users = User::all();
        foreach ($users as $u) $u->sendNotification('admin_broadcast',$r->title,$r->body);
        return response()->json(['message'=>'Broadcast terkirim ke '.count($users).' pengguna.']);
    }
}
