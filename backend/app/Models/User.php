<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = ['admin', 'officer', 'staff', 'department'];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'department_id',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    // An account from another department: it books venues and never sees the EMD's own work.
    public function isDepartment(): bool
    {
        return $this->role === 'department';
    }

    // What the app needs to know about the signed-in account, or one in the list.
    public function profile(): array
    {
        return [
            ...$this->only(['id', 'name', 'email', 'role', 'is_active']),
            'department' => $this->department?->only(['id', 'name', 'short_name']),
        ];
    }

    // The demo accounts (@emd.test) have no inbox, and bounced emails can get the sender blocked.
    public function routeNotificationForMail(): ?string
    {
        return str_ends_with(strtolower($this->email), '.test') ? null : $this->email;
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * After a password change: signs the account out on every device,
     * optionally keeping the one in use, and cancels any "Forgot password" link.
     */
    public function signOutEverywhere(mixed $except = null): void
    {
        Password::deleteToken($this);
        $this->tokens()
            ->when($except instanceof PersonalAccessToken, fn ($tokens) => $tokens->whereKeyNot($except->getKey()))
            ->delete();
    }
}
