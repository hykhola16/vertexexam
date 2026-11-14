[CmdletBinding()]
param(
  [string]$ProjectPath = (Split-Path -Parent $PSScriptRoot),
  [string]$DebugApiBaseUrl = "",
  [switch]$ConnectedDevice,
  [switch]$CaptureScreens
)
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path -LiteralPath $ProjectPath).Path
if (-not (Test-Path (Join-Path $root 'app\build.gradle.kts'))) { throw "Android root not found: $root" }
$qa = Join-Path $root 'ui06-qa'
New-Item -ItemType Directory -Path $qa -Force | Out-Null
$checks = @('test_ui01_auth_wiring.py','test_ui02_home_wiring.py',
            'test_ui03_exam_wiring.py','test_ui04_premium_wiring.py',
            'test_ui05_account_wiring.py','test_ui06_final_source.py')
$log = Join-Path $qa 'source-checks.log'
$ok = $true
foreach ($test in $checks) {
  Write-Host "Source test: $test"
  & python (Join-Path $root "verification\$test") 2>&1 | Tee-Object -FilePath $log -Append
  if ($LASTEXITCODE -ne 0) { $ok = $false; break }
}
if (-not $ok) { throw "UI-06 source gate failed: $log" }

$buildArgs = @(':app:assembleDebug',':app:testDebugUnitTest',
                '--stacktrace','--warning-mode=all',
                '-PvertexSduiRemoteHome=false','-PvertexSduiScreenShells=false')
if ($DebugApiBaseUrl -ne '') {
  if ($DebugApiBaseUrl -notmatch '^https?://[^\s]+/$') {throw 'DebugApiBaseUrl must be a URL ending with /'}
  $buildArgs += "-PvertexDebugApiBaseUrl=$DebugApiBaseUrl"
}
Push-Location $root
try {
  Write-Host 'Running REAL Gradle debug build + unit tests'
  & '.\gradlew.bat' @buildArgs 2>&1 | Tee-Object -FilePath (Join-Path $qa 'gradle-debug.log')
  if ($LASTEXITCODE -ne 0) {throw "Android compile/test failed; see $qa\gradle-debug.log"}
  $apk = Join-Path $root 'app\build\outputs\apk\debug\app-debug.apk'
  if (-not (Test-Path $apk)) {throw 'Gradle reported success but APK not found'}
  Write-Host "APK ready: $apk"

  if ($ConnectedDevice -or $CaptureScreens) {
    $adbCmd = Get-Command adb -ErrorAction SilentlyContinue
    if ($adbCmd) {$adb = $adbCmd.Source}
    elseif ($env:ANDROID_HOME -and (Test-Path "$env:ANDROID_HOME\platform-tools\adb.exe")) {
      $adb = "$env:ANDROID_HOME\platform-tools\adb.exe"
    } else {throw 'adb not found; add Android SDK platform-tools to PATH'}
    & $adb devices
    if ($LASTEXITCODE -ne 0) {throw 'adb devices failed'}
    & $adb install -r $apk
    if ($LASTEXITCODE -ne 0) {throw 'adb install failed'}
    Write-Host 'APK installed on connected test device.'
  }

  if ($CaptureScreens) {
    $captures = Join-Path $qa 'captures'
    New-Item -ItemType Directory -Force -Path $captures | Out-Null
    $routes = @('WELCOME','LOGIN','REGISTER','OTP','FORGOT',
                'HOME','CENTER','MOCKS','INSTRUCTIONS','PLAYER','RESULT','REVIEW',
                'LEADERBOARD','HISTORY','WEAKNESS','CONCEPT','PRACTICE',
                'RECOVERY','REVISION','ANALYTICS','PROFILE','EDIT_PROFILE',
                'PLANS','NOTIFICATIONS','SETTINGS','ADDRESS','ADDRESS_CHANGE','BOOKMARKS')
    foreach ($route in $routes) {
      $answer = Read-Host "Open $route screen MANUALLY on phone, then enter C to capture or S to skip"
      if ($answer -notmatch '^[Cc]') {continue}
      & $adb shell screencap -p /sdcard/Download/vertex_ui06_capture.png
      if ($LASTEXITCODE -ne 0) {throw "Screenshot failed: $route"}
      & $adb pull /sdcard/Download/vertex_ui06_capture.png (Join-Path $captures "$route.png") | Out-Null
      if ($LASTEXITCODE -ne 0) {throw "Screenshot pull failed: $route"}
    }
    & python (Join-Path $root 'verification\compare_ui06_screens.py') `
       --captures $captures --out (Join-Path $qa 'visual')
    if ($LASTEXITCODE -ne 0) {throw 'Screenshot comparison failed; install Python Pillow'}
    Write-Host "Review side-by-side images at: $qa\visual"
  }
} finally {Pop-Location}
Write-Host 'UI-06 source / build procedure finished. Visual approval requires manual review of real device captures.'
