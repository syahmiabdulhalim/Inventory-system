<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // What the shop pays for one. Empty until someone fills it in.
            $table->decimal('cost_price', 8, 2)->nullable();
            // The number printed under the bars (EAN, UPC), when it is not the SKU.
            $table->string('barcode', 64)->nullable()->unique();
        });

        // Cost at the time of sale, so profit in old reports stays right when the cost changes.
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->decimal('unit_cost', 8, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropColumn('unit_cost'));
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['barcode']);
            $table->dropColumn(['cost_price', 'barcode']);
        });
    }
};
