<#[
VertexExam local-first async queue worker (PowerShell 5.1+).
Run from Windows PowerShell after setting up Laravel backend/.env, MySQL and migrations.
Does not call GitHub and does not upload project code.
#>
param(
  [string]$ProjectPath = 'C:\xampp\htdocs\vertexexamai',
  [string]$XamppPhp = 'C:\xampp\php\php.exe'
)
$ErrorActionPreference = 'Stop'
$backend = Join-Path $ProjectPath 'backend'
$artisan = Join-Path $backend 'artisan'
if (-not (Test-Path -LiteralPath $artisan)) { throw "Laravel artisan not found: $artisan" }
if (Test-Path -LiteralPath $XamppPhp) {
  $php = $XamppPhp
} else {
  $resolved = Get-Command php -ErrorAction Stop
  $php = $resolved.Source
}
$envPath = Join-Path $backend '.env'
if (-not (Test-Path -LiteralPath $envPath)) { throw 'Create backend/.env first from backend/.env.example. Never commit this file.' }
$envText = Get-Content -LiteralPath $envPath -Raw
if ($envText -notmatch '(?m)^QUEUE_CONNECTION=(database|redis)\s*$') {
  throw 'Set QUEUE_CONNECTION=database (recommended local) or redis in backend/.env. Sync cannot process 5000-row files safely.'
}
if ($envText -match '(?m)^DB_QUEUE_RETRY_AFTER=(\d+)\s*$' -and [int]$Matches[1] -le 300) {
  throw 'DB_QUEUE_RETRY_AFTER must exceed 300 seconds. Use 420 in backend/.env; then run php artisan config:clear.'
}
Write-Host 'VertexExam Queue Worker — default queue (no GitHub operations)' -ForegroundColor Cyan
Write-Host "Backend: $backend"
Write-Host 'Keep this console open while staging/committing 500–5000 Question batches.' -ForegroundColor Yellow
Push-Location -LiteralPath $backend
try {
  & $php artisan config:clear
  if ($LASTEXITCODE -ne 0) { throw 'Laravel config:clear failed. Check PHP extensions / dependencies.' }
  & $php artisan queue:work --queue=default --timeout=300 --tries=3 --sleep=1
  if ($LASTEXITCODE -ne 0) { throw "Queue worker failed (code $LASTEXITCODE). Check backend/storage/logs." }
} finally { Pop-Location }
