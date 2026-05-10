<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Certificates: add PDF + tutor form data
        Schema::table('certificates', function (Blueprint $table) {
            $table->string('recipient_name')->nullable()->after('issued_at');
            $table->string('tutor_name')->nullable()->after('recipient_name');
            $table->string('skill_name')->nullable()->after('tutor_name');
            $table->text('description')->nullable()->after('skill_name'); // what was learned
            $table->integer('quiz_score')->nullable()->after('description');
            $table->string('pdf_path')->nullable()->after('quiz_score');
            $table->string('certificate_number')->nullable()->after('pdf_path');
        });

        // XP Rewards: add banner image support
        Schema::table('xp_rewards', function (Blueprint $table) {
            $table->string('banner_path')->nullable()->after('icon'); // uploaded image
        });

        // Quizzes: add tutor customization fields
        Schema::table('quizzes', function (Blueprint $table) {
            $table->integer('pass_score')->default(70)->after('is_published'); // passing %
            $table->boolean('tutor_must_approve')->default(true)->after('pass_score');
        });

        // Quiz attempts: add tutor_approved field
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->boolean('tutor_approved')->default(false)->after('passed');
            $table->timestamp('approved_at')->nullable()->after('tutor_approved');
        });
    }

    public function down(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropColumn(['tutor_approved','approved_at']);
        });
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn(['pass_score','tutor_must_approve']);
        });
        Schema::table('xp_rewards', function (Blueprint $table) {
            $table->dropColumn('banner_path');
        });
        Schema::table('certificates', function (Blueprint $table) {
            $table->dropColumn(['recipient_name','tutor_name','skill_name','description','quiz_score','pdf_path','certificate_number']);
        });
    }
};
