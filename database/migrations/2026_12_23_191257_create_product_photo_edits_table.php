<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per product: the background replacement of its main photo (proposal to validate, then applied or refused).
     */
    public function up(): void
    {
        Schema::create('product_photo_edits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->string('original_image')->nullable();
            $table->string('source_path');
            $table->string('preview_path')->nullable();
            $table->string('applied_path')->nullable();
            $table->json('settings')->nullable();
            $table->json('warnings')->nullable();
            $table->boolean('cropped_only')->default(false);
            $table->boolean('busy_background')->default(false)->index();
            $table->boolean('risky')->default(false)->index();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_photo_edits');
    }
};
