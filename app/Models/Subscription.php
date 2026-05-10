<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Subscription extends Model {
    protected $fillable = [
        'user_id','plan_id','midtrans_order_id','midtrans_transaction_id',
        'amount','status','paid_at','expires_at','payment_detail',
    ];
    protected $casts = [
        'paid_at'        => 'datetime',
        'expires_at'     => 'datetime',
        'payment_detail' => 'array',
    ];
    public function user() { return $this->belongsTo(User::class); }
    public function plan() { return $this->belongsTo(PremiumPlan::class,'plan_id'); }
}
