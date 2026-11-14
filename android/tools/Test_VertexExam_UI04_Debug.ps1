param(
    [string]$ProjectPath = (Split-Path -Parent $PSScriptRoot),
    [string]$DebugApiBaseUrl = "",
    [switch]$ConnectedDevice
)
$ErrorActionPreference = "Stop"
$root = (Resolve-Path -LiteralPath $ProjectPath).Path
if (-not (Test-Path -LiteralPath (Join-Path $root 'app\build.gradle.kts'))) {
    throw "Android source folder not found: $root"
}
$logDir = Join-Path $root 'ui04-qa'
New-Item -ItemType Directory -Force -Path $logDir | Out-Null
$tests = @('test_ui01_auth_wiring.py','test_ui02_home_wiring.py',
           'test_ui03_exam_wiring.py','test_ui04_premium_wiring.py')
foreach ($file in $tests) {
    $testPath = Join-Path $root "verification\$file"
    & python $testPath 2>&1 | Tee-Object -FilePath (Join-Path $logDir "$file.log")
    if ($LASTEXITCODE -ne 0) { throw "Source verification failed: $file" }
}
$gradleArgs = @(':app:assembleDebug', ':app:testDebugUnitTest',
                '--stacktrace','--warning-mode=all')
if ($DebugApiBaseUrl -ne '') {
    if ($DebugApiBaseUrl -notmatch '^https?://.+/$') {
        throw 'DebugApiBaseUrl needs an HTTP(S) URL ending with /'
    }
    $gradleArgs += "-PvertexDebugApiBaseUrl=$DebugApiBaseUrl"
}
Push-Location $root
try {
    & '.\gradlew.bat' @gradleArgs 2>&1 |
        Tee-Object -FilePath (Join-Path $logDir 'ui04-debug-build.log')
    if ($LASTEXITCODE -ne 0) { throw "Gradle failed: $logDir\ui04-debug-build.log" }
    $apk=Join-Path $root 'app\build\outputs\apk\debug\app-debug.apk'
    if (-not (Test-Path -LiteralPath $apk)) { throw "Debug APK missing: $apk" }
    Write-Host "Debug APK: $apk"
    if ($ConnectedDevice) {
        & '.\gradlew.bat' ':app:connectedDebugAndroidTest' '--stacktrace' 2>&1 |
            Tee-Object -FilePath (Join-Path $logDir 'ui04-device-tests.log')
        if ($LASTEXITCODE -ne 0) { throw 'Connected Android tests failed' }
    }
} finally { Pop-Location }
Write-Host 'UI04 QA complete. Capture all seven actual phone screenshots for visual comparison.'
