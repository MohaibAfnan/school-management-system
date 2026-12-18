<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'login_id', 'password', 'school_id', 'system_role', 'is_active', 'email_verified_at'])]
#[Hidden(['password', 'system_role', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected $appends = ['role'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function schoolMemberships(): HasMany
    {
        return $this->hasMany(SchoolMembership::class);
    }

    protected function role(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->system_role) {
                return $this->system_role;
            }
            if (! $this->school_id) {
                return 'student';
            }

            if ($this->relationLoaded('schoolMemberships')) {
                return $this->schoolMemberships->first(fn (SchoolMembership $membership) => (int) $membership->school_id === (int) $this->school_id && $membership->is_active
                )?->role;
            }

            return $this->schoolMemberships()->where('school_id', $this->school_id)
                ->where('is_active', true)->value('role');
        });
    }

    public function hasRole(string ...$roles): bool
    {
        if ($this->system_role) {
            return in_array($this->system_role, $roles, true);
        }
        if (! $this->school_id) {
            return in_array('student', $roles, true);
        }

        return $this->schoolMemberships()
            ->where('school_id', $this->school_id)
            ->where('is_active', true)
            ->whereIn('role', $roles)
            ->exists();
    }

    public function workspaceRoute(): ?string
    {
        return match ($this->role) {
            'platform_admin' => 'developer.dashboard',
            'school_admin' => 'admin.dashboard',
            'student', 'teacher' => 'dashboard',
            default => null,
        };
    }
}
