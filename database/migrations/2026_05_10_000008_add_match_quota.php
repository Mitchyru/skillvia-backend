<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->integer('monthly_match_count')->default(0)->after('premium_plan');
            $table->timestamp('match_quota_reset_at')->nullable()->after('monthly_match_count');
        });
    }
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['monthly_match_count','match_quota_reset_at']);
        });
    }
};
