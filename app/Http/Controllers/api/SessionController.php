<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\{Session,Exchange};
use Illuminate\Http\Request;

class SessionController extends Controller
{
    public function index(Request $request) {
        $uid=$request->user()->id;
        return response()->json(
            Session::whereHas('exchange',fn($q)=>$q->where('requester_id',$uid)->orWhere('provider_id',$uid))
                ->with(['exchange.requester:id,name,avatar','exchange.provider:id,name,avatar','exchange.offerSkill:id,name','exchange.wantSkill:id,name'])
                ->orderBy('scheduled_at')->get()
        );
    }

    public function store(Request $request) {
        $request->validate([
            'exchange_id'     =>'required|exists:exchanges,id',
            'scheduled_at'    =>'required|date|after:now',
            'duration_minutes'=>'integer|min:30|max:180',
            'notes'           =>'nullable|string|max:500',
            'location'        =>'nullable|string|max:255',
        ]);
        $sess=Session::create($request->only(['exchange_id','scheduled_at','duration_minutes','notes','location']));
        $sess->load(['exchange.requester','exchange.provider','exchange.offerSkill','exchange.wantSkill']);

        // Notify both parties
        $ex=$sess->exchange;
        $scheduledAt=\Carbon\Carbon::parse($sess->scheduled_at)->locale('id')->translatedFormat('D, d M Y H:i');
        foreach([$ex->requester,$ex->provider] as $u) {
            $u->sendNotification('session_scheduled','Sesi Dijadwalkan 📅',
                'Sesi '.$ex->offerSkill->name.' ↔ '.$ex->wantSkill->name.' dijadwalkan pada '.$scheduledAt.' di '.(($sess->location)?:'TBD'),
                ['session_id'=>$sess->id,'exchange_id'=>$ex->id]
            );
        }
        return response()->json($sess, 201);
    }

    public function show($id) {
        return response()->json(Session::with(['exchange.requester','exchange.provider','exchange.offerSkill','exchange.wantSkill','ratings'])->findOrFail($id));
    }

    public function update(Request $request,$id) {
        $sess=Session::findOrFail($id);
        $sess->update($request->only(['scheduled_at','duration_minutes','notes','location']));
        return response()->json($sess);
    }

    public function complete(Request $request,$id) {
        $sess=Session::findOrFail($id);
        $sess->update(['status'=>'completed']);
        $sess->load(['exchange.requester','exchange.provider']);
        $sess->exchange->requester->addXP(30,'session_completed');
        $sess->exchange->provider->addXP(30,'session_completed');
        return response()->json(['message'=>'Sesi selesai! +30 XP untuk kedua pihak.']);
    }

    public function cancel($id) {
        Session::findOrFail($id)->update(['status'=>'cancelled']);
        return response()->json(['message'=>'Sesi dibatalkan.']);
    }
}
