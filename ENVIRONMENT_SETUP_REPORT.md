# Vertex Exam Development Environment Setup Report

Date: 2026-11-09
Workspace: `C:\xampp\htdocs\vertexexamai`
Scope: development environment, dependencies, build tooling, and approved isolated local-database setup. No legacy import, payment transaction, signing, production deployment, or deep code audit was performed.

## Executive status

- With explicit approval, system Composer was upgraded from 2.9.3 to 2.11.1. No other system-wide software was installed or upgraded.
- The existing PHP, MariaDB, JDK 17, Android SDK, Node.js, npm, and Git installations were reused.
- A separate local development database and least-privilege local database user were created.
- Local `.env` and Android SDK path files were created and verified as Git-ignored.
- The official Gradle 8.13 wrapper scripts/JAR were restored and checksums were pinned.
- Composer resolved and installed 116 packages, generated `backend/composer.lock`, and completed Laravel package discovery.
- The local Laravel `APP_KEY`, Artisan boot/routes, platform requirements, dependency audit, lockfile reproducibility, and PDO database connection were verified.
- No GitHub workflow was executed and nothing was committed or pushed.

## System snapshot

| Item | Detected status |
|---|---|
| Windows | Windows 11 Pro N, 64-bit, build 22631 |
| Memory | 3.42 GB visible RAM; 0.57 GB free at final verification (**primary resource constraint**) |
| Disk | C: 12.93 GB free; D: 126.28 GB free (**sufficient; not a blocker**) |
| PHP | 8.2.12 x64 at `C:\xampp\php\php.exe` |
| Composer | 2.11.1 at `C:\ProgramData\ComposerSetup\bin\composer.bat` |
| Database server/client | MariaDB 10.4.32 from XAMPP; `mysql` service running |
| JDK 17 | Temurin 17.0.19 installed and directly verified |
| Default Java | Temurin 21.0.11; current `JAVA_HOME` points to JDK 21 |
| Android SDK | `C:\Android\Sdk` |
| Node.js / npm | Node 25.3.0 / npm 11.15.0 |
| Git | 2.53.0.windows.2 |

PHP 8.3 was not installed because the actual Composer constraint is PHP `^8.2`, so installed PHP 8.2 is compatible. Android Studio and an Android Emulator were not installed.

## PHP extensions

All requested extensions are loaded:

| Extension | Status |
|---|---|
| curl | PASS |
| fileinfo | PASS |
| mbstring | PASS |
| openssl | PASS |
| pdo_mysql | PASS |
| xml | PASS |
| dom | PASS |
| zip | PASS |
| gd | PASS |
| intl | PASS |
| bcmath | PASS |

PHP CLI is working. `composer validate --no-check-publish --no-check-lock` passed; it only reported the non-blocking absence of a package license declaration.

## Composer dependencies

Status: **READY**

- System Composer was upgraded from 2.9.3 to 2.11.1 after approval.
- `backend/composer.json` is structurally valid. Its only warning is the non-blocking absence of a license declaration.
- `backend/composer.lock` was generated and contains 116 locked packages.
- `backend/vendor` was installed successfully and remains Git-ignored.
- Important resolved versions include Laravel Framework 12.71.0, Sanctum 4.3.3, PhpSpreadsheet 5.11.0, and PHPUnit 11.5.57.
- `composer check-platform-reqs` passed for the installed packages.
- `composer audit` reported no advisories for the Vertex Exam dependency lockfile.
- A subsequent `composer install --dry-run` reported nothing to install/update/remove, confirming lockfile reproducibility on this platform.
- Laravel package discovery completed successfully.
- The ignored local `.env` now has a generated `APP_KEY`; its value was not printed or committed.
- `php artisan about` passed and reported Laravel 12.71.0 / PHP 8.2.12 / Composer 2.11.1.
- `php artisan route:list --path=api/v1 --except-vendor` passed and loaded 263 API routes.
- A PHP PDO check using the Laravel `.env` connected successfully to `vertexexam_v2_dev_part17`.

The latest Composer 2.11.1 executable's own `composer diagnose` still reports one newly published upstream advisory in its bundled `symfony/filesystem`. The project dependency audit itself is clean, and no newer stable Composer release was available at setup time.

Database migrations and the RBAC role/permission seeder were later run with explicit approval on the isolated local development database. No legacy/business-data import or general production seeding was run.

Official version reference: <https://getcomposer.org/download/>

## MySQL-compatible local development database

Status: **READY; local schema and test authentication verified**

