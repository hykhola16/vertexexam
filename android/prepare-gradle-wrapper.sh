#!/usr/bin/env sh
set -eu
cd "$(dirname "$0")"
if ! command -v gradle >/dev/null 2>&1; then
  echo "Missing Gradle 8.13. Install Gradle 8.13 or open in a current Android Studio and generate the official wrapper." >&2
  exit 2
fi
gradle wrapper --gradle-version 8.13 --distribution-type bin
[ -f gradle/wrapper/gradle-wrapper.jar ] || { echo "Official Gradle wrapper jar not generated" >&2; exit 3; }
chmod +x gradlew
printf 'Official Gradle wrapper generated. Run ./gradlew :app:assembleDebug\n'
