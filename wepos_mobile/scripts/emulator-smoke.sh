#!/usr/bin/env bash
set -euo pipefail

app_id=com.wepos.wepos_mobile
adb install -r wepos_mobile/build/app/outputs/flutter-apk/app-debug.apk
adb shell am start -W -n "$app_id/.MainActivity" | tee "$RUNNER_TEMP/wepos-launch.txt"
grep -q 'Status: ok' "$RUNNER_TEMP/wepos-launch.txt"

for attempt in {1..10}; do
  if adb shell pidof "$app_id" >/dev/null &&
     adb shell uiautomator dump /sdcard/wepos-login.xml >/dev/null &&
     layout="$(adb shell cat /sdcard/wepos-login.xml)" &&
     grep -Fq 'WePOS Mobile' <<< "$layout"; then
    echo 'WePOS login rendered on Android emulator.'
    exit 0
  fi
  sleep 2
done

adb logcat -d -s AndroidRuntime Flutter
echo 'WePOS login was not detected on the Android emulator.' >&2
exit 1
