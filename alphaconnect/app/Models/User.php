<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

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
            'is_super_admin' => 'boolean',
        ];
    }

    public function tenantUsers(): HasMany
    {
        return $this->hasMany(TenantUser::class);
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_users')
            ->withPivot('role', 'status')
            ->withTimestamps();
    }

    /**
     * Dynamically resolve the active tenant ID for the user.
     */
    public function getTenantIdAttribute(): ?int
    {
        $memberships = $this->tenantUsers()
            ->where('status', 'active')
            ->whereHas('tenant', fn ($query) => $query->whereIn('status', ['active', 'trial']))
            ->get();

        $selectedTenantId = session('active_tenant_id');
        if ($selectedTenantId !== null) {
            return $memberships->contains(fn ($membership) => (int) $membership->tenant_id === (int) $selectedTenantId)
                ? (int) $selectedTenantId
                : null;
        }

        return $memberships->count() === 1 ? (int) $memberships->first()->tenant_id : null;
    }

    public function tenant(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_users')
            ->withPivot('role', 'status')
            ->wherePivot('status', 'active');
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }
}
