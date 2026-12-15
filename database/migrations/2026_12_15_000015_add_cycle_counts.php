<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stocks', function (Blueprint $table) {
            // When this product was last counted at this branch; daily counts pick the longest ago first.
            $table->timestamp('counted_at')->nullable();
        });
        Schema::table('stock_takes', function (Blueprint $table) {
            // A daily count of only the products due, not the whole branch.
            $table->boolean('cycle')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('stock_takes', fn (Blueprint $table) => $table->dropColumn('cycle'));
        Schema::table('stocks', fn (Blueprint $table) => $table->dropColumn('counted_at'));
    }
};
