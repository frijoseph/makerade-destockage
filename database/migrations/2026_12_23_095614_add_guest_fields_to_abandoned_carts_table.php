<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('abandoned_carts', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->change();
            $table->string('phone', 20)->nullable()->unique()->after('customer_id');
            $table->string('name', 120)->nullable()->after('phone');
            $table->string('email', 190)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('abandoned_carts', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropColumn(['phone', 'name', 'email']);
        });
    }
};
