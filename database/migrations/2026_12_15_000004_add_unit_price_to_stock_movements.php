<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The price of one unit when it was sold; empty for other changes.
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->decimal('unit_price', 8, 2)->nullable();
        });

        // Older sales never kept their price; today's price is the best guess.
        DB::table('stock_movements')->where('reason', 'sold')->update([
            'unit_price' => DB::raw('(select price from products where products.id = stock_movements.product_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn('unit_price');
        });
    }
};
