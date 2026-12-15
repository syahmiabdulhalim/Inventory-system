<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/** People with "Branches and people: change" add people and choose their user type and branch. There is no public sign-up. */
class UserController extends Controller
{
    /** name => label, for every user type. */
    public static function roles(): array
    {
        return Role::orderBy('id')->pluck('name')->mapWithKeys(fn ($name) => [$name => ucfirst($name)])->all();
    }

    public function store(Request $request)
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $validated = $request->validateWithBag('newPerson', [
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users')],
            ...$this->roleRules($request),
        ], ['email.unique' => 'Someone already has this email.'] + $this->roleMessages());

        // They choose their own password from the emailed link; this random one is never shown.
        $user = DB::transaction(function () use ($validated) {
            $user = User::create(['name' => $validated['name'], 'email' => $validated['email'], 'password' => Str::password(32)]);
            $user->forceFill(['branch_id' => $validated['branch_id'] ?? null])->save();

            AuditLog::record('user.role', "{$user->name} ({$user->email})", ['user_type' => [null, $validated['role']]], $user);

            return $user->assignRole($validated['role']);
        });
        Password::sendResetLink(['email' => $user->email]);

        return redirect()->route('branches.index', ['tab' => 'people'])
            ->with('status', "{$user->name} added. They will get an email to set their password.");
    }

    public function update(Request $request, User $user)
    {
        // Each person's row on the page shows its own errors.
        $bag = 'person'.$user->id;
        $validated = $request->validateWithBag($bag, $this->roleRules($request), $this->roleMessages());

        // An admin who demotes themselves could leave the shop with no admin at all.
        if ($user->is($request->user()) && ! $user->hasRole($validated['role'])) {
            throw ValidationException::withMessages(['role' => 'You can\'t change your own role. Ask another admin.'])->errorBag($bag);
        }

        $before = $user->roles->pluck('name')->first();
        DB::transaction(function () use ($user, $validated) {
            $user->forceFill(['branch_id' => $validated['branch_id'] ?? null])->save();
            $user->syncRoles([$validated['role']]);
        });
        if ($before !== $validated['role']) {
            AuditLog::record('user.role', "{$user->name} ({$user->email})", ['user_type' => [$before, $validated['role']]], $user);
        }

        // Back to the same filter and page of the people list.
        return redirect()->back(fallback: route('branches.index', ['tab' => 'people']))->with('status', "{$user->name} updated.");
    }

    private function roleRules(Request $request): array
    {
        return [
            'role' => ['required', Rule::in(array_keys(self::roles())), function ($attribute, $value, $fail) use ($request) {
                // Nobody hands out more than they have: someone who can add people can't make themselves an admin through a friend.
                $type = Role::where('name', $value)->first();
                $actor = $request->user();
                if ($type && ! $actor->hasRole('admin')
                    && ($type->name === 'admin' || $type->permissions->pluck('name')->diff($actor->getAllPermissions()->pluck('name'))->isNotEmpty()
                        || ($type->branch_scope === 'all' && ! $actor->seesAllBranches()))) {
                    $fail('You can\'t give a user type that can do more than yours.');
                }
            }],
            // People kept to their own branch must have one.
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id'),
                Rule::requiredIf(fn () => Role::where('name', $request->input('role'))->value('branch_scope') === 'own')],
        ];
    }

    private function roleMessages(): array
    {
        return ['branch_id.required' => 'This user type only sees its own branch. Choose the branch they work at.'];
    }
}
