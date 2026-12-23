<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->boolean('is_enabled')->default(false);
            $table->unsignedSmallInteger('delay')->default(1);
            $table->json('channels');
            $table->string('subject', 150);
            $table->text('body');
            $table->string('button_label', 40)->nullable();
            $table->string('url', 255)->nullable();
            $table->string('coupon_code', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('automation_logs', function (Blueprint $table) {
            $table->id();
            $table->string('automation_key', 30);
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('subject_id')->default(0);
            $table->timestamp('sent_at');
            $table->unique(['automation_key', 'customer_id', 'subject_id']);
            $table->index(['customer_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_logs');
        Schema::dropIfExists('automations');
    }
};
