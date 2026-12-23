<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per visit (a browsing session). No IP address and no name is ever stored.
     */
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->string('visitor_key', 64)->index();
            $table->boolean('is_returning')->default(false);
            $table->timestamp('started_at')->index();
            $table->timestamp('last_seen_at');
            $table->string('landing_path', 255)->nullable();
            $table->string('referrer_host', 120)->nullable();
            $table->string('source', 20)->default('direct')->index();
            $table->string('utm_source', 80)->nullable();
            $table->string('utm_medium', 80)->nullable();
            $table->string('utm_campaign', 120)->nullable();
            $table->string('device', 12)->default('desktop');
            $table->string('browser', 30)->nullable();
            $table->string('os', 30)->nullable();
            $table->string('country', 2)->nullable();
            $table->unsignedInteger('pages_count')->default(0);
            $table->unsignedInteger('events_count')->default(0);
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('order_total', 12, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
