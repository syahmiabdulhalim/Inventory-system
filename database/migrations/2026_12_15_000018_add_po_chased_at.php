<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When the supplier was last asked about a late delivery.
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->timestamp('chased_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropColumn('chased_at'));
    }
};
