<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Add location to users
        Schema::table('users', function (Blueprint $table) {
            $table->string('location')->nullable()->after('institution');
            $table->string('google_id')->nullable()->after('password');
            $table->boolean('is_admin')->default(false)->after('google_id');
            $table->enum('status', ['active','warned','banned'])->default('active')->after('is_admin');
        });

        // Notifications
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // exchange_request|exchange_accepted|exchange_rejected|session_scheduled|session_reminder|badge_earned|rating_received
            $table->string('title');
            $table->text('body');
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        // Reports / Suggestions
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reported_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('type', ['rating_abuse','skill_request','content_violation','other']);
            $table->string('subject');
            $table->text('description');
            $table->json('evidence')->nullable(); // exchange_id, rating_id, etc
            $table->enum('status', ['pending','reviewed','resolved','dismissed'])->default('pending');
            $table->text('admin_note')->nullable();
            $table->timestamps();
        });

        // Quiz questions
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exchange_id')->constrained()->cascadeOnDelete();
            $table->foreignId('creator_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->json('questions'); // [{question, options:[A,B,C,D], answer, explanation}]
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });

        // Quiz attempts
        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->integer('score'); // 0-100
            $table->json('answers');
            $table->integer('xp_earned')->default(0);
            $table->boolean('passed')->default(false);
            $table->timestamps();
        });

        // XP Redemptions
        Schema::create('xp_rewards', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description');
            $table->string('icon')->default('🎁');
            $table->integer('xp_cost');
            $table->string('voucher_type'); // food|transport|entertainment|other
            $table->boolean('is_active')->default(true);
            $table->integer('stock')->default(100);
            $table->timestamps();
        });

        Schema::create('xp_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('xp_reward_id')->constrained('xp_rewards')->cascadeOnDelete();
            $table->string('code')->unique();
            $table->enum('status', ['pending','fulfilled','cancelled'])->default('pending');
            $table->timestamps();
        });

        // Chat attachments
        Schema::table('messages', function (Blueprint $table) {
            $table->string('attachment_path')->nullable()->after('body');
            $table->string('attachment_name')->nullable()->after('attachment_path');
            $table->string('attachment_type')->nullable()->after('attachment_name');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['attachment_path','attachment_name','attachment_type']);
        });
        Schema::dropIfExists('xp_redemptions');
        Schema::dropIfExists('xp_rewards');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('quizzes');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('notifications');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['location','google_id','is_admin','status']);
        });
    }
};
