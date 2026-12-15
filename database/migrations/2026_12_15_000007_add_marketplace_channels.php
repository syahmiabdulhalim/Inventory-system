<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One connected shop per marketplace (Shopee, Lazada). Tokens are encrypted by the model.
        Schema::create('channel_connections', function (Blueprint $table) {
            $table->id();
            $table->string('channel')->unique();
            $table->string('shop_id');
            $table->string('shop_name')->nullable();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->text('access_token');
            $table->text('refresh_token');
            $table->timestamp('access_expires_at')->nullable();
            $table->timestamp('refresh_expires_at')->nullable();
            $table->timestamp('orders_synced_at')->nullable();
            $table->timestamp('listings_synced_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();
        });

        // Which marketplace listing each product is, found by matching SKUs.
        Schema::create('channel_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('item_id');
            $table->string('variant_id')->nullable();
            $table->string('sku');
            $table->string('error')->nullable();
            $table->timestamps();
            $table->unique(['channel_connection_id', 'product_id']);
        });

        // Each marketplace order line is recorded once, however often orders are fetched.
        Schema::create('channel_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_connection_id')->constrained()->cascadeOnDelete();
            $table->string('order_id');
            $table->string('line_key');
            $table->string('sku');
            $table->integer('quantity');
            $table->timestamp('ordered_at');
            $table->foreignId('stock_movement_id')->nullable()->constrained()->nullOnDelete();
            $table->string('problem')->nullable();
            $table->timestamps();
            $table->unique(['channel_connection_id', 'order_id', 'line_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_order_lines');
        Schema::dropIfExists('channel_listings');
        Schema::dropIfExists('channel_connections');
    }
};
