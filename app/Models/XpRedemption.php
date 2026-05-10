<?php namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class XpRedemption extends Model {
    protected $fillable = ['user_id','xp_reward_id','code','status'];
    public function user()     { return $this->belongsTo(User::class); }
    public function xpReward() { return $this->belongsTo(XpReward::class); }
}
