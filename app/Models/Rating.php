<?php namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Rating extends Model {
    protected $fillable = ['exchange_id','session_id','rater_id','rated_id','score','comment'];
    public function rater()    { return $this->belongsTo(User::class, 'rater_id'); }
    public function rated()    { return $this->belongsTo(User::class, 'rated_id'); }
    public function exchange() { return $this->belongsTo(Exchange::class); }
    public function session()  { return $this->belongsTo(Session::class); }
}
