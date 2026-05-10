<?php namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Message extends Model {
    protected $fillable = ['exchange_id','sender_id','body','read_at','attachment_path','attachment_name','attachment_type'];
    protected $casts    = ['read_at' => 'datetime'];
    public function sender()   { return $this->belongsTo(User::class, 'sender_id'); }
    public function exchange() { return $this->belongsTo(Exchange::class); }
}
