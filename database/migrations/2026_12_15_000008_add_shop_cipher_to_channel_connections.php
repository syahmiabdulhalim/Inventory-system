<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // TikTok Shop names a shop in every call by this cipher, not by its ID.
    public function up(): void
    {
        Schema::table('channel_connections', fn (Blueprint $table) => $table->string('shop_cipher')->nullable());
    }

    public function down(): void
    {
        Schema::table('channel_connections', fn (Blueprint $table) => $table->dropColumn('shop_cipher'));
    }
};
