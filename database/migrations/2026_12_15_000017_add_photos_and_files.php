<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // More photos of a product; products.photo stays the main one.
        Schema::create('product_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
        // A photo of the damage, kept private.
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('photo')->nullable();
        });
        // The supplier's invoice and delivery order, kept private.
        Schema::create('purchase_order_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path');
            $table->string('name');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_files');
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropColumn('photo'));
        Schema::dropIfExists('product_photos');
    }
};
