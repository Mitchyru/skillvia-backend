<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('premium_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');           // Basic, Pro, Scholar
            $table->string('slug')->unique();
            $table->text('description');
            $table->integer('price');         // in IDR
            $table->integer('duration_days'); // 30, 90, 365
            $table->json('features');         // list of feature keys
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('premium_plans');
            $table->string('midtrans_order_id')->unique();
            $table->string('midtrans_transaction_id')->nullable();
            $table->integer('amount');
            $table->enum('status', ['pending','paid','failed','expired','cancelled'])->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->json('payment_detail')->nullable();
            $table->timestamps();
        });

        // Add premium fields to users
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_premium')->default(false)->after('is_admin');
            $table->timestamp('premium_expires_at')->nullable()->after('is_premium');
            $table->string('premium_plan')->nullable()->after('premium_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_premium','premium_expires_at','premium_plan']);
        });
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('premium_plans');
    }
};
