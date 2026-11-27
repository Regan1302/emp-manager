<?php

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = ['code', 'name', 'brand_color', 'next_employee_number'];

    protected function casts(): array
    {
        return ['next_employee_number' => 'integer'];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['role', 'is_default'])->withTimestamps();
    }

    /** Unscoped on purpose: only used in seeders/admin code that already knows the tenant. */
    public function departments(): HasMany
    {
        return $this->hasMany(Department::class)->withoutGlobalScopes();
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class)->withoutGlobalScopes();
    }
}
