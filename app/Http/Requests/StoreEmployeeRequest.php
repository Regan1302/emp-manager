<?php

namespace App\Http\Requests;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Models\Employee;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreEmployeeRequest extends FormRequest
{
    /** Runs before validation, so a read-only member gets 403, not 422. */
    public function authorize(): bool
    {
        return Gate::allows('create', Employee::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'phone' => trim((string) $this->input('phone')) ?: null,
            'job_title' => trim((string) $this->input('job_title')),
        ]);
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required', 'string', 'email', 'max:190',
                // Unique per tenant: the same person may exist in two organisations.
                Rule::unique('employees', 'email')->where('tenant_id', $tenantId),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'department_id' => [
                'required', 'integer',
                Rule::exists('departments', 'id')->where('tenant_id', $tenantId),
            ],
            'job_title' => ['required', 'string', 'max:120'],
            'joined_on' => ['nullable', 'date_format:Y-m-d'],
            'employment_type' => ['required', Rule::enum(EmploymentType::class)],
            'status' => ['required', Rule::enum(EmployeeStatus::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Enter the employee’s full name.',
            'email.required' => 'Enter a work email.',
            'email.email' => 'Enter a valid email, like name@company.com.',
            'email.unique' => 'An employee with this email already exists.',
            'department_id.required' => 'Choose a department.',
            'department_id.exists' => 'Choose a department.',
            'job_title.required' => 'Enter a job title.',
            'joined_on.date_format' => 'Enter a valid joining date.',
        ];
    }
}
