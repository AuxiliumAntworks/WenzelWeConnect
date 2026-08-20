#!/usr/bin/env bash

set -Eeuo pipefail
umask 077

RCLONE_VERSION="${RCLONE_VERSION:-1.75.0}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
PROJECT_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd -P)"
SUBSCRIPTION_ROOT="$(cd "${PROJECT_ROOT}/.." && pwd -P)"
INSTALL_DIR="${RCLONE_INSTALL_DIR:-${SUBSCRIPTION_ROOT}/private/bin}"
WORK_DIR=""

fail() {
    printf 'FEHLER: %s\n' "$*" >&2
    exit 1
}

cleanup() {
    local exit_code=$?
    if [[ -n "$WORK_DIR" && -d "$WORK_DIR" ]]; then rm -rf -- "$WORK_DIR"; fi
    exit "$exit_code"
}
trap cleanup EXIT

case "$(uname -m)" in
    x86_64|amd64) RCLONE_ARCH=amd64 ;;
    aarch64|arm64) RCLONE_ARCH=arm64 ;;
    i386|i486|i586|i686) RCLONE_ARCH=386 ;;
    *) fail "Nicht unterstützte Prozessorarchitektur: $(uname -m)" ;;
esac

command -v unzip >/dev/null 2>&1 || fail 'unzip fehlt.'
if command -v sha256sum >/dev/null 2>&1; then
    SHA_TOOL=sha256sum
elif command -v shasum >/dev/null 2>&1; then
    SHA_TOOL=shasum
else
    fail 'sha256sum oder shasum fehlt.'
fi

download() {
    local url="$1" destination="$2"
    if command -v curl >/dev/null 2>&1; then
        curl --fail --silent --show-error --location "$url" --output "$destination"
    elif command -v wget >/dev/null 2>&1; then
        wget --quiet --output-document="$destination" "$url"
    else
        fail 'curl oder wget fehlt.'
    fi
}

mkdir -p "$INSTALL_DIR"
chmod 700 "$INSTALL_DIR"
WORK_DIR="$(mktemp -d "${SUBSCRIPTION_ROOT}/private/rclone-install-XXXXXX")"

ARCHIVE="rclone-v${RCLONE_VERSION}-linux-${RCLONE_ARCH}.zip"
BASE_URL="https://downloads.rclone.org/v${RCLONE_VERSION}"

printf 'Lade rclone %s für linux/%s.\n' "$RCLONE_VERSION" "$RCLONE_ARCH"
download "${BASE_URL}/${ARCHIVE}" "${WORK_DIR}/${ARCHIVE}"
download "${BASE_URL}/SHA256SUMS" "${WORK_DIR}/SHA256SUMS"

EXPECTED_HASH="$(awk -v archive="$ARCHIVE" '$2 == archive {print $1; exit}' "${WORK_DIR}/SHA256SUMS")"
[[ "$EXPECTED_HASH" =~ ^[a-fA-F0-9]{64}$ ]] || fail 'Offizielle SHA-256-Summe wurde nicht gefunden.'

if [[ "$SHA_TOOL" == sha256sum ]]; then
    ACTUAL_HASH="$(sha256sum "${WORK_DIR}/${ARCHIVE}" | awk '{print $1}')"
else
    ACTUAL_HASH="$(shasum -a 256 "${WORK_DIR}/${ARCHIVE}" | awk '{print $1}')"
fi
[[ "$ACTUAL_HASH" == "$EXPECTED_HASH" ]] || fail 'SHA-256-Prüfung fehlgeschlagen; Installation abgebrochen.'
printf 'SHA-256-Prüfung erfolgreich.\n'

unzip -q "${WORK_DIR}/${ARCHIVE}" -d "$WORK_DIR"
SOURCE_BINARY="${WORK_DIR}/rclone-v${RCLONE_VERSION}-linux-${RCLONE_ARCH}/rclone"
[[ -f "$SOURCE_BINARY" && -x "$SOURCE_BINARY" ]] || fail 'rclone-Binary fehlt im geprüften Archiv.'
cp "$SOURCE_BINARY" "${INSTALL_DIR}/rclone"
chmod 700 "${INSTALL_DIR}/rclone"

printf 'Installiert: %s\n' "${INSTALL_DIR}/rclone"
"${INSTALL_DIR}/rclone" version
