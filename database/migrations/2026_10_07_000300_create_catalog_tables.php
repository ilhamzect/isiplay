<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('icon')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('publisher')->nullable();
            $table->string('image')->nullable(); // relative path on the public disk
            $table->string('banner')->nullable();
            $table->text('description')->nullable();
            $table->text('instructions')->nullable();
            // Checkout form schema: [{key, label, type, placeholder, required, options?}]
            $table->json('input_fields')->nullable();
            $table->boolean('nickname_check')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // A sellable denomination ("86 Diamonds", "Weekly Pass", a joki job…).
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('sku', 60)->unique();
            $table->string('type', 20)->default('topup'); // topup | voucher | service
            $table->string('image')->nullable();
            $table->unsignedInteger('sla_minutes')->nullable(); // expected fulfilment time (service)
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // Which distributors can fulfil a product, at what cost. A product can
        // have several suppliers; SupplierSelector picks one per order.
        Schema::create('product_suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('distributor', 40);
            $table->string('supplier_sku');
            $table->decimal('cost_price', 15, 2);
            $table->boolean('is_available')->default(true);
            $table->unsignedInteger('priority')->default(0); // lower = tried first
            $table->json('meta')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'distributor']);
            $table->index(['distributor', 'supplier_sku']);
        });

        // Markup rules. Most specific scope wins (product > game > category >
        // global); a level-specific rule beats the level-less one in the same scope.
        Schema::create('price_rules', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 20); // global | category | game | product
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->foreignId('membership_level_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 10); // percent | flat | fixed
            $table->decimal('value', 15, 4);
            $table->decimal('min_profit', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['scope', 'scope_id']);
        });

        Schema::create('catalog_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->string('distributor', 40);
            $table->string('status', 20); // running | success | failed
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('disabled_count')->default(0);
            $table->json('changes')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_sync_logs');
        Schema::dropIfExists('price_rules');
        Schema::dropIfExists('product_suppliers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('games');
        Schema::dropIfExists('game_categories');
    }
};
