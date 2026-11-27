<?php

namespace App\Http\Resources;

use App\Enums\TenantRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A tenant as seen by a member (includes their role there). */
class TenantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $role = TenantRole::tryFrom($this->pivot?->role ?? '') ?? TenantRole::Member;

        return [
            'code' => $this->code,
            'name' => $this->name,
            'brand_color' => $this->brand_color,
            'role' => $role->value,
            'permissions' => $role->permissions(),
            'is_default' => (bool) ($this->pivot?->is_default ?? false),
        ];
    }
}
