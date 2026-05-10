<?php
// app/Models/Skill.php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Skill extends Model {
    protected $fillable = ['name', 'category', 'description', 'icon'];
    public function offers() { return $this->hasMany(UserSkillOffer::class); }
    public function wants()  { return $this->hasMany(UserSkillWant::class); }
}
