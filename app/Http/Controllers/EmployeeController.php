<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Http\Requests\EmployeeListRequest;
use App\Http\Requests\StoreEmployeeRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Services\EmployeeCodeGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class EmployeeController extends Controller
{
    public function __construct(private readonly EmployeeCodeGenerator $codes) {}

    /** Paginated, filtered list plus tenant-wide summary and facet counts. */
    public function index(EmployeeListRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Employee::class);

        $query = $request->applyFilters(Employee::query()->with('department'));

        $request->sortMode() === 'recent'
            ? $query->orderByDesc('employees.id')
            : $query->orderBy('employees.name')->orderBy('employees.id');

        $page = $query->paginate($request->validated('per_page') ?? 30)->withQueryString();

        return EmployeeResource::collection($page)->additional([
            'summary' => [
                'headcount' => Employee::query()->count(),
                'active' => Employee::query()->where('status', EmployeeStatus::Active)->count(),
            ],
            'facets' => [
                'status' => $this->countsBy('status'),
                'employment_type' => $this->countsBy('employment_type'),
            ],
        ]);
    }

    /** Count only — used by the filter sheet's "Show N results" button. */
    public function count(EmployeeListRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Employee::class);

        return response()->json(['count' => $request->applyFilters(Employee::query())->count()]);
    }

    public function nextCode(): JsonResponse
    {
        Gate::authorize('create', Employee::class);

        return response()->json(['code' => $this->codes->peek()]);
    }

    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        Gate::authorize('create', Employee::class);

        $employee = DB::transaction(function () use ($request) {
            $data = $request->validated();
            $data['joined_on'] ??= now()->toDateString();
            $data['code'] = $this->codes->reserve()[0];

            return Employee::create($data);
        });

        return (new EmployeeResource($employee->load('department')))->response()->setStatusCode(201);
    }

    /** The id is looked up through the tenant scope, so another tenant's employee is a 404. */
    public function destroy(int $employee): Response
    {
        Gate::authorize('delete', Employee::class);

        Employee::query()->findOrFail($employee)->delete();

        return response()->noContent();
    }

    /** @return array<string, int> */
    private function countsBy(string $column): array
    {
        return Employee::query()
            ->select($column, DB::raw('count(*) as aggregate'))
            ->groupBy($column)
            ->pluck('aggregate', $column)
            ->mapWithKeys(fn ($count, $key) => [($key instanceof \BackedEnum ? $key->value : $key) => (int) $count])
            ->all();
    }
}
