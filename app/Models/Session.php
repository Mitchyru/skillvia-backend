<?php namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Session extends Model {
    protected $fillable = ['exchange_id','scheduled_at','duration_minutes','status','notes','location'];
    protected $casts = ['scheduled_at' => 'datetime'];
    public function exchange() { return $this->belongsTo(Exchange::class); }
    public function ratings()  { return $this->hasMany(Rating::class); }
}
