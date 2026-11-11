# Parts 01–04 retest: Windows and Linux

## 1. Requirements
- PHP 8.3+ with extensions mbstring, fileinfo, curl, openssl, PDO-MySQL or PDO-SQLite, xml/dom and Composer 2.
- MySQL 8.0+/8.4 (production MySQL migrations). Redis and a running queue/scheduler worker for real OTP.
- Android Studio with SDK 35, JDK 17, Gradle 8.13; real Android/Compose build environment.
- Authorized MSG91 WhatsApp integrated sender and three approved Authentication templates; optional configured SMTP for verified email.

## 2. Laravel
```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
# Configure database access and queue in .env before continuing.
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder
php artisan test --configuration phpunit.xml
# With a separate MySQL 8.4 test DB configured:
php artisan test --configuration phpunit.mysql.xml
php artisan route:list --path=api/v1
php artisan schedule:work
php artisan queue:work --queue=otp,diagnostics,default --tries=3
```
Run queue and scheduler in separate processes in development; systemd/Supervisor in production.

## 3. Privileged bootstrap
Run only on a trusted server console and only after independently confirming control of the selected mobile number:
```bash
php artisan vertex:admin:create 9876543210 "Primary Admin" --confirm-phone-ownership
```
The password is entered interactively and never written in code. This is an explicit trusted operator verification **not a WhatsApp OTP**. Ordinary student accounts must pass WhatsApp OTP.

## 4. Android
The source package contains `gradle/wrapper/gradle-wrapper.properties` but **not** the official wrapper JAR or scripts. Do not use unverified third-party JARs. Use installed Gradle 8.13:
```bash
cd android
./prepare-gradle-wrapper.sh
./gradlew :core:adaptive:testDebugUnitTest :app:assembleDebug
```
Windows PowerShell from `android/`:
```powershell
.\prepare-gradle-wrapper.ps1
.\gradlew.bat :core:adaptive:testDebugUnitTest :app:assembleDebug
```
Requires Android SDK 35 / Gradle Plugin repositories. Sign/release as versionName 2.0.15, versionCode 36 only after build and device tests.

## 5. Static/test artifacts
```bash
python3 -m unittest discover -s tests -v
python3 scripts/verify_part1.py
python3 scripts/verify_part2.py
python3 scripts/verify_part4.py
php backend/tests/contract_smoke.php
php backend/tools/taxonomy_contract_smoke.php
node --check web/assets/app.js
node --check web/assets/exam-admin.js
python3 scripts/ui_layout_audit.py # requires playwright + chromium; tests preview layout only
```

## 6. Server and API smoke
- Admin login with role granted from trusted CLI; verify `GET /api/v1/admin/system/readiness` requires admin permission.
- Confirm email verification on a real SMTP account, MSG91 OTP template approval, WhatsApp send/delivery in authorized test environment.
- Verify `GET /api/v1/exams/{slug}/syllabus` returns published snapshot only; no draft data.
- Create Haryana Police and CET Group D mathematics independently; ensure subject IDs and difficulty profiles differ and cross-exam micro-concept links are rejected.
- Test stale `POST /api/v1/admin/exams/{slug}/publish` with `expected_revision`; expect 409 and no new version.
- Test mobile admin layout, adaptive Android size classes, API error states, token/device logout/revocation, alternate zoom/font settings. OTP test: 4 wrong codes return 422; the fifth returns 429 and remains locked in DB. OTP test: 4 wrong codes return 422; the fifth returns 429 and remains locked in DB.

## 7. Warning
Parts 05–16 are not implemented by this ZIP. Do not use this archive as a complete ready-to-publish app. Mark runtime gates complete only after executing tests on a system with required dependencies.
