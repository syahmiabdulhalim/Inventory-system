<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Branches\Branch;
use App\Models\Concerns\Audited;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasFactory, HasRoles, Notifiable;

    /** False when their user type keeps them to their own branch. */
    public function seesAllBranches(): bool
    {
        return $this->hasRole('admin') || $this->roles->contains('branch_scope', 'all');
    }

    /** Hours a temporary password works before the admin has to send a new one. */
    public const TEMP_PASSWORD_HOURS = 72;

    /** People who can still sign in; left-out people get no alerts or emails. */
    public function scopeActive($query)
    {
        return $query->whereNull('deactivated_at');
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /**
     * A new temporary password, to change at first sign-in. Easy to read out: no 0/o or 1/l.
     *
     * @return string the password, shown or emailed once and never stored as it is
     */
    public function giveTemporaryPassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $password = collect(range(1, 3))->map(fn () => collect(range(1, 4))->map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)])->implode(''))->implode('-');
        $this->forceFill(['password' => $password, 'must_change_password' => true, 'password_expires_at' => now()->addHours(self::TEMP_PASSWORD_HOURS)])->save();

        return $password;
    }

    /** Signs in with a code from an authenticator app as well as the password. */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /** The branch this person works at. */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'must_change_password' => 'boolean',
            'password_expires_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /** @return list<string> */
    public function auditFields(): array
    {
        return ['name', 'email', 'branch_id'];
    }

    public function auditName(): string
    {
        return "{$this->name} ({$this->email})";
    }
}
