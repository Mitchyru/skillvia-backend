<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Quiz extends Model {
    protected $fillable = ['exchange_id','creator_id','title','questions','is_published','pass_score','tutor_must_approve'];
    protected $casts    = ['questions' => 'array','is_published' => 'boolean','tutor_must_approve' => 'boolean'];
    public function exchange() { return $this->belongsTo(Exchange::class); }
    public function creator()  { return $this->belongsTo(User::class,'creator_id'); }
    public function attempts() { return $this->hasMany(QuizAttempt::class); }
}
