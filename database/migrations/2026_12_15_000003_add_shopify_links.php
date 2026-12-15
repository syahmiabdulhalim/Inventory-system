<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('shopify_location_id')->nullable()->unique();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->string('shopify_inventory_item_id')->nullable()->index();
        });
        // Shopify can send updates out of order: older ones than this are ignored.
        Schema::table('stocks', function (Blueprint $table) {
            $table->timestamp('shopify_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stocks', fn (Blueprint $table) => $table->dropColumn('shopify_updated_at'));
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['shopify_inventory_item_id']);
            $table->dropColumn('shopify_inventory_item_id');
        });
        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique(['shopify_location_id']);
            $table->dropColumn('shopify_location_id');
        });
    }
};
