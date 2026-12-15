<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // A temporary password from the admin must be changed at first sign-in, before it runs out.
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('password_expires_at')->nullable();
            // Turned off when someone leaves: no sign-in, history kept.
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['must_change_password', 'password_expires_at', 'deactivated_at', 'last_login_at']));
    }
};
