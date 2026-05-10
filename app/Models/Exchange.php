<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Exchange extends Model
{
    use HasFactory;

    protected $fillable = [
        'requester_id', 'provider_id',
        'offer_skill_id', 'want_skill_id',
        'message', 'status',
    ];

    // status: pending | accepted | rejected | completed | cancelled

    public function requester()
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function provider()
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    public function offerSkill()
    {
        return $this->belongsTo(Skill::class, 'offer_skill_id');
    }

    public function wantSkill()
    {
        return $this->belongsTo(Skill::class, 'want_skill_id');
    }

    public function sessions()
    {
        return $this->hasMany(Session::class);
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function ratings()
    {
        return $this->hasMany(Rating::class);
    }
}
