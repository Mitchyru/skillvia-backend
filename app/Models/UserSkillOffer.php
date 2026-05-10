<?php namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class UserSkillOffer extends Model {
    protected $fillable = ['user_id','skill_id','description','level'];
    public function user()  { return $this->belongsTo(User::class); }
    public function skill() { return $this->belongsTo(Skill::class); }
}
