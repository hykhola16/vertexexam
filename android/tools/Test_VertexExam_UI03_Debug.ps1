param(
    [string]$ProjectPath = (Split-Path -Parent $PSScriptRoot),
    [string]$DebugApiBaseUrl = "",
    [switch]$ConnectedDevice
)
$ErrorActionPreference = "Stop"
$root = (Resolve-Path -LiteralPath $ProjectPath).Path
if (-not (Test-Path -LiteralPath "$root\app\build.gradle.kts")) { throw "Android source folder not found: $root" }
$logDir = Join-Path $root 'ui03-qa'
New-Item -ItemType Directory -Path $logDir -Force | Out-Null
Write-Host "UI03 QA: $root"
$python = Get-Command python -ErrorAction SilentlyContinue
if (-not $python) { throw 'Python is required for UI01/UI02/UI03 source wiring checks.' }
foreach ($test in @('test_ui01_auth_wiring.py', 'test_ui02_home_wiring.py', 'test_ui03_exam_wiring.py')) {
    & python (Join-Path $root "verification\$test") 2>&1 | Tee-Object -FilePath (Join-Path $logDir ($test + '.log'))
    if ($LASTEXITCODE -ne 0) { throw "Source regression failed: $test" }
}
$arguments = @(':app:assembleDebug', ':app:testDebugUnitTest', '--stacktrace', '--warning-mode=all')
if ($DebugApiBaseUrl -ne '') {
    if ($DebugApiBaseUrl -notmatch '^https?://.+/$') { throw 'DebugApiBaseUrl needs an HTTP(S) base URL ending in /' }
    $arguments += "-PvertexDebugApiBaseUrl=$DebugApiBaseUrl"
}
Push-Location $root
try {
    & '.\gradlew.bat' @arguments 2>&1 | Tee-Object -FilePath (Join-Path $logDir 'ui03-debug-build.log')
    if ($LASTEXITCODE -ne 0) { throw "Gradle build failed: $logDir\ui03-debug-build.log" }
    $apk = Join-Path $root 'app\build\outputs\apk\debug\app-debug.apk'
    if (-not (Test-Path -LiteralPath $apk)) { throw "APK missing after build: $apk" }
    Write-Host "DEBUG APK: $apk"
    if ($ConnectedDevice) {
        & '.\gradlew.bat' ':app:connectedDebugAndroidTest' '--stacktrace' 2>&1 |
            Tee-Object -FilePath (Join-Path $logDir 'ui03-device-tests.log')
        if ($LASTEXITCODE -ne 0) { throw 'Connected Android tests failed' }
    }
} finally { Pop-Location }
Write-Host 'UI03 QA completed. Compare actual screenshots with verification\reference\UI03_Approved_*.png.'
