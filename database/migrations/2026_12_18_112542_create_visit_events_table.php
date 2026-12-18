<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a visitor did: pages seen, products viewed, cart and checkout steps, searches, clicks…
     */
    public function up(): void
    {
        Schema::create('visit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('path', 255)->nullable();
            $table->string('subject', 160)->nullable();
            $table->unsignedInteger('value')->nullable();
            $table->timestamp('created_at')->index();

            $table->index(['type', 'created_at']);
            $table->index(['type', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_events');
    }
};
