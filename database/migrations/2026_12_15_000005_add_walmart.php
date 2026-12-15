<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One branch sells on Walmart. Empty ship node means the seller's default node.
        Schema::table('branches', function (Blueprint $table) {
            $table->boolean('walmart_linked')->default(false);
            $table->string('walmart_ship_node')->nullable();
        });

        // The last number Walmart reported, to spot drift before it causes an oversell.
        Schema::table('stocks', function (Blueprint $table) {
            $table->integer('walmart_quantity')->nullable();
            $table->timestamp('walmart_checked_at')->nullable();
            $table->string('walmart_error')->nullable();
        });

        // Where a sale came from: null is this app, 'walmart' is a Walmart order.
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('channel')->nullable()->index();
        });

        // Each Walmart order line is recorded once, however often orders are fetched.
        Schema::create('walmart_order_lines', function (Blueprint $table) {
            $table->id();
            $table->string('purchase_order_id');
            $table->string('line_number');
            $table->string('sku');
            $table->integer('quantity');
            $table->timestamp('ordered_at');
            $table->foreignId('stock_movement_id')->nullable()->constrained()->nullOnDelete();
            $table->string('problem')->nullable();
            $table->timestamps();
            $table->unique(['purchase_order_id', 'line_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('walmart_order_lines');
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['channel']);
            $table->dropColumn('channel');
        });
        Schema::table('stocks', fn (Blueprint $table) => $table->dropColumn(['walmart_quantity', 'walmart_checked_at', 'walmart_error']));
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn(['walmart_linked', 'walmart_ship_node']));
    }
};
