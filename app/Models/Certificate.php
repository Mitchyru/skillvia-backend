<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Certificate extends Model {
    protected $fillable = [
        'user_id','skill_id','session_count','issued_at',
        'recipient_name','tutor_name','skill_name','description',
        'quiz_score','pdf_path','certificate_number',
    ];
    protected $casts    = ['issued_at' => 'datetime'];
    protected $appends  = ['pdf_url'];

    public function user()  { return $this->belongsTo(User::class); }
    public function skill() { return $this->belongsTo(Skill::class); }

    public function getPdfUrlAttribute(): ?string {
        return $this->pdf_path ? asset('storage/'.$this->pdf_path) : null;
    }
}
