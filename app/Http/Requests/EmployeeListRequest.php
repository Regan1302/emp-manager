<?php

namespace App\Http\Requests;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Models\Department;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shared filters for GET /employees and GET /employees/count. */
class EmployeeListRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'array'],
            'status.*' => [Rule::enum(EmployeeStatus::class)],
            'employment_type' => ['nullable', 'array'],
            'employment_type.*' => [Rule::enum(EmploymentType::class)],
            'sort' => ['nullable', Rule::in(['name', 'recent'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    /** Applies the filters to an (already tenant-scoped) employee query. */
    public function applyFilters(Builder $query): Builder
    {
        $search = mb_strtolower(trim((string) $this->validated('search')));

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $q) use ($like) {
                foreach (['employees.name', 'employees.job_title', 'employees.code', 'employees.email'] as $col) {
                    $q->orWhereRaw("lower($col) like ? escape '\\'", [$like]);
                }
                $q->orWhereIn('employees.department_id', Department::query()
                    ->whereRaw("lower(name) like ? escape '\\'", [$like])
                    ->select('id'));
            });
        }

        if ($departmentId = $this->validated('department_id')) {
            $query->where('employees.department_id', $departmentId);
        }

        if ($statuses = $this->validated('status')) {
            $query->whereIn('employees.status', $statuses);
        }

        if ($types = $this->validated('employment_type')) {
            $query->whereIn('employees.employment_type', $types);
        }

        return $query;
    }

    public function sortMode(): string
    {
        return $this->validated('sort') ?? 'name';
    }
}
