<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name','email','password','bio','institution','location',
        'avatar','xp_points','social_links','google_id','is_admin','status',
        'is_premium','premium_expires_at','premium_plan',
        'monthly_match_count','match_quota_reset_at',
    ];

    protected $hidden = ['password','remember_token'];

    protected $casts = [
        'email_verified_at'    => 'datetime',
        'password'             => 'hashed',
        'social_links'         => 'array',
        'is_admin'             => 'boolean',
        'is_premium'           => 'boolean',
        'premium_expires_at'   => 'datetime',
        'match_quota_reset_at' => 'datetime',
    ];

    protected $appends = ['level','level_name','avatar_url','is_premium_active','match_quota_remaining'];

    // ── Accessors ──────────────────────────────────────────────────────────

    public function getLevelAttribute(): int
    {
        return intval($this->xp_points / 100) + 1;
    }

    public function getLevelNameAttribute(): string
    {
        return match(true) {
            $this->level <= 2  => 'Pemula',
            $this->level <= 5  => 'Pelajar',
            $this->level <= 10 => 'Cendekia',
            $this->level <= 20 => 'Maestro',
            default            => 'Legenda',
        };
    }

    /**
     * FIX: Use url() helper instead of asset().
     * url() builds from the actual HTTP request host:port, so it's always
     * correct regardless of what APP_URL is set to in .env.
     * asset() uses APP_URL config which may be wrong (missing :8000 etc).
     */
    public function getAvatarUrlAttribute(): string
    {
        if ($this->avatar) {
            return url('storage/' . $this->avatar);
        }
        return 'https://ui-avatars.com/api/?name=' . urlencode($this->name) . '&background=6366F1&color=fff&bold=true&size=128';
    }

    public function getIsPremiumActiveAttribute(): bool
    {
        if (!$this->is_premium) return false;
        if (!$this->premium_expires_at) return false;
        return $this->premium_expires_at->isFuture();
    }

    /** -1 = unlimited (premium). Free users: max 10/month. */
    public function getMatchQuotaRemainingAttribute(): int
    {
        if ($this->is_premium_active) return -1;
        $this->resetMonthlyQuotaIfNeeded();
        return max(0, 10 - ($this->monthly_match_count ?? 0));
    }

    // ── Quota helpers ──────────────────────────────────────────────────────

    public function resetMonthlyQuotaIfNeeded(): void
    {
        $resetAt    = $this->match_quota_reset_at;
        $now        = now();
        $needsReset = !$resetAt
            || $now->year  > $resetAt->year
            || ($now->year === $resetAt->year && $now->month > $resetAt->month);

        if ($needsReset) {
            $this->updateQuietly([
                'monthly_match_count'  => 0,
                'match_quota_reset_at' => $now,
            ]);
            $this->monthly_match_count  = 0;
            $this->match_quota_reset_at = $now;
        }
    }

    public function hasMatchQuota(): bool
    {
        if ($this->is_premium_active) return true;
        $this->resetMonthlyQuotaIfNeeded();
        return ($this->monthly_match_count ?? 0) < 10;
    }

    /** Called when user SENDS an exchange request (not on browse) */
    public function consumeMatchQuota(): bool
    {
        if ($this->is_premium_active) return true;
        $this->resetMonthlyQuotaIfNeeded();
        if (($this->monthly_match_count ?? 0) >= 10) return false;
        $this->increment('monthly_match_count');
        return true;
    }

    public function activatePremium(string $planSlug, int $days): void
    {
        $this->update([
            'is_premium'         => true,
            'premium_expires_at' => now()->addDays($days),
            'premium_plan'       => $planSlug,
        ]);
    }

    public function revokePremium(): void
    {
        $this->update(['is_premium'=>false,'premium_expires_at'=>null,'premium_plan'=>null]);
    }

    // ── Relations ──────────────────────────────────────────────────────────

    public function skillOffers()          { return $this->hasMany(UserSkillOffer::class); }
    public function skillWants()           { return $this->hasMany(UserSkillWant::class); }
    public function exchangesAsRequester() { return $this->hasMany(Exchange::class,'requester_id'); }
    public function exchangesAsProvider()  { return $this->hasMany(Exchange::class,'provider_id'); }
    public function badges()               { return $this->belongsToMany(Badge::class,'user_badges')->withPivot('earned_at')->withTimestamps(); }
    public function certificates()         { return $this->hasMany(Certificate::class); }
    public function notifications()        { return $this->hasMany(AppNotification::class); }
    public function reports()              { return $this->hasMany(Report::class,'reporter_id'); }
    public function ratings()              { return $this->hasMany(Rating::class,'rated_id'); }
    public function quizzes()              { return $this->hasMany(Quiz::class,'creator_id'); }
    public function xpRedemptions()        { return $this->hasMany(XpRedemption::class); }
    public function subscriptions()        { return $this->hasMany(Subscription::class); }

    // ── XP & Badges ───────────────────────────────────────────────────────

    public function addXP(int $points, string $reason = ''): void
    {
        $this->increment('xp_points', $points);
        $this->refresh();
        $this->checkAndAwardBadgesPublic();
    }

    public function sendNotification(string $type, string $title, string $body, array $data = []): void
    {
        AppNotification::create([
            'user_id' => $this->id,
            'type'    => $type,
            'title'   => $title,
            'body'    => $body,
            'data'    => $data,
        ]);
    }

    public function checkAndAwardBadgesPublic(): void { $this->checkAndAwardBadges(); }

    protected function checkAndAwardBadges(): void
    {
        $badges     = Badge::all();
        $myBadgeIds = $this->badges()->pluck('badges.id')->toArray();
        foreach ($badges as $badge) {
            if (!in_array($badge->id, $myBadgeIds) && $this->meetsBadgeRequirement($badge)) {
                $this->badges()->attach($badge->id, ['earned_at' => now()]);
                $this->sendNotification('badge_earned', 'Badge Baru: ' . $badge->name, $badge->description);
            }
        }
    }

    protected function meetsBadgeRequirement(Badge $badge): bool
    {
        return match($badge->requirement_type) {
            'xp'       => $this->xp_points >= $badge->requirement_value,
            'sessions' => $this->certificates()->count() >= $badge->requirement_value,
            default    => false,
        };
    }
}
