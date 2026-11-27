# Local dev helper for the Teamroster API.
#
#   ./scripts/dev.ps1 serve     # http://0.0.0.0:8080  (Android emulator: http://10.0.2.2:8080)
#   ./scripts/dev.ps1 fresh     # recreate the SQLite DB and seed demo tenants
#   ./scripts/dev.ps1 test      # run the PHPUnit suite
#
# The machine's php.ini does not enable pdo_sqlite, so the extensions are
# loaded per command here instead of changing the global configuration.
# With PostgreSQL (see .env.example) plain `php artisan ...` works as usual.
param([ValidateSet('serve', 'fresh', 'test')][string]$Command = 'serve')

Set-Location (Join-Path $PSScriptRoot '..')
$php = @('-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3')

# Native commands: PHP startup warnings on stderr (e.g. a mismatched Xdebug build)
# must not abort the script, so rely on the exit code instead of 'Stop'.
$ErrorActionPreference = 'Continue'

switch ($Command) {
    'fresh' {
        if (-not (Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite | Out-Null }
        php @php artisan migrate:fresh --seed --force
    }
    'test' { php @php vendor/phpunit/phpunit/phpunit }
    'serve' {
        # PHP's built-in server; public/index.php handles every route.
        php @php -S 0.0.0.0:8080 -t public public/index.php
    }
}
exit $LASTEXITCODE
