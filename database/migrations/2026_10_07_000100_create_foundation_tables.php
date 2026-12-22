<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Key/value settings (App\Support\Settings, helper setting()).
        Schema::create('option', function (Blueprint $table) {
            $table->id();
            $table->string('option_name')->unique();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        // Provider credentials (distributor / payment / notification / storage).
        // `credentials` is cast as encrypted JSON on the model.
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('provider', 40);
            $table->string('name')->nullable();
            $table->text('credentials')->nullable();
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamp('last_tested_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->text('last_test_message')->nullable();
            $table->timestamps();

            $table->unique(['type', 'provider']);
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('disk', 20)->default('uploads');
            $table->string('path'); // always relative to the disk root
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('alt')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
        Schema::dropIfExists('integrations');
        Schema::dropIfExists('option');
    }
};