- Existing XAMPP MariaDB 10.4.32 was reused; no database software was installed.
- Server responds successfully on `127.0.0.1:3306`.
- Created isolated database: `vertexexam_v2_dev_part17`.
- Database character set/collation: `utf8mb4` / `utf8mb4_unicode_ci`.
- Created local-only user `vertexexam_dev@127.0.0.1` with privileges limited to this database.
- Connection using the development user was verified.
- Existing databases were not modified, deleted, or overwritten.
- All 34 project migrations ran successfully on the isolated local database after explicit approval.
- The RBAC role/permission seeder ran successfully; no legacy or production data was imported.
- Local-only Admin and Student test accounts were created with verified email/phone state.
- Admin password login plus dashboard authorization returned HTTP 200; Student password login plus exams API access returned HTTP 200. Temporary smoke-test tokens were revoked afterward.
- The bundled Government of India LGD-derived Haryana directory passed a 6,124-row dry run with zero rejections and was committed to the isolated local database.
- Address dropdown APIs now expose 23 districts, 143 development blocks, 5,405 village/panchayat display groups, and 6,124 verified villages. The 966 ambiguous records remain excluded for Admin review.
- The mandatory Student address gate was verified: the incomplete test account reports `address_completed=false`, and address-protected Student APIs return HTTP 428 until an address is saved.
- XAMPP MariaDB 10.4 required a process-only non-strict connection during migration because its legacy timestamp behavior differs from MySQL 8.4. Committed database strictness was not changed.
- One migration index name exceeded the database 64-character identifier limit and was corrected with an explicit short index name.
- Current lightweight settings include a 16 MB InnoDB buffer pool, 16 MB key buffer, and Performance Schema disabled.

The local server is MariaDB, while backend GitHub workflows use MySQL 8.4 containers. CI remains the authoritative MySQL 8.4 compatibility check.

The ignored `backend/.env` uses only local development values. Billing, GSM, Google Play, Cashfree, and MSG91 integrations remain disabled and all credential fields remain empty.

## Android environment

### Project requirements found

| Requirement | Project / installed status |
|---|---|
| Java | Project target 17; Temurin 17.0.19 installed |
| Gradle | 8.13 wrapper configured |
| Android Gradle Plugin | 8.11.1 |
| Kotlin | 2.2.21 |
| Compile / target SDK | 35 |
| Minimum SDK | 26 |
| Android SDK Platform | Android 35 installed |
| Build Tools | 35.0.0 installed |
| Package ID | `in.vertexexam.app` unchanged |

### Project-level setup completed

- Added `android/gradlew`, `android/gradlew.bat`, and `android/gradle/wrapper/gradle-wrapper.jar` from the official Gradle `v8.13.0` source tag.
- Verified wrapper JAR SHA-256: `81a82aaea5abcc8ff68b3dfcb58b3c3c429378efd98e7433460610fecd7ae45f`.
- Pinned the Gradle 8.13 distribution SHA-256: `20f1b1176237254a6fc204d8434196fa11a4cfb387567519c61556e8710aed78`.
- Enabled distribution URL validation.
- Added ignored `android/local.properties` pointing to `C:/Android/Sdk`.
- Applied the requested low-memory settings:
  - maximum Gradle heap 1024 MB
  - maximum Metaspace 384 MB
  - one Gradle worker
  - parallel execution disabled
  - daemon disabled
  - Kotlin compiler in-process

Official checksum reference: <https://gradle.org/release-checksums/>

### Local-build limitation

The system default Java remains JDK 21, although JDK 17 is installed. It was not globally changed because that could affect other projects. A local build must set `JAVA_HOME` to `C:\Program Files\Eclipse Adoptium\jdk-17.0.19.10-hotspot` for that shell/session.

The first `gradlew` use still needs to download the pinned Gradle 8.13 binary distribution (about 131 MB). Two official distribution attempts returned HTTP 504 at the GitHub redirect, so a complete local Gradle dependency resolution/build was not claimed as passed. The lightweight wrapper artifacts themselves were obtained from the official Gradle repository and verified.

## GitHub Actions cloud-build readiness

Status: **CONFIGURED, NOT EXECUTED**

The existing Android workflows already specify:

- Temurin JDK 17
- Gradle 8.13
- Android SDK Platform 35
- Android Build Tools 35.0.0
- debug APK assembly and JVM tests
- debug APK artifact upload through `actions/upload-artifact@v4`
- a separate cloud emulator smoke job

This is the recommended Android build path for the 4 GB laptop. The existing cloud emulator job does not install an emulator locally.

