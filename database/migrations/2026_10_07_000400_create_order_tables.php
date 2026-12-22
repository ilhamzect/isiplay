<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('invoice', 40)->unique();
            // purchase = game product; topup = wallet top-up; membership = level upgrade.
            $table->string('type', 20)->default('purchase');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contact_phone', 30)->nullable();
            $table->string('contact_email')->nullable();

            $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name'); // snapshot, survives catalog edits
            $table->unsignedInteger('quantity')->default(1);
            $table->json('target'); // checkout form values: user_id, zone, nickname…
            $table->json('meta')->nullable(); // type-specific data, e.g. membership level id

            $table->decimal('cost_price', 15, 2)->default(0);
            $table->decimal('price', 15, 2);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('fee', 15, 2)->default(0);
            $table->decimal('total', 15, 2);

            // See App\Domain\Ordering\OrderStatus for the state machine.
            $table->string('status', 20)->default('pending');

            $table->string('payment_gateway', 40)->nullable();
            $table->string('payment_channel', 40)->nullable();
            $table->string('payment_ref')->nullable();
            $table->json('payment_payload')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            $table->string('distributor', 40)->nullable();
            $table->string('supplier_sku')->nullable();
            $table->string('supplier_ref')->nullable();
            $table->unsignedSmallInteger('fulfilment_attempts')->default(0);
            $table->json('tried_distributors')->nullable(); // for fallback: never retry the same one
            $table->text('serial_number')->nullable(); // voucher code / SN from distributor
            $table->timestamp('fulfilled_at')->nullable();

            $table->string('source', 20)->default('web'); // web | admin | api
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['payment_gateway', 'payment_ref']);
            $table->index(['distributor', 'supplier_ref']);
        });

        Schema::create('order_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->string('event', 40); // status_changed | payment_webhook | distributor_request | note…
            $table->text('message')->nullable();
            $table->json('payload')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('affiliate_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete(); // the referrer
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('status', 20)->default('pending'); // pending | paid | cancelled
            $table->timestamps();

            $table->unique('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_commissions');
        Schema::dropIfExists('order_logs');
        Schema::dropIfExists('orders');
    }
};
