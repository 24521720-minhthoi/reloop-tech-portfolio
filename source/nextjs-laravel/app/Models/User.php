<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasUuids;

    protected $table = 'users';
    protected $primaryKey = 'user_id';
    protected $keyType = 'string';
    public $incrementing = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'full_name',
        'email',
        'password_hash',
        'phone',
        'status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password_hash',
        'remember_token',
    ];

    /**
     * Get the password attribute name for authentication.
     */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\ResetAccountPassword($token));
    }

    /**
     * Roles assigned to the user.
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles', 'user_id', 'role_id')->withTimestamps();
    }

    /**
     * Direct user roles pivot records.
     */
    public function userRoles(): HasMany
    {
        return $this->hasMany(UserRole::class, 'user_id', 'user_id');
    }

    /**
     * Check if user possesses given role(s).
     */
    public function hasRole(string|array $roles): bool
    {
        $roleList = (array) $roles;
        return $this->roles->pluck('role_code')->intersect($roleList)->isNotEmpty();
    }

    /**
     * Trade-in requests created by the user.
     */
    public function tradeInRequests(): HasMany
    {
        return $this->hasMany(TradeInRequest::class, 'user_id', 'user_id');
    }

    /**
     * Inspections performed if user is an inspector.
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class, 'inspector_id', 'user_id');
    }

    /**
     * User's shopping cart.
     */
    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class, 'user_id', 'user_id');
    }

    /**
     * User's purchase orders.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'buyer_id', 'user_id');
    }

    /**
     * User's listing reservations.
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'buyer_id', 'user_id');
    }
}
