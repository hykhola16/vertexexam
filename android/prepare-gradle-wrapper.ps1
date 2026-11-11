$ErrorActionPreference = "Stop"
Set-Location $PSScriptRoot
if (-not (Get-Command gradle -ErrorAction SilentlyContinue)) {
    throw "Gradle 8.13 is required to generate the official wrapper. Install it or use Android Studio."
}
gradle wrapper --gradle-version 8.13 --distribution-type bin
if ($LASTEXITCODE -ne 0 -or -not (Test-Path "gradle/wrapper/gradle-wrapper.jar")) {
    throw "Official Gradle wrapper generation failed."
}
Write-Output "Official wrapper generated: .\gradlew.bat :app:assembleDebug"
