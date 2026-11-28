<?php

namespace App\Models;

use App\Enums\TenantRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Users are global (one login), and join tenants through `tenant_user`
 * with a role per tenant.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_guest' => 'boolean',
        ];
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class)->withPivot(['role', 'is_default'])->withTimestamps();
    }

    public function roleIn(Tenant $tenant): ?TenantRole
    {
        $membership = $this->tenants()->whereKey($tenant->getKey())->first();

        return $membership ? TenantRole::tryFrom($membership->pivot->role) : null;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];

        return strtoupper(implode('', array_map(
            fn ($p) => mb_substr($p, 0, 1),
            array_slice(array_filter($parts), 0, 2),
        )));
    }
}
