# VertexExam SDUI-07 staging-only verification. NEVER deploys or migrates production.
# Usage (PowerShell):
# powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tools\Run_VertexExam_SDUI07_Staging_QA.ps1 -ProjectPath C:\staging\vertexexam
# Optional Android build requires an explicit HTTPS STAGING endpoint:
#   -StagingApiBaseUrl https://staging.example.com/api/v1/ -BuildAndroid
[CmdletBinding()]
param(
  [Parameter(Mandatory=$true)][string]$ProjectPath,
  [string]$StagingApiBaseUrl = '',
  [switch]$BuildAndroid
)
$ErrorActionPreference = 'Stop'
$ProjectRoot = (Resolve-Path -LiteralPath $ProjectPath).Path
$BackendRoot = Join-Path $ProjectRoot 'backend'
$AndroidRoot = Join-Path $ProjectRoot 'android'
$Output = Join-Path $ProjectRoot 'staging-qa'
New-Item -ItemType Directory -Force -Path $Output | Out-Null
$results = [ordered]@{}
function Add-Result([string]$Name,[string]$State,[string]$Details) {
  $script:results[$Name] = [ordered]@{status=$State;details=$Details}
  Write-Host "$Name : $State - $Details"
}
function Run-Check([string]$Name,[string]$Executable,[string[]]$Arguments,[string]$Directory) {
  Push-Location $Directory
  try {
    $logPath=Join-Path $Output ($Name + '.log')
    & $Executable @Arguments *> $logPath
    $code=$LASTEXITCODE
    if($code -eq 0){ Add-Result $Name 'PASS' $logPath }
    else { Add-Result $Name 'FAIL' "Exit $code; see $logPath" }
  } catch {
    Add-Result $Name 'BLOCKED' $_.Exception.Message
  } finally { Pop-Location }
}
if (-not (Test-Path (Join-Path $BackendRoot 'artisan'))) { throw 'Not a VertexExam project: backend/artisan not found' }
if (-not (Test-Path (Join-Path $AndroidRoot 'gradlew.bat'))) { throw 'Android Gradle wrapper not found' }
if (Get-Command php -ErrorAction SilentlyContinue) {
  Run-Check 'php_vdae07_contract' 'php' @('tests/vdae07_recovery_contract_smoke.php') $BackendRoot
  Run-Check 'php_vdae06_contract' 'php' @('tests/vdae06_presentation_contract_smoke.php') $BackendRoot
  if (Test-Path (Join-Path $BackendRoot 'vendor/autoload.php')) {
    Run-Check 'laravel_migration_status' 'php' @('artisan','migrate:status','--no-ansi') $BackendRoot
    Run-Check 'laravel_dynamic_app_tests' 'php' @('artisan','test','--filter=DynamicApp','--no-ansi') $BackendRoot
  } else {
    Add-Result 'laravel_integration' 'BLOCKED' 'Composer vendor/autoload.php missing. Install locked dependencies in staging first.'
  }
} else { Add-Result 'php' 'BLOCKED' 'PHP executable not available in PATH' }
if ($BuildAndroid) {
  if ($StagingApiBaseUrl -notmatch '^https://[^/]+/.*/$' -or $StagingApiBaseUrl -match 'vertexexam\.in') {
    Add-Result 'android_compile' 'BLOCKED' 'Provide an explicit non-production HTTPS API URL ending in /'
  } else {
    $args=@(':app:assembleDebug', ':core:sdui:testDebugUnitTest','--no-daemon',
      '-PvertexSduiRemoteHome=true','-PvertexSduiScreenShells=true',
      "-PvertexApiBaseUrl=$StagingApiBaseUrl")
    Run-Check 'android_compile' (Join-Path $AndroidRoot 'gradlew.bat') $args $AndroidRoot
  }
} else { Add-Result 'android_compile' 'NOT_RUN' 'Pass -BuildAndroid and a staging API URL to test the Android build' }
Add-Result 'physical_device_qa' 'MANUAL' 'Run 28-screen, offline/rollback, TalkBack, Mock/OTP/Billing test plans on a physical device'
$reportPath=Join-Path $Output 'VDAE_SDUI07_STAGING_RESULTS.json'
$results | ConvertTo-Json -Depth 8 | Set-Content -Encoding UTF8 -Path $reportPath
Write-Host "Results: $reportPath"
if (@($results.Values | Where-Object { $_.status -in @('FAIL','BLOCKED') }).Count -gt 0) { exit 1 }
