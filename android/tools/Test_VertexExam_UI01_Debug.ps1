param(
  [string]$ProjectPath = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path,
  [string]$DebugApiUrl = '',
  [switch]$RunDeviceTests
)
$ErrorActionPreference = 'Stop'
$gradlew = Join-Path $ProjectPath 'gradlew.bat'
if (-not (Test-Path $gradlew)) { throw "gradlew.bat missing: $gradlew" }
$reports = Join-Path $ProjectPath 'verification\ui01_results'
New-Item -ItemType Directory -Force -Path $reports | Out-Null
$python = Get-Command python -ErrorAction SilentlyContinue
if ($python) {
  & python (Join-Path $ProjectPath 'verification\test_ui01_auth_wiring.py') |
    Tee-Object -FilePath (Join-Path $reports 'wiring-check.txt')
  if ($LASTEXITCODE -ne 0) { throw 'UI01 wiring check FAILED. Debug build cancelled.' }
} else { Write-Warning 'Python missing; static wiring check skipped.' }
$tasks = @(':app:assembleDebug', ':app:testDebugUnitTest', '--stacktrace', '--warning-mode=all')
if ($DebugApiUrl) {
  if ($DebugApiUrl -notmatch '^https?://.+/$') { throw 'DebugApiUrl must be an HTTP(S) URL ending in /' }
  $tasks += "-PvertexDebugApiBaseUrl=$DebugApiUrl"
}
Push-Location $ProjectPath
try {
  & $gradlew @tasks 2>&1 | Tee-Object -FilePath (Join-Path $reports 'debug-build.txt')
  if ($LASTEXITCODE -ne 0) { throw 'Gradle Debug Build/Unit Tests FAILED. Check verification\ui01_results\debug-build.txt' }
  Write-Host 'UI-01 DEBUG BUILD SUCCESSFUL' -ForegroundColor Green
  Write-Host (Join-Path $ProjectPath 'app\build\outputs\apk\debug\app-debug.apk')
  if ($RunDeviceTests) {
    & $gradlew ':app:connectedDebugAndroidTest' '--stacktrace' 2>&1 |
      Tee-Object -FilePath (Join-Path $reports 'device-tests.txt')
    if ($LASTEXITCODE -ne 0) { throw 'Connected device tests failed' }
  }
} finally { Pop-Location }
