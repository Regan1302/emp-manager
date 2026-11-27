<?php

namespace App\Actions;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Models\Department;
use App\Models\Employee;
use App\Services\EmployeeCodeGenerator;
use Illuminate\Support\Facades\DB;

/**
 * Validates spreadsheet rows for the current tenant and (unless dry run)
 * creates the valid ones in one transaction. Invalid rows are skipped and
 * reported per row, matching the "Review" step in the app.
 */
class ImportEmployees
{
    public function __construct(private readonly EmployeeCodeGenerator $codes) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{ready: int, skipped: int, created: int, rows: list<array{row: int, errors: list<string>}>}
     */
    public function __invoke(array $rows, bool $dryRun): array
    {
        $departments = Department::query()->pluck('id', 'name')
            ->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id]);

        $emails = collect($rows)->map(fn ($r) => mb_strtolower(trim((string) ($r['email'] ?? ''))))->filter()->unique();
        $existing = Employee::query()->whereIn('email', $emails)->pluck('email')->flip();

        $seen = [];
        $report = [];
        $valid = [];

        foreach ($rows as $i => $raw) {
            $rowNumber = (int) ($raw['row'] ?? $i + 2);
            [$data, $errors] = $this->validateRow($raw, $departments->all(), $existing->all(), $seen);
            $report[] = ['row' => $rowNumber, 'errors' => $errors];

            if (! $errors) {
                $valid[] = $data;
            }
        }

        $created = 0;

        if (! $dryRun && $valid) {
            DB::transaction(function () use ($valid, &$created) {
                $codes = $this->codes->reserve(count($valid));

                foreach ($valid as $i => $data) {
                    Employee::create($data + ['code' => $codes[$i]]);
                    $created++;
                }
            });
        }

        return [
            'ready' => count($valid),
            'skipped' => count($rows) - count($valid),
            'created' => $created,
            'rows' => $report,
        ];
    }

    /**
     * @param  array<string, int>  $departments  lower(name) => id
     * @param  array<string, int>  $existing  emails already in this tenant
     * @param  array<string, true>  $seen  emails seen earlier in this file
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function validateRow(array $raw, array $departments, array $existing, array &$seen): array
    {
        $str = fn (string $key) => trim((string) ($raw[$key] ?? ''));
        $errors = [];

        $name = $str('name');
        $email = mb_strtolower($str('email'));
        $deptName = $str('department');
        $jobTitle = $str('job_title');
        $joined = $str('joined_on');

        if ($name === '') {
            $errors[] = 'Full name is missing';
        } elseif (mb_strlen($name) > 120) {
            $errors[] = 'Full name is too long';
        }

        if ($email === '') {
            $errors[] = 'Work email is missing';
        } elseif (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            $errors[] = 'Work email isn’t valid';
        } elseif (isset($existing[$email])) {
            $errors[] = 'An employee with this email already exists';
        } elseif (isset($seen[$email])) {
            $errors[] = 'Email appears twice in this file';
        }
        if ($email !== '') {
            $seen[$email] = true;
        }

        $departmentId = $departments[mb_strtolower($deptName)] ?? null;
        if ($deptName === '') {
            $errors[] = 'Department is missing';
        } elseif (! $departmentId) {
            $errors[] = "Unknown department “{$deptName}”";
        }

        if ($jobTitle === '') {
            $errors[] = 'Job title is missing';
        } elseif (mb_strlen($jobTitle) > 120) {
            $errors[] = 'Job title is too long';
        }

        $joinedOn = null;
        if ($joined !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $joined);
            if (! $date || $date->format('Y-m-d') !== $joined) {
                $errors[] = 'Joining date isn’t a valid date';
            } else {
                $joinedOn = $joined;
            }
        }

        $phone = mb_substr($str('phone'), 0, 30);

        return [[
            'name' => $name,
            'email' => $email,
            'phone' => $phone === '' ? null : $phone,
            'department_id' => $departmentId,
            'job_title' => $jobTitle,
            'joined_on' => $joinedOn ?? now()->toDateString(),
            'employment_type' => EmploymentType::fromLoose($str('employment_type')) ?? EmploymentType::FullTime,
            'status' => EmployeeStatus::fromLoose($str('status')) ?? EmployeeStatus::Active,
        ], $errors];
    }
}
