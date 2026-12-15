<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });
        $main = DB::table('branches')->insertGetId(['name' => 'Main branch', 'created_at' => now(), 'updated_at' => now()]);

        // Stock now lives per branch: today's quantities and reorder points move to the main branch.
        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->integer('quantity')->default(0);
            $table->integer('low_stock_threshold')->default(5);
            $table->timestamps();
            $table->unique(['branch_id', 'product_id']);
        });
        DB::table('stocks')->insertUsing(
            ['branch_id', 'product_id', 'quantity', 'low_stock_threshold', 'created_at', 'updated_at'],
            DB::table('products')->selectRaw('?, id, quantity, low_stock_threshold, ?, ?', [$main, now(), now()])
        );

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->foreignId('transfer_branch_id')->nullable()->constrained('branches');
        });
        DB::table('stock_movements')->update(['branch_id' => $main]);
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable(false)->change();
        });

        // Everyone who already works here keeps working at the main branch.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
        });
        DB::table('users')->update(['branch_id' => $main]);

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['quantity', 'low_stock_threshold']);
        });
    }

    public function down(): void
    {
        // Stock from every branch is added together; the first branch's reorder point is kept.
        Schema::table('products', function (Blueprint $table) {
            $table->integer('quantity')->default(0);
            $table->integer('low_stock_threshold')->default(5);
        });
        DB::table('products')->update([
            'quantity' => DB::raw('(select coalesce(sum(quantity), 0) from stocks where stocks.product_id = products.id)'),
            'low_stock_threshold' => DB::raw('coalesce((select low_stock_threshold from stocks where stocks.product_id = products.id order by branch_id limit 1), 5)'),
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('transfer_branch_id');
            $table->dropConstrainedForeignId('branch_id');
        });
        Schema::dropIfExists('stocks');
        Schema::dropIfExists('branches');
    }
};
