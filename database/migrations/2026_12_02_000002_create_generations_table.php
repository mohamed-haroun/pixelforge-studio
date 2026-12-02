<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('pixelforge_id')->nullable()->unique();
            $table->string('status')->default('queued')->index();

            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_images')->nullable();

            $table->json('rates')->nullable();
            $table->json('usage')->nullable();

            // Money, in nanodollars. Estimates are provider cost; *_charge_nano is cost + markup.
            $table->bigInteger('estimated_cost_nano')->default(0);
            $table->bigInteger('max_cost_nano')->default(0);
            $table->bigInteger('estimated_charge_nano')->default(0);
            $table->bigInteger('max_charge_nano')->default(0);
            $table->bigInteger('reserved_nano')->default(0);
            $table->bigInteger('provider_cost_nano')->nullable();
            $table->bigInteger('charged_nano')->nullable();

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();

            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();

            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('pixelforge_created_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
