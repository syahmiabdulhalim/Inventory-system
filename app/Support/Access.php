<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * What each user type may see ("module.view") and change ("module.manage"), and the presets new types start from.
 * The admin type always has everything (see AppServiceProvider), so nobody can lock the shop out.
 */
class Access
{
    /** module => [name, what "see" allows, what "change" allows]; null where that tick does not apply. */
    public const MODULES = [
        'products' => ['Products', 'Products, stock levels and history', 'Add, edit and delete products'],
        'stock' => ['Stock changes', null, 'Record sales, deliveries, damage and counts; move stock; receive orders'],
        'stock_takes' => ['Stock take', 'Count in open stock takes', 'Start counts, see differences, apply or cancel'],
        'reports' => ['Reports', 'Sales and stock reports, CSV and PDF', null],
        'costs' => ['Costs and profit', 'Cost prices, profit and stock value', null],
        'purchase_orders' => ['Purchase orders', 'Orders and their PDF', 'Make, edit, send, close and cancel orders'],
        'suppliers' => ['Suppliers', 'Suppliers and how they deliver', 'Add, edit and remove suppliers'],
        'channels' => ['Sales channels', 'Marketplaces and Walmart; send stock to them', 'Connect, disconnect and link stores'],
        'branches' => ['Branches and people', 'Branches and the people in them', 'Add branches and people, change their type'],
        'settings' => ['Settings', null, 'All settings, stock reasons and user types'],
    ];

    public const SCOPES = ['own' => 'Only their own branch', 'all' => 'All branches'];

    /** Starting points by layer in the organisation: [name, branch scope, permissions]. */
    public static function presets(): array
    {
        $staff = ['products.view', 'stock.manage', 'stock_takes.view', 'reports.view', 'purchase_orders.view'];
        $branchManager = [...$staff, 'products.manage', 'stock_takes.manage', 'costs.view', 'purchase_orders.manage', 'suppliers.view'];

        return [
            'owner' => ['Owner or HQ admin', 'all', self::permissions()],
            'hq_manager' => ['HQ manager', 'all', [...$branchManager, 'suppliers.manage', 'channels.view']],
            'branch_manager' => ['Branch manager', 'own', $branchManager],
            'branch_staff' => ['Branch staff', 'own', $staff],
            'viewer' => ['Finance or viewer', 'all', array_values(array_filter(self::permissions(), fn ($p) => str_ends_with($p, '.view')))],
            'blank' => ['Nothing ticked', 'own', []],
        ];
    }

    /** Every permission that exists, like "products.view". */
    public static function permissions(): array
    {
        return collect(self::MODULES)->flatMap(fn ($module, $key) => array_filter([
            $module[1] !== null ? "{$key}.view" : null,
            $module[2] !== null ? "{$key}.manage" : null,
        ]))->values()->all();
    }

    /** Change always comes with see: you can't edit what you can't open. */
    public static function withViews(array $permissions): array
    {
        $all = self::permissions();
        $views = array_map(fn ($p) => str_replace('.manage', '.view', $p), array_filter($permissions, fn ($p) => str_ends_with($p, '.manage')));

        return array_values(array_intersect($all, array_unique([...$permissions, ...$views])));
    }

    /**
     * Creates the permissions, and gives the built-in types what they could do before user types existed.
     * Used by the migration and RoleSeeder; safe to run again.
     */
    public static function install(): void
    {
        foreach (self::permissions() as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        $presets = self::presets();
        foreach (['admin' => 'owner', 'manager' => 'hq_manager', 'staff' => 'branch_staff'] as $name => $preset) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            if (! $role->permissions()->exists()) {
                $role->syncPermissions($presets[$preset][2]);
                if (Schema::hasColumn('roles', 'branch_scope')) {
                    $role->forceFill(['branch_scope' => $presets[$preset][1]])->save();
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
