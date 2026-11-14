param(
    [string]$ProjectPath = (Split-Path -Parent $PSScriptRoot),
    [string]$DebugApiBaseUrl = ""
)
$ErrorActionPreference = "Stop"
$root = (Resolve-Path -LiteralPath $ProjectPath).Path
if (-not (Test-Path "$root\app\build.gradle.kts")) { throw "Invalid Android project: $root" }
$results = Join-Path $root "ui02-qa"
New-Item -ItemType Directory -Path $results -Force | Out-Null
Write-Host "Android project: $root"
Write-Host "QA output: $results"
$python = Get-Command python -ErrorAction SilentlyContinue
if ($python) {
    & python "$root\verification\test_ui01_auth_wiring.py" 2>&1 | Tee-Object (Join-Path $results "ui01-wiring.txt")
    if ($LASTEXITCODE -ne 0) { throw "UI-01 wiring regression failed" }
    & python "$root\verification\test_ui02_home_wiring.py" 2>&1 | Tee-Object (Join-Path $results "ui02-wiring.txt")
    if ($LASTEXITCODE -ne 0) { throw "UI-02 wiring regression failed" }
} else { Write-Warning "Python missing: skip static wiring tests" }
$arguments = @(':app:assembleDebug', ':app:testDebugUnitTest', '--stacktrace', '--warning-mode=all')
if ($DebugApiBaseUrl -ne '') {
    if ($DebugApiBaseUrl -notmatch '^https?://.+/$') { throw 'DebugApiBaseUrl requires http(s) and trailing /' }
    $arguments += "-PvertexDebugApiBaseUrl=$DebugApiBaseUrl"
}
Push-Location $root
try {
    & ".\gradlew.bat" @arguments 2>&1 | Tee-Object (Join-Path $results "android-debug-build.log")
    $exit = $LASTEXITCODE
} finally { Pop-Location }
if ($exit -ne 0) { throw "Gradle build/test failed; inspect $results\android-debug-build.log" }
$apk = Join-Path $root "app\build\outputs\apk\debug\app-debug.apk"
if (-not (Test-Path $apk)) { throw "BUILD SUCCESS but APK not found: $apk" }
Write-Host "DEBUG APK: $apk"
Write-Host "Next: run connectedDebugAndroidTest with emulator/device and take screenshots."
