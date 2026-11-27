<?php

namespace App\Http\Controllers;

use App\Actions\ImportEmployees;
use App\Http\Requests\ImportEmployeesRequest;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class EmployeeImportController extends Controller
{
    /**
     * POST /employees/import
     * dry_run=true  → validate only (the app's Review step)
     * dry_run=false → create valid rows, skip the rest
     */
    public function store(ImportEmployeesRequest $request, ImportEmployees $import): JsonResponse
    {
        Gate::authorize('import', Employee::class);

        $result = $import($request->validated('rows'), $request->boolean('dry_run'));

        return response()->json($result, $request->boolean('dry_run') ? 200 : 201);
    }
}
