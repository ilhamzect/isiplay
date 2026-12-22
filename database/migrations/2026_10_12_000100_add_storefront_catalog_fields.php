<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            // Storefront filter tab: game | voucher | app | service | ppob
            $table->string('type', 20)->default('game')->after('slug')->index();
        });

        Schema::table('products', function (Blueprint $table) {
            // Price actually charged when set; the regular price is shown struck through.
            $table->decimal('discount_price', 15, 2)->nullable()->after('image');
            // Item group inside a game ("Weekly Pass", "Diamond"…), a tab on the game page.
            $table->string('group_name', 60)->nullable()->after('discount_price');
        });
    }

    public function down(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->dropColumn('type'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['discount_price', 'group_name']));
    }
};
