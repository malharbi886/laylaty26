# Windows PowerShell — run only in a NEW empty local workspace.
# Requires PHP >= 8.3, Composer 2, Node.js >= 20, MySQL.
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
Set-Location $root
if (Test-Path 'runtime') { throw 'runtime exists. Refusing to overwrite files. Use a new working copy.' }
New-Item -ItemType Directory 'runtime' | Out-Null
composer create-project 'laravel/laravel:^13.0' 'runtime/backend' --no-interaction --no-scripts
if ($LASTEXITCODE -ne 0) { throw 'Laravel creation failed.' }
Set-Location 'runtime/backend'
composer require laravel/sanctum --no-interaction --no-scripts
if ($LASTEXITCODE -ne 0) { throw 'Sanctum package installation failed.' }
Copy-Item (Join-Path $root 'api-overlay/*') -Destination (Get-Location) -Recurse -Force
Copy-Item (Join-Path $root 'backend.env.example') -Destination '.env' -Force
composer dump-autoload --no-interaction
if ($LASTEXITCODE -ne 0) { throw 'Composer autoload generation failed.' }
Write-Host 'Source overlay installed; .env copied. Configure MySQL credentials before migrations.'
Write-Host 'Next: php artisan key:generate'
Write-Host 'Next: php artisan migrate (TEST DATABASE ONLY, after review)'
Write-Host 'Next: php artisan db:seed --class=FoundationSeeder'
Write-Host 'Next: php artisan serve --host=127.0.0.1'
Write-Host 'Frontend: cd frontend; npm install; npm run dev'
