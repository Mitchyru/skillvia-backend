<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class PremiumPlan extends Model {
    protected $fillable = ['name','slug','description','price','duration_days','features','is_active','sort_order'];
    protected $casts    = ['features'=>'array','is_active'=>'boolean'];
    public function subscriptions() { return $this->hasMany(Subscription::class,'plan_id'); }
}
