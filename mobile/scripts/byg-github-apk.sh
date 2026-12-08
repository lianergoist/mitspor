#!/bin/bash
# Bygger GitHub-udgaven af Android-appen: samme kode og app-id (dk.mitspor.app)
# som Google Play-udgaven, men signeret med en egen nøgle. Google Play signerer
# Play-udgaven med Googles nøgle, så de to kan ikke opdatere hinanden: for at
# skifte mellem dem skal appen afinstalleres først.
#
# Nøglen ligger uden for git. Kodeordet læses fra en fil:
#   MITSPOR_GH_KEYSTORE  (standard /root/mitspor-arkiv/github-apk/mitspor-github.jks)
#   MITSPOR_GH_KODEORD   (standard /root/mitspor-arkiv/github-apk/kodeord.txt)
#
#   scripts/byg-github-apk.sh
#   ->  android/app/build/outputs/github/MitSpor-<version>-github.apk (+ .sha256)
set -euo pipefail
cd "$(dirname "$0")/.."

NOEGLE_MAPPE=/root/mitspor-arkiv/github-apk
KEYSTORE="${MITSPOR_GH_KEYSTORE:-$NOEGLE_MAPPE/mitspor-github.jks}"
KODEORD="${MITSPOR_GH_KODEORD:-$NOEGLE_MAPPE/kodeord.txt}"
ALIAS=mitspor-github
export ANDROID_HOME="${ANDROID_HOME:-/opt/android-sdk}"

[ -r "$KEYSTORE" ] && [ -r "$KODEORD" ] || { echo "Nøglen eller kodeordsfilen findes ikke ($KEYSTORE)" >&2; exit 1; }

# Byg kun fra committet kode, så APK'en svarer til en commit på GitHub
if [ -n "$(git status --porcelain -- .)" ]; then
    echo "Der er ændringer i mobile/, som ikke er committet. Commit dem først." >&2
    exit 1
fi

# Versionsnavnet fra build.gradle; versionCode laves af det (1.5 -> 10500, 1.5.2 -> 10502)
VERSION=$(sed -n 's/^ *versionName "\([0-9.]*\)".*/\1/p' android/app/build.gradle)
[ -n "$VERSION" ] || { echo "Fandt ikke versionName i build.gradle" >&2; exit 1; }
IFS=. read -r MAJ MIN PAT <<< "$VERSION"
VERSIONCODE=$(( MAJ * 10000 + ${MIN:-0} * 100 + ${PAT:-0} ))

npm run sync

BT=$(ls -d "$ANDROID_HOME"/build-tools/* | sort -V | tail -1)
(cd android && BUILD_NUMBER=$VERSIONCODE ./gradlew --no-daemon -q clean assembleRelease)

IND=android/app/build/outputs/apk/release/app-release-unsigned.apk
UD_MAPPE=android/app/build/outputs/github
UD="$UD_MAPPE/MitSpor-$VERSION-github.apk"
mkdir -p "$UD_MAPPE"
rm -f "$UD" "$UD.sha256" "$UD_MAPPE/justeret.apk"

"$BT/zipalign" -f -p 4 "$IND" "$UD_MAPPE/justeret.apk"
"$BT/apksigner" sign --ks "$KEYSTORE" --ks-key-alias "$ALIAS" \
    --ks-pass "file:$KODEORD" --key-pass "file:$KODEORD" \
    --out "$UD" "$UD_MAPPE/justeret.apk"
rm -f "$UD_MAPPE/justeret.apk" "$UD.idsig"
"$BT/apksigner" verify "$UD"

(cd "$UD_MAPPE" && sha256sum "$(basename "$UD")" > "$(basename "$UD").sha256")

echo "Version $VERSION (versionCode $VERSIONCODE), commit $(git rev-parse --short HEAD)"
"$BT/apksigner" verify --print-certs "$UD" | grep -E "SHA-256 digest"
ls -la "$UD" "$UD.sha256"
