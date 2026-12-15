<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Rupiah and dong prices run into the millions; 8,2 stopped at 999,999.99.
    // Stock reasons are the shop's own kinds of stock change, next to the built-in ones.
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('price', 15, 2)->change();
            $table->decimal('cost_price', 15, 2)->nullable()->change();
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->decimal('unit_price', 15, 2)->nullable()->change();
            $table->decimal('unit_cost', 15, 2)->nullable()->change();
        });

        Schema::create('stock_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->string('direction', 3); // "in" adds stock, "out" takes it away
            $table->boolean('note_required')->default(false);
            // Old reasons are switched off, never deleted, so history keeps its name.
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('stock_reason_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_reason_id');
        });
        Schema::dropIfExists('stock_reasons');
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->decimal('unit_price', 8, 2)->nullable()->change();
            $table->decimal('unit_cost', 8, 2)->nullable()->change();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('price', 8, 2)->change();
            $table->decimal('cost_price', 8, 2)->nullable()->change();
        });
    }
};
