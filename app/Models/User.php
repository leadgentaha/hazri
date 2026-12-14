<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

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
            'is_active' => 'boolean',
        ];
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }

    public function sendPasswordResetNotification($token): void
    {
        if ($this->is_active) {
            $this->notify(new ResetPassword($token));
        }
    }

    /**
     * Branches this user may see: every branch for super-admins and HR admins,
     * otherwise the branches assigned to the account.
     *
     * @return list<int>
     */
    public function visibleBranchIds(): array
    {
        return $this->hasAnyRole(['super-admin', 'hr-admin'])
            ? array_map('intval', Branch::query()->pluck('id')->all())
            : array_map('intval', $this->branches()->pluck('branches.id')->all());
    }
}
