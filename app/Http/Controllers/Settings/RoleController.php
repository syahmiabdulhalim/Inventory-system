<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/** User types: what each sees and changes, and which branches. Needs "Settings: change". */
class RoleController extends Controller
{
    /** Code and tests use these names; they can't be renamed or removed. */
    private const BUILT_IN = ['admin', 'manager', 'staff'];

    public function store(Request $request)
    {
        $validated = $request->validateWithBag('newType', [
            'name' => $this->nameRules(),
            'preset' => ['required', Rule::in(array_keys(Access::presets()))],
        ], [], ['preset' => 'starting point']);
        if (Role::count() >= 20) {
            throw ValidationException::withMessages(['name' => 'There are already 20 user types. Change one instead.'])->errorBag('newType');
        }

        [, $scope, $permissions] = Access::presets()[$validated['preset']];
        $role = Role::create(['name' => $validated['name'], 'guard_name' => 'web']);
        $role->forceFill(['branch_scope' => $scope])->save();
        $role->syncPermissions($permissions);
        AuditLog::record('role.created', $role->name, ['permissions' => [null, implode(', ', $permissions)], 'branch_scope' => [null, $scope]]);

        return redirect()->route('settings.show', ['module' => 'roles', 'open' => $role->id])
            ->with('status', "{$role->name} added. Check its ticks, then give it to people on the Branches page.");
    }

    public function update(Request $request, Role $role)
    {
        abort_if($role->name === 'admin', 403, 'The admin type always has everything.');
        $bag = 'type'.$role->id;
        $validated = $request->validateWithBag($bag, [
            'name' => in_array($role->name, self::BUILT_IN) ? 'prohibited' : ['sometimes', ...$this->nameRules($role)],
            'branch_scope' => ['required', Rule::in(array_keys(Access::SCOPES))],
            'permissions' => 'array',
            'permissions.*' => ['string', Rule::in(Access::permissions())],
        ]);
        $permissions = Access::withViews($validated['permissions'] ?? []);

        // Taking Settings away from your own type would lock you out of this page.
        $user = $request->user();
        if (! $user->hasRole('admin') && $user->hasRole($role->name) && ! in_array('settings.manage', $permissions)) {
            throw ValidationException::withMessages(['permissions' => 'This is your own user type. Keep "Settings: change", or ask an admin.'])->errorBag($bag);
        }

        $before = ['name' => $role->name, 'branch_scope' => $role->branch_scope, 'permissions' => $role->permissions->pluck('name')];
        $role->forceFill(['branch_scope' => $validated['branch_scope']] + (isset($validated['name']) ? ['name' => $validated['name']] : []))->save();
        $role->syncPermissions($permissions);
        $changes = array_filter([
            'name' => $before['name'] !== $role->name ? [$before['name'], $role->name] : null,
            'branch_scope' => $before['branch_scope'] !== $role->branch_scope ? [$before['branch_scope'], $role->branch_scope] : null,
            'permissions_added' => ($added = collect($permissions)->diff($before['permissions']))->isNotEmpty() ? [null, $added->implode(', ')] : null,
            'permissions_removed' => ($removed = $before['permissions']->diff($permissions))->isNotEmpty() ? [$removed->implode(', '), null] : null,
        ]);
        if ($changes) {
            AuditLog::record('role.updated', $role->name, $changes);
        }

        return redirect()->route('settings.show', ['module' => 'roles', 'open' => $role->id])->with('status', ucfirst($role->name).' saved.');
    }

    public function destroy(Role $role)
    {
        abort_if(in_array($role->name, self::BUILT_IN), 403, 'Built-in user types stay.');
        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['type' => 'People still have '.$role->name.'. Give them another type first.'])->errorBag('type'.$role->id);
        }
        $role->delete();
        AuditLog::record('role.deleted', $role->name);

        return redirect()->route('settings.show', 'roles')->with('status', ucfirst($role->name).' removed.');
    }

    private function nameRules(?Role $role = null): array
    {
        return ['required', 'string', 'min:2', 'max:40', 'regex:/^[\pL\pN][\pL\pN &\'\/-]*$/u', function ($attribute, $value, $fail) use ($role) {
            // "Cashier" and "cashier " would be two types to the system but one to people.
            if (Role::whereRaw('lower(name) = ?', [mb_strtolower(trim($value))])->when($role, fn ($q) => $q->whereKeyNot($role->id))->exists()) {
                $fail('There is already a user type with this name.');
            }
        }];
    }
}
