<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason');
            $table->integer('change');
            $table->integer('quantity_after');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        // Products that already exist start their history at their current quantity.
        DB::table('stock_movements')->insertUsing(
            ['product_id', 'reason', 'change', 'quantity_after', 'created_at', 'updated_at'],
            DB::table('products')->select('id', DB::raw("'existing'"), 'quantity', 'quantity')
                ->selectRaw('?, ?', [now(), now()])
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
