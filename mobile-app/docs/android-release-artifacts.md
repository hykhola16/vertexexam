# Android Release Artifacts

This Expo app is configured to keep R8 enabled for Android release builds and preserve the generated deobfuscation files.

## What is configured

- `expo-build-properties` enables `enableMinifyInReleaseBuilds` and `enableShrinkResourcesInReleaseBuilds`.
- EAS build profiles collect raw mapping outputs from `android/app/build/outputs/mapping/release/*`.
- The `eas-build-on-success` hook copies release mapping files into `build-artifacts/android/release/` and writes metadata plus a short README.

## Files to expect after a successful Android release build

- `android/app/build/outputs/mapping/release/mapping.txt`
- `build-artifacts/android/release/mapping.txt`
- `build-artifacts/android/release/metadata.json`
- `build-artifacts/android/release/README.txt`

Additional files such as `configuration.txt`, `seeds.txt`, or `usage.txt` are also exported when Gradle generates them.

## Play Console

The production profile builds an AAB. Per Google Play documentation, deobfuscation mappings for app bundles are typically picked up automatically by Play for supported Android Gradle Plugin versions. The exported copy is still kept as a backup for manual upload or auditing.

If manual upload is needed:

1. Open Play Console.
2. Go to `Test and release` > `App bundle explorer`.
3. Select the relevant artifact.
4. Open `Downloads` > `Assets`.
5. Upload the ReTrace mapping file.

## Optional Sentry support

Automatic Sentry ProGuard/R8 mapping upload is not enabled by default in this project because there is no Sentry SDK or Android Gradle integration configured yet.

If Sentry is introduced later, prefer the official Sentry Android Gradle plugin so the mapping UUID and upload flow are handled automatically.
