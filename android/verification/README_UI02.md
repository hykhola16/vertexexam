# UI02 Device QA

This folder contains the approved reference PNG and both UI-01 and UI-02 static regression scripts.

Windows (PowerShell):

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tools\Test_VertexExam_UI02_Debug.ps1 -ProjectPath (Get-Location).Path
```

Run connected device tests when an emulator or phone is available:

```powershell
.\gradlew.bat :app:connectedDebugAndroidTest
```

This is native Compose code; never use the reference screenshot as an app background. Check the approved pixel layout against real device screenshots at identical display size, density and font scale.
