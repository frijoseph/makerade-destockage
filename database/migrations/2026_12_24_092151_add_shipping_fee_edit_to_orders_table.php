<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('shipping_fee_set_at')->nullable()->after('shipping_fee');
            $table->foreignId('shipping_fee_set_by')->nullable()->after('shipping_fee_set_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shipping_fee_set_by');
            $table->dropColumn('shipping_fee_set_at');
        });
    }
};
