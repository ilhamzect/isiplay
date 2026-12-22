<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_levels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('rank')->default(0); // higher = better tier
            $table->decimal('upgrade_price', 15, 2)->default(0);
            $table->decimal('min_total_spend', 15, 2)->nullable(); // auto-upgrade threshold
            $table->json('benefits')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Store buyers (separate auth guard from admin `users`).
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable()->unique();
            $table->string('phone', 30)->nullable()->unique();
            $table->string('password')->nullable();
            $table->foreignId('membership_level_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('balance', 15, 2)->default(0);
            $table->decimal('coin', 15, 2)->default(0);
            $table->decimal('total_spend', 15, 2)->default(0);
            $table->string('referral_code', 20)->nullable()->unique();
            $table->foreignId('referred_by')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('status', 20)->default('active'); // active | suspended
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('customer_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        // Ledger for customer balance and coin. Every change to
        // customers.balance / customers.coin goes through a row here.
        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('wallet', 10); // balance | coin
            $table->string('direction', 6); // credit | debit
            $table->decimal('amount', 15, 2);
            $table->decimal('balance_after', 15, 2);
            $table->string('reason', 30); // topup | purchase | refund | commission | reward | redeem | adjustment
            $table->nullableMorphs('reference');
            $table->string('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['customer_id', 'wallet', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('customer_password_reset_tokens');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('membership_levels');
    }
};
