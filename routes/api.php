<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\{
    AuthController, UserController, SkillController, ExchangeController,
    SessionController, MessageController, RatingController, BadgeController,
    CertificateController, LeaderboardController, NotificationController,
    ReportController, QuizController, XpController, AdminController,
    PremiumController
};

// ── Public ──────────────────────────────────────────────────────────────────
Route::post('/register',   [AuthController::class,'register']);
Route::post('/login',      [AuthController::class,'login']);
Route::get('/users/count', [UserController::class,'publicCount']);
Route::get('/premium/plans', [PremiumController::class,'plans']);

// Midtrans webhook (no auth, verified by signature)
Route::post('/premium/webhook', [PremiumController::class,'webhook']);

// ── Authenticated ────────────────────────────────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {

    // Auth
    Route::post('/logout', [AuthController::class,'logout']);
    Route::get('/me',      [AuthController::class,'me']);

    // User
    Route::get('/users',             [UserController::class,'index']);
    Route::get('/users/suggestions', [UserController::class,'suggestions']);
    Route::get('/users/{id}',        [UserController::class,'show']);
    Route::put('/users/profile',     [UserController::class,'update']);
    Route::post('/users/avatar',     [UserController::class,'uploadAvatar']);
    Route::get('/dashboard/stats',   [UserController::class,'dashboardStats']);

    // Skills
    Route::get('/skills',              [SkillController::class,'index']);
    Route::get('/skills/categories',   [SkillController::class,'categories']);
    Route::get('/skills/my',           [SkillController::class,'mySkills']);
    Route::post('/skills/offer',       [SkillController::class,'addOffer']);
    Route::post('/skills/want',        [SkillController::class,'addWant']);
    Route::delete('/skills/offer/{id}',[SkillController::class,'removeOffer']);
    Route::delete('/skills/want/{id}', [SkillController::class,'removeWant']);

    // Matching & Exchanges
    Route::get('/matches',               [ExchangeController::class,'getMatches']);
    Route::get('/exchanges',             [ExchangeController::class,'index']);
    Route::post('/exchanges',            [ExchangeController::class,'store']);
    Route::get('/exchanges/{id}',        [ExchangeController::class,'show']);
    Route::put('/exchanges/{id}/accept', [ExchangeController::class,'accept']);
    Route::put('/exchanges/{id}/reject', [ExchangeController::class,'reject']);
    Route::put('/exchanges/{id}/complete',[ExchangeController::class,'complete']);
    Route::delete('/exchanges/{id}',     [ExchangeController::class,'cancel']);

    // Sessions
    Route::get('/sessions',              [SessionController::class,'index']);
    Route::post('/sessions',             [SessionController::class,'store']);
    Route::get('/sessions/{id}',         [SessionController::class,'show']);
    Route::put('/sessions/{id}',         [SessionController::class,'update']);
    Route::put('/sessions/{id}/complete',[SessionController::class,'complete']);
    Route::delete('/sessions/{id}',      [SessionController::class,'cancel']);

    // Messages
    Route::get('/conversations',         [MessageController::class,'conversations']);
    Route::get('/messages/{exchangeId}', [MessageController::class,'index']);
    Route::post('/messages',             [MessageController::class,'store']);
    Route::put('/messages/{id}/read',    [MessageController::class,'markRead']);

    // Ratings
    Route::post('/ratings',                    [RatingController::class,'store']);
    Route::get('/ratings/user/{userId}',       [RatingController::class,'userRatings']);
    Route::get('/ratings/exchange/{id}/check', [RatingController::class,'hasRated']);

    // Badges & Certs
    Route::get('/badges',          [BadgeController::class,'index']);
    Route::get('/badges/my',       [BadgeController::class,'myBadges']);
    Route::get('/certificates/my', [CertificateController::class,'my']);
    Route::get('/certificates/{id}',[CertificateController::class,'show']);
    Route::post('/certificates/issue',[CertificateController::class,'issue']);

    // Leaderboard
    Route::get('/leaderboard', [LeaderboardController::class,'index']);

    // Notifications
    Route::get('/notifications',           [NotificationController::class,'index']);
    Route::get('/notifications/unread',    [NotificationController::class,'unreadCount']);
    Route::put('/notifications/{id}/read', [NotificationController::class,'markRead']);
    Route::put('/notifications/read-all',  [NotificationController::class,'markAllRead']);

    // Reports
    Route::post('/reports',  [ReportController::class,'store']);
    Route::get('/reports/my',[ReportController::class,'myReports']);

    // Quiz
    Route::post('/quiz/generate',            [QuizController::class,'generate']);
    Route::post('/quizzes',                  [QuizController::class,'store']);
    Route::get('/quizzes/{id}',              [QuizController::class,'show']);
    Route::put('/quizzes/{id}',              [QuizController::class,'update']);
    Route::get('/quizzes/{id}/answers',      [QuizController::class,'showWithAnswers']);
    Route::post('/quizzes/{id}/attempt',     [QuizController::class,'attempt']);
    Route::put('/quiz-attempts/{id}/approve',[QuizController::class,'tutorApprove']);
    Route::get('/exchanges/{id}/quizzes',    [QuizController::class,'forExchange']);
    Route::get('/exchanges/{id}/attempts',   [QuizController::class,'exchangeAttempts']);

    // XP Rewards
    Route::get('/xp-rewards',         [XpController::class,'rewards']);
    Route::post('/xp-rewards/redeem', [XpController::class,'redeem']);
    Route::get('/xp-redemptions/my',  [XpController::class,'myRedemptions']);

    // Premium / Subscription
    Route::post('/premium/order',              [PremiumController::class,'createOrder']);
    Route::get('/premium/check/{orderId}',     [PremiumController::class,'checkStatus']);
    Route::get('/premium/my-subscriptions',    [PremiumController::class,'mySubscriptions']);

    // Admin
    Route::prefix('admin')->group(function () {
        Route::get('/stats',                  [AdminController::class,'stats']);
        Route::get('/users',                  [AdminController::class,'users']);
        Route::post('/users/{id}/warn',       [AdminController::class,'warnUser']);
        Route::post('/users/{id}/ban',        [AdminController::class,'banUser']);
        Route::post('/users/{id}/unban',      [AdminController::class,'unbanUser']);
        Route::delete('/users/{id}',          [AdminController::class,'deleteUser']);
        Route::put('/users/{id}/xp',          [AdminController::class,'setUserXp']);
        Route::get('/skills',                 [AdminController::class,'skills']);
        Route::post('/skills',                [AdminController::class,'addSkill']);
        Route::delete('/skills/{id}',         [AdminController::class,'deleteSkill']);
        Route::get('/reports',                [AdminController::class,'reports']);
        Route::put('/reports/{id}',           [AdminController::class,'resolveReport']);
        Route::get('/xp-rewards',             [AdminController::class,'xpRewards']);
        Route::post('/xp-rewards',            [AdminController::class,'addXpReward']);
        Route::put('/xp-rewards/{id}',        [AdminController::class,'updateXpReward']);
        Route::delete('/xp-rewards/{id}',     [AdminController::class,'deleteXpReward']);
        Route::post('/broadcast',             [AdminController::class,'broadcast']);
        // Premium admin
        Route::get('/subscriptions',          [PremiumController::class,'adminSubscriptions']);
        Route::post('/users/{id}/grant-premium', [PremiumController::class,'adminGrant']);
        Route::post('/users/{id}/revoke-premium',[PremiumController::class,'adminRevoke']);
    });
});
