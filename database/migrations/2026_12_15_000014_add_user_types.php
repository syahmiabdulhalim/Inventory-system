<?php

use App\Support\Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // User types: which modules each role sees and changes, and whether it sees one branch or all.
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('branch_scope', 3)->default('all'); // own or all
        });
        // Admin, manager and staff keep exactly what they could do before.
        Access::install();
    }

    public function down(): void
    {
        DB::table('role_has_permissions')->delete();
        DB::table('model_has_permissions')->delete();
        DB::table('permissions')->delete();
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn('branch_scope'));
    }
};
