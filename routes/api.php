<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeImportController;
use Illuminate\Support\Facades\Route;

/*
| Public
*/
Route::post('auth/login', [AuthController::class, 'login']);
Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('auth/guest', [AuthController::class, 'guest'])->middleware('throttle:guest');

/*
| Authenticated, not tied to a tenant
*/
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    /*
    | Tenant-scoped: requires the X-Tenant header and membership of that tenant.
    */
    Route::middleware('tenant')->group(function () {
        Route::get('departments', [DepartmentController::class, 'index']);

        Route::get('employees', [EmployeeController::class, 'index']);
        Route::get('employees/count', [EmployeeController::class, 'count']);
        Route::get('employees/next-code', [EmployeeController::class, 'nextCode']);
        Route::post('employees', [EmployeeController::class, 'store']);
        Route::post('employees/import', [EmployeeImportController::class, 'store']);
        Route::delete('employees/{employee}', [EmployeeController::class, 'destroy'])->whereNumber('employee');
    });
});
