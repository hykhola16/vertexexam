$ErrorActionPreference = 'Stop'
$Root = Split-Path -Parent $PSScriptRoot
python "$Root\scripts\verify_part1.py"
if ($LASTEXITCODE -ne 0) { throw 'Part 01 verification failed' }
python "$Root\scripts\verify_part2.py"
if ($LASTEXITCODE -ne 0) { throw 'Part 02 verification failed' }
python -m unittest discover -s "$Root\tests" -v
if ($LASTEXITCODE -ne 0) { throw 'Python tests failed' }
php "$Root\backend\tests\contract_smoke.php"
if ($LASTEXITCODE -ne 0) { throw 'OTP domain checks failed' }
if ((Get-Command composer -ErrorAction SilentlyContinue) -and (Test-Path "$Root\backend\vendor\autoload.php")) {
    Push-Location "$Root\backend"
    try { php vendor/bin/phpunit --configuration phpunit.xml; if ($LASTEXITCODE -ne 0) { throw 'Laravel feature tests failed' } }
    finally { Pop-Location }
} else { Write-Warning 'Laravel feature tests SKIPPED: vendor/Composer missing.' }
