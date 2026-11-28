# Teamroster API

The backend for **Teamroster**, a multi-tenant employee management product. It is a Laravel 13 REST API (PHP 8.3, Sanctum token auth) that serves the Teamroster Flutter mobile app.

> **Frontend and backend are separate projects.** This repository holds **only the API**. The Flutter app (`emp_manager`) has its own repository and talks to this API over HTTP. Neither project contains or builds the other. They share only the HTTP contract described below.

## Current status

| Area | Status |
|---|---|
| Auth: login, logout, `me`, token per device | Done |
| Sign up (creates a new organisation and makes the user its admin) | Done |
| Sign in as guest (private sandbox with sample data, deleted on logout) | Done |
| Multi-tenancy: one database, isolated tenants, per-tenant roles | Done |
| Employees: list (search, filters, sort, pagination, summary, facets), count, next code, create, delete | Done |
| Bulk import from spreadsheet rows (dry-run review, then create) | Done |
| Departments: list | Done (fixed set per tenant; no edit endpoints yet) |
| Edit employee, manage departments, invite users to a tenant | Not started |
| Test suite | 38 tests, 170 assertions, all passing |

## Tech stack

- PHP 8.3, Laravel 13, Laravel Sanctum (bearer tokens)
- SQLite for local development; one shared PostgreSQL database in shared and production environments
- PHPUnit feature tests

## Run it locally (Windows / PowerShell)

```powershell
composer install
copy .env.example .env
php artisan key:generate

./scripts/dev.ps1 fresh   # create the SQLite DB, run migrations, seed demo tenants
./scripts/dev.ps1 serve   # http://0.0.0.0:8080
./scripts/dev.ps1 test    # run the PHPUnit suite
```

`scripts/dev.ps1` loads the `pdo_sqlite` and `sqlite3` PHP extensions per command, because they are not enabled in the machine's global `php.ini`. If you use PostgreSQL (see `.env.example`), plain `php artisan ...` commands work as usual.

### Connecting the mobile app

Point the Flutter app's API base URL at this server:

- Android emulator: `http://10.0.2.2:8080`
- iOS simulator / desktop: `http://127.0.0.1:8080`
- Physical device: `http://<your-machine-LAN-IP>:8080`

### Demo accounts

All demo accounts use the password `admin123`.

| User | Access |
|---|---|
| `admin@company.com` | Admin of **Acme Corp** (default) and **Globex Industries**; can switch tenant |
| `viewer@company.com` | Read-only member of Acme (cannot add, import or delete) |
| `hr@globex.com` | Admin of Globex only |

You can also sign in as a guest, which needs no seeded account.

## API

All endpoints are under `/api` and always return JSON. Authenticated endpoints need `Authorization: Bearer <token>`. Tenant-scoped endpoints also need the `X-Tenant: <tenant code>` header.

| Method | Path | Auth | Notes |
|---|---|---|---|
| POST | `/auth/login` | none | Returns token, user and tenants (with role and permissions). 5 failed attempts per email and IP returns 429 with `Retry-After`. |
| POST | `/auth/register` | none | `name`, `email`, `password` (min 8), `organisation`. Creates the tenant and its standard departments. Limited to 10 per hour per IP. |
| POST | `/auth/guest` | none | Creates a sandbox tenant with sample employees. Limited to 20 per hour per IP. |
| GET | `/auth/me` | token | Current user and tenants. |
| POST | `/auth/logout` | token | Revokes the token. For a guest, deletes the guest and their sandbox. |
| GET | `/departments` | tenant | |
| GET | `/employees` | tenant | `search`, `department_id`, `status[]`, `employment_type[]`, `sort=name\|recent`, `page`, `per_page` (max 50). Also returns `summary` and `facets`. |
| GET | `/employees/count` | tenant | Same filters; returns `{ count }`. |
| GET | `/employees/next-code` | tenant, admin | Preview of the next employee code. |
| POST | `/employees` | tenant, admin | Returns 422 with field errors on invalid input. |
| POST | `/employees/import` | tenant, admin | Up to 500 `rows`. `dry_run=true` only validates; otherwise valid rows are created and invalid rows are skipped and reported. |
| DELETE | `/employees/{id}` | tenant, admin | An employee of another tenant returns 404. |

Authenticated endpoints are limited to 120 requests per minute per user. `GET /up` is the health check.

### Roles and permissions

| Role | Permissions |
|---|---|
| `admin` | `employees.view`, `employees.create`, `employees.import`, `employees.delete` |
| `member` | `employees.view` |

The API returns each tenant's `permissions` list so the app can show or hide actions. The server always enforces the same rules again through `EmployeePolicy`.

## Multi-tenancy

All tenants share one database. Isolation is enforced in layers:

- **Every query is scoped.** Each tenant-owned table has a `tenant_id` column. A global `TenantScope` filters every query by the current tenant. If no tenant is set, the query throws instead of returning every tenant's rows.
- **Every request is checked.** The `ResolveTenant` middleware reads `X-Tenant`, checks that the user belongs to that tenant, and sets `TenantContext`. A missing header returns 400; a tenant the user does not belong to returns 403.
- **Every write is checked.** The `BelongsToTenant` trait sets `tenant_id` on create and refuses writes to another tenant or changes to `tenant_id`.
- **The database enforces it too.** Unique `(tenant_id, email)` and `(tenant_id, code)` indexes, and a composite foreign key `(department_id, tenant_id)`, so an employee can never point at another tenant's department.
- **Employee codes** (for example `EMP-1024`) are sequential per tenant and reserved under a row lock.

## Guest workspaces

`POST /auth/guest` creates a throw-away user who is admin of a private tenant (code `guest-…`) filled with sample data. Logging out deletes the user, their tokens and the tenant. Guests who never log out are removed by the scheduled `guests:prune` command, which runs hourly and deletes guests older than 24 hours. Run it manually with:

```powershell
php artisan guests:prune --hours=24
```

In production, the Laravel scheduler (`php artisan schedule:run` every minute) must be running for this cleanup to happen.

## Project layout

```
app/
  Actions/ImportEmployees.php     row validation and bulk create for imports
  Enums/                          EmployeeStatus, EmploymentType, TenantRole (roles -> permissions)
  Http/Controllers/               Auth, Department, Employee, EmployeeImport
  Http/Middleware/ResolveTenant   X-Tenant header -> TenantContext
  Http/Requests/                  validation and user-facing error messages
  Http/Resources/                 JSON shapes returned to the app
  Models/                         Tenant, User, Department, Employee
  Policies/EmployeePolicy.php     role checks for the current tenant
  Services/                       DemoWorkspace, GuestWorkspace, EmployeeCodeGenerator
  Tenancy/                        TenantContext, TenantScope, BelongsToTenant
database/migrations/              users, tokens, tenancy tables, is_guest flag
database/seeders/DatabaseSeeder   Acme and Globex demo tenants
routes/api.php                    API routes
routes/console.php                guests:prune command and its schedule
scripts/dev.ps1                   local serve / fresh / test helper
tests/Feature/                    auth, register, guest, employees, import, tenant isolation
```

## Tests

```powershell
./scripts/dev.ps1 test
```

The suite covers login and rate limiting, registration, guest create and cleanup, employee listing, filtering, create and delete, import (dry run and real), role permissions, and cross-tenant isolation.
