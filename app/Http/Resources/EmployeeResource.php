<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'job_title' => $this->job_title,
            'department' => [
                'id' => $this->department_id,
                'name' => $this->whenLoaded('department', fn () => $this->department->name),
            ],
            'status' => $this->status->value,
            'employment_type' => $this->employment_type->value,
            'joined_on' => $this->joined_on?->format('Y-m-d'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
