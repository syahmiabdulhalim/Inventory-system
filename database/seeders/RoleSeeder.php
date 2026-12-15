<?php

namespace Database\Seeders;

use App\Support\Access;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /** Admin, manager and staff with their default permissions. */
    public function run(): void
    {
        Access::install();
    }
}
