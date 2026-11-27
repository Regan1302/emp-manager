<?php

namespace Database\Factories;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Use ->for($department) or ->forDepartment($department) so tenant_id and
 * department_id always match (the composite FK enforces it).
 *
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    private static int $sequence = 5000;

    public function definition(): array
    {
        return [
            'code' => 'EMP-'.(++self::$sequence),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'job_title' => fake()->jobTitle(),
            'status' => EmployeeStatus::Active,
            'employment_type' => EmploymentType::FullTime,
            'joined_on' => fake()->dateTimeBetween('-8 years')->format('Y-m-d'),
        ];
    }

    public function forDepartment(Department $department): static
    {
        return $this->state([
            'tenant_id' => $department->tenant_id,
            'department_id' => $department->id,
        ]);
    }
}
