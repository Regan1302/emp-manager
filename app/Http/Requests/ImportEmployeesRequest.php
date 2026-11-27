<?php

namespace App\Http\Requests;

use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The app parses the spreadsheet on the device and posts normalised rows.
 * Each row is validated again on the server (see ImportEmployees).
 */
class ImportEmployeesRequest extends FormRequest
{
    public const MAX_ROWS = 500;

    /** Runs before validation, so a read-only member gets 403, not 422. */
    public function authorize(): bool
    {
        return Gate::allows('import', Employee::class);
    }

    public function rules(): array
    {
        return [
            'dry_run' => ['sometimes', 'boolean'],
            'rows' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
            'rows.*' => ['array'],
            'rows.*.row' => ['nullable', 'integer'],
            'rows.*.name' => ['nullable', 'string', 'max:500'],
            'rows.*.email' => ['nullable', 'string', 'max:500'],
            'rows.*.phone' => ['nullable', 'string', 'max:500'],
            'rows.*.department' => ['nullable', 'string', 'max:500'],
            'rows.*.job_title' => ['nullable', 'string', 'max:500'],
            'rows.*.joined_on' => ['nullable', 'string', 'max:50'],
            'rows.*.employment_type' => ['nullable', 'string', 'max:50'],
            'rows.*.status' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'rows.required' => 'No rows found. The first row must hold column headers.',
            'rows.min' => 'No rows found. The first row must hold column headers.',
            'rows.max' => 'This file has more than '.self::MAX_ROWS.' rows. Split it into smaller files.',
        ];
    }
}
