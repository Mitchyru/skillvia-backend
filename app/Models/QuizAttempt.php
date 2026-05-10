<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class QuizAttempt extends Model {
    protected $fillable = ['quiz_id','user_id','score','answers','xp_earned','passed','tutor_approved','approved_at'];
    protected $casts    = ['answers' => 'array','passed' => 'boolean','tutor_approved' => 'boolean','approved_at' => 'datetime'];
    public function quiz() { return $this->belongsTo(Quiz::class); }
    public function user() { return $this->belongsTo(User::class); }
}
