<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Off for one product at one branch keeps the reorder point people typed, e.g. for a seasonal item.
        Schema::table('stocks', function (Blueprint $table) {
            $table->boolean('reorder_auto')->default(true);
        });
        // When the last of an order arrived: with ordered_at it gives each supplier's real delivery time.
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->timestamp('received_at')->nullable();
        });
        DB::table('purchase_orders')->where('status', 'received')->update(['received_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropColumn('received_at'));
        Schema::table('stocks', fn (Blueprint $table) => $table->dropColumn('reorder_auto'));
    }
};
