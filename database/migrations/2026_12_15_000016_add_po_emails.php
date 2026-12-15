<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            // The last time the PDF was emailed to the supplier, and where.
            $table->timestamp('emailed_at')->nullable();
            $table->string('emailed_to')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropColumn(['emailed_at', 'emailed_to']));
    }
};
