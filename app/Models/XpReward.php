<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class XpReward extends Model {
    protected $fillable = ['title','description','icon','banner_path','xp_cost','voucher_type','is_active','stock'];
    protected $casts    = ['is_active' => 'boolean'];
    protected $appends  = ['banner_url'];

    public function getBannerUrlAttribute(): ?string {
        return $this->banner_path ? asset('storage/'.$this->banner_path) : null;
    }
}