Release AAB generation/signing is intentionally separate and was not configured or tested. No secrets were created or uploaded. No workflow was run without approval.

Important reproducibility blocker: backend workflows currently run `composer install` without a committed lockfile. Generate/review `backend/composer.lock` before relying on backend CI results.

## Website environment

Status: **READY**

- The `web` application is plain HTML, CSS, and JavaScript.
- No `package.json`, npm lockfile, or frontend build-tool manifest exists.
- No frontend framework or dependency installation is required.
- Existing Node.js can be used only for optional JavaScript syntax checks; `node --check web/assets/app.js` passed.
- The existing website structure was not changed.
- Local web and backend servers were smoke-tested on `127.0.0.1:8080` and `127.0.0.1:8000`.
- `student.html`, `admin.html`, their referenced local assets, and their entry JavaScript files returned/parsed successfully.
- Microsoft Edge headless render checks produced valid Student and Admin login screens.
- API CORS from `http://127.0.0.1:8080` passed, public health/version endpoints returned HTTP 200, and protected Student/Admin routes correctly returned HTTP 401 without authentication.
- The ignored local `.env` uses file cache/session and a synchronous queue for lightweight preview testing; no production/default project configuration was changed.

## Git status

- Repository: valid Git worktree.
- Branch: `main`.
- Remote: `origin` points to `https://github.com/hykhola/vertexexamai.git`.
- Remote HEAD lookup succeeded.
- `git fsck --no-dangling` passed.
- The worktree currently has 1,231 status entries from the project replacement/move. These changes were preserved.
- Nothing was committed or pushed.

## PATH and environment notes

- PHP, Composer, Node.js, npm, Git, and default Java are callable from the current shell.
- XAMPP MariaDB binaries exist but are not globally on PATH; direct verified path is `C:\xampp\mysql\bin`.
- `ANDROID_HOME` and `ANDROID_SDK_ROOT` are not globally set. The project uses ignored `android/local.properties`, so a global SDK variable is not required for Gradle.
- Android command-line tools are not globally on PATH; direct paths under `C:\Android\Sdk` are available.
- Current global `JAVA_HOME` points to JDK 21. Use JDK 17 only in the Android build shell or rely on GitHub Actions.

## Changes made

| Change | Scope |
|---|---|
| Low-memory Gradle settings | Project file |
| Official Gradle wrapper scripts/JAR and checksum pin | Project files |
| Android SDK local path | Ignored local file |
| Laravel development environment values | Ignored local file |
| System Composer 2.9.3 to 2.11.1 update | Approved system tool update |
| Composer dependency resolution and 116-package lockfile | Project lockfile and ignored `vendor` directory |
| Local Laravel APP_KEY and Artisan/PDO verification | Ignored local environment / read-only verification |
| `vertexexam_v2_dev_part17` database | Local database only |
| `vertexexam_dev@127.0.0.1` limited database user | Local database only |
| 34 migrations and RBAC role/permission seed | Isolated local database only; explicitly approved |
| Admin and Student test accounts | Isolated local database only |
| Verified Haryana district/block/village directory import | Isolated local database only; 6,124 accepted, zero rejected |
| Short explicit recovery-question unique index name | Project migration compatibility fix |
| Portable active-session token-cap query | Backend authentication compatibility fix |

No production credential, signing key, payment credential, or provider secret was added.

## Remaining blockers

There is no remaining blocker for Laravel CLI development, the static website, the local database connection, or the configured Android cloud-build path. The following intentionally remain:

1. First Android dependency resolution/build has not completed locally because the Gradle distribution endpoint previously returned HTTP 504; cloud build is preferred for the 4 GB RAM laptop.
2. GitHub Actions have not been executed, as required by the approval rule.
3. Worktree replacement changes should be reviewed before any commit or push.

## Final summary

| Area | Status | Reason |
|---|---|---|
| Laravel Environment | **READY** | Lockfile/vendor installed; APP_KEY, platform, audit, Artisan routes, and PDO connection verified |
| Web Environment | **READY** | Plain static site; syntax/tooling check passed |
| Android Build Environment | **READY FOR CLOUD / LOCAL NOT VERIFIED** | Workflow and wrapper versions are pinned; local distribution download received HTTP 504 |
| MySQL Development Connection | **READY** | Isolated schema migrated; RBAC and local test logins verified |
| Git / GitHub Connection | **READY** | Local integrity and remote HEAD access verified; no push performed |
| Production Deployment | **NOT READY / OUT OF SCOPE** | Intentionally not attempted |
