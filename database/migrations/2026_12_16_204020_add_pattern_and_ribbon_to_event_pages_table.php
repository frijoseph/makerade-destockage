<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_pages', function (Blueprint $table): void {
            $table->string('pattern', 20)->default('none')->after('effect');
            $table->string('ribbon_color', 20)->default('#c8202f')->after('accent_color');
        });
    }

    public function down(): void
    {
        Schema::table('event_pages', function (Blueprint $table): void {
            $table->dropColumn(['pattern', 'ribbon_color']);
        });
    }
};
