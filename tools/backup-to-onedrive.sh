#!/usr/bin/env bash

set -Eeuo pipefail
umask 077

SCRIPT_PATH="${BASH_SOURCE[0]}"
[[ "$SCRIPT_PATH" == /* ]] || SCRIPT_PATH="${PWD}/${SCRIPT_PATH}"
SCRIPT_DIR="${SCRIPT_PATH%/*}"
[[ -n "$SCRIPT_DIR" ]] || SCRIPT_DIR=/
SCRIPT_DIR="$(cd "$SCRIPT_DIR" && pwd -P)"
DEFAULT_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd -P)"
CONFIG_FILE="${WECONNECT_BACKUP_CONFIG:-${DEFAULT_ROOT}/.backup.env}"
LOCAL_ONLY=false
CHECK_ONLY=false
RUN_DIR=""
BACKUP_ACTIVE=false
BACKUP_ERROR_LINE=0
BACKUP_REPORT_TOKEN=""

usage() {
    cat <<'EOF'
WeConnect-Backup: vollständiges Datei-ZIP und separates MariaDB-ZIP.

Verwendung:
  tools/backup-to-onedrive.sh [--config DATEI] [--local-only] [--check]

Optionen:
  --config DATEI  Konfigurationsdatei (Standard: .backup.env im Projekt)
  --local-only    nicht zu OneDrive hochladen; LOCAL_BACKUP_DIR ist erforderlich
  --check         Konfiguration und benötigte Programme prüfen, kein Backup erzeugen
  -h, --help      Hilfe anzeigen
EOF
}

fail() {
    printf 'FEHLER: %s\n' "$*" >&2
    exit 1
}

format_now() {
    local format="$1"
    printf "%(${format})T" -1
}

log() {
    printf '[%s] %s\n' "$(format_now '%Y-%m-%d %H:%M:%S')" "$*"
}

trim() {
    local value="$1"
    value="${value#"${value%%[![:space:]]*}"}"
    value="${value%"${value##*[![:space:]]}"}"
    printf '%s' "$value"
}

path_basename() {
    local path="${1%/}"
    printf '%s' "${path##*/}"
}

path_dirname() {
    local path="${1%/}" directory
    if [[ "$path" != */* ]]; then
        directory=.
    else
        directory="${path%/*}"
        [[ -n "$directory" ]] || directory=/
    fi
    printf '%s' "$directory"
}

read_key_value() {
    local key="$1" file="$2" line value first last
    [[ -f "$file" ]] || return 0
    line="$(grep -m 1 -E "^[[:space:]]*${key}[[:space:]]*=" "$file" 2>/dev/null || true)"
    [[ -n "$line" ]] || return 0
    value="${line#*=}"
    value="$(trim "$value")"
    if [[ ${#value} -ge 2 ]]; then
        first="${value:0:1}"
        last="${value: -1}"
        if [[ ( "$first" == '"' && "$last" == '"' ) || ( "$first" == "'" && "$last" == "'" ) ]]; then
            value="${value:1:${#value}-2}"
        fi
    fi
    printf '%s' "$value"
}

setting() {
    local key="$1" default_value="${2-}" current="" configured=""
    if declare -p "$key" >/dev/null 2>&1; then
        current="${!key}"
    fi
    if [[ -n "$current" ]]; then
        printf '%s' "$current"
        return
    fi
    configured="$(read_key_value "$key" "$CONFIG_FILE")"
    printf '%s' "${configured:-$default_value}"
}

require_command() {
    local program="$1"
    command -v "$program" >/dev/null 2>&1 || fail "Benötigtes Programm nicht gefunden: ${program}"
}

canonical_dir() {
    local directory="$1"
    mkdir -p "$directory"
    (cd "$directory" && pwd -P)
}

create_run_dir() {
    local attempt candidate
    for attempt in 1 2 3 4 5 6 7 8 9 10; do
        candidate="${BACKUP_WORK_DIR}/run-${TIMESTAMP}-$$-${RANDOM}"
        if mkdir "$candidate" 2>/dev/null; then
            printf '%s' "$candidate"
            return 0
        fi
    done
    fail "Temporäres Backup-Verzeichnis konnte nicht angelegt werden: ${BACKUP_WORK_DIR}"
}

path_is_inside() {
    local child="${1%/}/" parent="${2%/}/"
    [[ "$child" == "$parent"* ]]
}

env_value() {
    local key="$1" current=""
    if declare -p "$key" >/dev/null 2>&1; then
        current="${!key}"
    fi
    if [[ -n "$current" ]]; then
        printf '%s' "$current"
    else
        read_key_value "$key" "$ENV_FILE"
    fi
}

mysql_option() {
    local value="$1"
    [[ "$value" != *$'\n'* && "$value" != *$'\r'* ]] || fail 'Zeilenumbrüche in Datenbank-Zugangsdaten werden nicht unterstützt.'
    value="${value//\\/\\\\}"
    value="${value//\"/\\\"}"
    printf '"%s"' "$value"
}

cleanup() {
    local exit_code=$? report_status=success
    trap - EXIT ERR
    if [[ "$BACKUP_ACTIVE" == true ]]; then
        if (( exit_code != 0 )); then report_status=failure; fi
        if ! notify_backup "$report_status" "$exit_code" "$BACKUP_ERROR_LINE"; then
            printf 'FEHLER: Backup-Reporting per Mail ist fehlgeschlagen.\n' >&2
            if (( exit_code == 0 )); then exit_code=1; fi
        fi
    fi
    if [[ -n "$RUN_DIR" && -d "$RUN_DIR" ]]; then
        rm -rf -- "$RUN_DIR"
    fi
    exit "$exit_code"
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --config)
            [[ $# -ge 2 ]] || fail '--config benötigt einen Dateipfad.'
            CONFIG_FILE="$2"
            shift 2
            ;;
        --local-only)
            LOCAL_ONLY=true
            shift
            ;;
        --check)
            CHECK_ONLY=true
            shift
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        *)
            fail "Unbekannte Option: $1"
            ;;
    esac
done

[[ -f "$CONFIG_FILE" ]] || fail "Konfiguration nicht gefunden: ${CONFIG_FILE}"

WECONNECT_ROOT="$(setting WECONNECT_ROOT "$DEFAULT_ROOT")"
ENV_FILE="$(setting ENV_FILE "${WECONNECT_ROOT}/.env")"
BACKUP_WORK_DIR="$(setting BACKUP_WORK_DIR /var/tmp/weconnect-backup)"
RCLONE_REMOTE="$(setting RCLONE_REMOTE onedrive)"
RCLONE_BASE_PATH="$(setting RCLONE_BASE_PATH WeConnect-Backup)"
RCLONE_CONFIG_FILE="$(setting RCLONE_CONFIG_FILE '')"
RCLONE_CA_CERT="$(setting RCLONE_CA_CERT '')"
BACKUP_REPORT_URL="$(setting BACKUP_REPORT_URL '')"
BACKUP_TIMEZONE="$(setting BACKUP_TIMEZONE UTC)"
DAILY_RETENTION_DAYS="$(setting DAILY_RETENTION_DAYS 14)"
WEEKLY_RETENTION_DAYS="$(setting WEEKLY_RETENTION_DAYS 56)"
MONTHLY_RETENTION_DAYS="$(setting MONTHLY_RETENTION_DAYS 370)"
YEARLY_RETENTION_DAYS="$(setting YEARLY_RETENTION_DAYS 3650)"
KEEP_LOCAL_AFTER_UPLOAD="$(setting KEEP_LOCAL_AFTER_UPLOAD false)"
LOCAL_BACKUP_DIR="$(setting LOCAL_BACKUP_DIR '')"
MYSQL_DUMP_BIN="$(setting MYSQL_DUMP_BIN '')"
RCLONE_BIN="$(setting RCLONE_BIN rclone)"
ZIP_BIN="$(setting ZIP_BIN zip)"
SHA256_BIN="$(setting SHA256_BIN '')"
DB_EXCLUDED_TABLES="$(setting DB_EXCLUDED_TABLES '')"
SHA256_MODE=external

export TZ="$BACKUP_TIMEZONE"

[[ -d "$WECONNECT_ROOT" ]] || fail "WeConnect-Verzeichnis nicht gefunden: ${WECONNECT_ROOT}"
WECONNECT_ROOT="$(cd "$WECONNECT_ROOT" && pwd -P)"
[[ -f "$ENV_FILE" ]] || fail "Anwendungs-Konfiguration nicht gefunden: ${ENV_FILE}"
[[ "$DAILY_RETENTION_DAYS" =~ ^[0-9]+$ ]] || fail 'DAILY_RETENTION_DAYS muss eine Zahl sein.'
[[ "$WEEKLY_RETENTION_DAYS" =~ ^[0-9]+$ ]] || fail 'WEEKLY_RETENTION_DAYS muss eine Zahl sein.'
[[ "$MONTHLY_RETENTION_DAYS" =~ ^[0-9]+$ ]] || fail 'MONTHLY_RETENTION_DAYS muss eine Zahl sein.'
[[ "$YEARLY_RETENTION_DAYS" =~ ^[0-9]+$ ]] || fail 'YEARLY_RETENTION_DAYS muss eine Zahl sein.'
[[ "$KEEP_LOCAL_AFTER_UPLOAD" == true || "$KEEP_LOCAL_AFTER_UPLOAD" == false ]] || fail 'KEEP_LOCAL_AFTER_UPLOAD muss true oder false sein.'

for required_program in grep mkdir rm chmod cp; do
    require_command "$required_program"
done

BACKUP_WORK_DIR="$(canonical_dir "$BACKUP_WORK_DIR")"
path_is_inside "$BACKUP_WORK_DIR" "$WECONNECT_ROOT" && fail 'BACKUP_WORK_DIR darf nicht innerhalb des zu sichernden Projekts liegen.'

if [[ -z "$MYSQL_DUMP_BIN" ]]; then
    if command -v mariadb-dump >/dev/null 2>&1; then
        MYSQL_DUMP_BIN=mariadb-dump
    else
        MYSQL_DUMP_BIN=mysqldump
    fi
fi
require_command "$MYSQL_DUMP_BIN"

require_command "$ZIP_BIN"
require_command unzip
if [[ -z "$SHA256_BIN" ]]; then
    if command -v sha256sum >/dev/null 2>&1; then
        SHA256_BIN=sha256sum
    elif command -v shasum >/dev/null 2>&1; then
        SHA256_BIN=shasum
    else
        SHA256_MODE=rclone
        SHA256_BIN="$RCLONE_BIN"
    fi
fi
require_command "$SHA256_BIN"

if [[ "$LOCAL_ONLY" == false || -n "$BACKUP_REPORT_URL" ]]; then
    require_command "$RCLONE_BIN"
fi

if [[ "$LOCAL_ONLY" == false ]]; then
    [[ -n "$RCLONE_REMOTE" && -n "$RCLONE_BASE_PATH" ]] || fail 'RCLONE_REMOTE und RCLONE_BASE_PATH müssen gesetzt sein.'
fi
if [[ "$LOCAL_ONLY" == false || -n "$BACKUP_REPORT_URL" ]]; then
    if [[ -n "$RCLONE_CONFIG_FILE" ]]; then
        [[ -f "$RCLONE_CONFIG_FILE" && -r "$RCLONE_CONFIG_FILE" ]] || fail "rclone-Konfiguration nicht lesbar: ${RCLONE_CONFIG_FILE}"
    fi
    if [[ -n "$RCLONE_CA_CERT" ]]; then
        [[ -f "$RCLONE_CA_CERT" && -r "$RCLONE_CA_CERT" ]] || fail "CA-Zertifikatsspeicher nicht lesbar: ${RCLONE_CA_CERT}"
    fi
fi

if [[ "$LOCAL_ONLY" == true || "$KEEP_LOCAL_AFTER_UPLOAD" == true ]]; then
    [[ -n "$LOCAL_BACKUP_DIR" ]] || fail 'LOCAL_BACKUP_DIR ist für lokale Sicherungen erforderlich.'
    LOCAL_BACKUP_DIR="$(canonical_dir "$LOCAL_BACKUP_DIR")"
    path_is_inside "$LOCAL_BACKUP_DIR" "$WECONNECT_ROOT" && fail 'LOCAL_BACKUP_DIR darf nicht innerhalb des zu sichernden Projekts liegen.'
fi

DB_HOST="$(env_value DB_HOST)"
DB_PORT="$(env_value DB_PORT)"
DB_DATABASE="$(env_value DB_DATABASE)"
DB_USERNAME="$(env_value DB_USERNAME)"
DB_PASSWORD="$(env_value DB_PASSWORD)"
APP_KEY="$(env_value APP_KEY)"
DB_HOST="${DB_HOST:-localhost}"
DB_PORT="${DB_PORT:-3306}"
[[ -n "$DB_DATABASE" ]] || fail 'DB_DATABASE fehlt.'
[[ -n "$DB_USERNAME" ]] || fail 'DB_USERNAME fehlt.'
[[ -n "$BACKUP_REPORT_URL" ]] || fail 'BACKUP_REPORT_URL fehlt; der Mailbericht für jeden Backup-Lauf ist verpflichtend.'
[[ "$BACKUP_REPORT_URL" == https://* ]] || fail 'BACKUP_REPORT_URL muss eine HTTPS-Adresse sein.'
[[ -n "$APP_KEY" ]] || fail 'APP_KEY fehlt; der Backup-Reporting-Endpunkt kann nicht sicher authentifiziert werden.'

DUMP_EXCLUDE_ARGS=()
EXCLUDED_TABLES_DISPLAY=""
if [[ -n "$DB_EXCLUDED_TABLES" ]]; then
    IFS=',' read -r -a EXCLUDED_TABLES <<< "$DB_EXCLUDED_TABLES"
    for excluded_table in "${EXCLUDED_TABLES[@]}"; do
        excluded_table="$(trim "$excluded_table")"
        [[ -n "$excluded_table" ]] || continue
        [[ "$excluded_table" =~ ^[A-Za-z0-9_]+$ ]] || fail "Ungültiger Tabellenname in DB_EXCLUDED_TABLES: ${excluded_table}"
        DUMP_EXCLUDE_ARGS+=("--ignore-table=${DB_DATABASE}.${excluded_table}")
        if [[ -n "$EXCLUDED_TABLES_DISPLAY" ]]; then EXCLUDED_TABLES_DISPLAY+=", "; fi
        EXCLUDED_TABLES_DISPLAY+="$excluded_table"
    done
fi

if [[ "$CHECK_ONLY" == true ]]; then
    log 'Konfiguration und Programme sind vollständig.'
    log "Projekt: ${WECONNECT_ROOT}"
    log "Datenbank: ${DB_DATABASE} auf ${DB_HOST}:${DB_PORT}"
    if [[ -n "$EXCLUDED_TABLES_DISPLAY" ]]; then log "Ausgeschlossene DB-Tabellen: ${EXCLUDED_TABLES_DISPLAY}"; fi
    if [[ "$LOCAL_ONLY" == false ]]; then log "OneDrive-Ziel: ${RCLONE_REMOTE}:${RCLONE_BASE_PATH}"; fi
    log 'Backup-Mailbericht: weconnect@wenzel-logistics.com'
    log 'ZIP-Verschlüsselung: aus (bewusst konfiguriert)'
    exit 0
fi

TIMESTAMP="$(format_now '%Y-%m-%d_%H%M%S')"
BACKUP_PREFIX="${TIMESTAMP:0:4}${TIMESTAMP:5:2}_${TIMESTAMP:8:2}${TIMESTAMP:11:6}"
DATE_PATH="${TIMESTAMP:0:4}/${TIMESTAMP:5:2}"
DAY_OF_WEEK="$(format_now '%u')"
DAY_OF_MONTH="${TIMESTAMP:8:2}"
MONTH_OF_YEAR="${TIMESTAMP:5:2}"
RUN_DIR="$(create_run_dir)"
OUTPUT_DIR="${RUN_DIR}/output"
mkdir -p "$OUTPUT_DIR"

rclone_call() {
    if [[ -n "$RCLONE_CA_CERT" && -n "$RCLONE_CONFIG_FILE" ]]; then
        "$RCLONE_BIN" --ca-cert "$RCLONE_CA_CERT" --config "$RCLONE_CONFIG_FILE" "$@"
    elif [[ -n "$RCLONE_CA_CERT" ]]; then
        "$RCLONE_BIN" --ca-cert "$RCLONE_CA_CERT" "$@"
    elif [[ -n "$RCLONE_CONFIG_FILE" ]]; then
        "$RCLONE_BIN" --config "$RCLONE_CONFIG_FILE" "$@"
    else
        "$RCLONE_BIN" "$@"
    fi
}

sha256_file_value() {
    local file="$1" output
    if [[ "$SHA256_MODE" == rclone ]]; then
        output="$(rclone_call hashsum SHA256 "$file")"
    elif [[ "$(path_basename "$SHA256_BIN")" == shasum ]]; then
        output="$("$SHA256_BIN" -a 256 "$file")"
    else
        output="$("$SHA256_BIN" "$file")"
    fi
    output="${output%%$'\n'*}"
    printf '%s' "${output%%[[:space:]]*}"
}

notify_backup() {
    local status="$1" exit_code="$2" error_line="$3" mode=onedrive url
    if [[ "$LOCAL_ONLY" == true ]]; then mode=local; fi
    url="${BACKUP_REPORT_URL}?status=${status}&run=${TIMESTAMP}&prefix=${BACKUP_PREFIX}&mode=${mode}&code=${exit_code}&line=${error_line}"
    log "Sende Backup-Bericht an weconnect@wenzel-logistics.com (${status})."
    rclone_call copyurl "$url" - --stdout --header-download "X-Cron-Key: ${BACKUP_REPORT_TOKEN}" >/dev/null
}

AUTH_INPUT_FILE="${RUN_DIR}/backup-report-auth"
printf '%s' "${APP_KEY}|weconnect-backup-report-v1" > "$AUTH_INPUT_FILE"
BACKUP_REPORT_TOKEN="$(sha256_file_value "$AUTH_INPUT_FILE")"
rm -f -- "$AUTH_INPUT_FILE"
unset APP_KEY
[[ "$BACKUP_REPORT_TOKEN" =~ ^[A-Fa-f0-9]{64}$ ]] || fail 'Authentifizierung für den Backup-Mailbericht konnte nicht erzeugt werden.'

BACKUP_ACTIVE=true
trap 'BACKUP_ERROR_LINE=$LINENO' ERR
trap cleanup EXIT

FILES_ARCHIVE="${OUTPUT_DIR}/${BACKUP_PREFIX}_backup-files.zip"
DATABASE_ARCHIVE="${OUTPUT_DIR}/${BACKUP_PREFIX}_backup-database.zip"
DATABASE_DUMP="${RUN_DIR}/${BACKUP_PREFIX}_backup-database.sql"
MYSQL_CNF="${RUN_DIR}/mysql-client.cnf"
CHECKSUM_FILE="${OUTPUT_DIR}/${BACKUP_PREFIX}_backup-sha.txt"
REPORT_FILE="${OUTPUT_DIR}/${BACKUP_PREFIX}_backup-report.txt"

{
    printf '[client]\n'
    printf 'protocol=tcp\n'
    printf 'host=%s\n' "$(mysql_option "$DB_HOST")"
    printf 'port=%s\n' "$(mysql_option "$DB_PORT")"
    printf 'user=%s\n' "$(mysql_option "$DB_USERNAME")"
    printf 'password=%s\n' "$(mysql_option "$DB_PASSWORD")"
} > "$MYSQL_CNF"
chmod 600 "$MYSQL_CNF"

log "Exportiere Datenbank ${DB_DATABASE}."
"$MYSQL_DUMP_BIN" --defaults-extra-file="$MYSQL_CNF" \
    --skip-ssl \
    --single-transaction --quick --routines --triggers --events --hex-blob \
    --default-character-set=utf8mb4 "${DUMP_EXCLUDE_ARGS[@]}" --databases "$DB_DATABASE" > "$DATABASE_DUMP"
[[ -s "$DATABASE_DUMP" ]] || fail 'Der Datenbank-Dump ist leer.'

archive_path() {
    local archive="$1" parent="$2" item="$3" exclude_git="${4:-false}"
    if [[ "$exclude_git" == true ]]; then
        (cd "$parent" && "$ZIP_BIN" -q -r -y "$archive" "$item" -x '*/.git' '*/.git/*')
    else
        (cd "$parent" && "$ZIP_BIN" -q -r -y "$archive" "$item")
    fi
}

test_archive() {
    local archive="$1"
    unzip -tq "$archive" >/dev/null
}

log 'Erzeuge Datenbank-ZIP.'
archive_path "$DATABASE_ARCHIVE" "$RUN_DIR" "$(path_basename "$DATABASE_DUMP")"
rm -f -- "$DATABASE_DUMP" "$MYSQL_CNF"

log 'Erzeuge betriebsnotwendiges Projekt-ZIP (ohne .git).'
archive_path "$FILES_ARCHIVE" "$(path_dirname "$WECONNECT_ROOT")" "$(path_basename "$WECONNECT_ROOT")" true

log 'Prüfe beide ZIP-Archive.'
test_archive "$FILES_ARCHIVE"
test_archive "$DATABASE_ARCHIVE"

(
    cd "$OUTPUT_DIR"
    if [[ "$SHA256_MODE" == rclone ]]; then
        rclone_call hashsum SHA256 . --include '*.zip'
    elif [[ "$(path_basename "$SHA256_BIN")" == shasum ]]; then
        "$SHA256_BIN" -a 256 "$(path_basename "$FILES_ARCHIVE")" "$(path_basename "$DATABASE_ARCHIVE")"
    else
        "$SHA256_BIN" "$(path_basename "$FILES_ARCHIVE")" "$(path_basename "$DATABASE_ARCHIVE")"
    fi
) > "$CHECKSUM_FILE"

{
    printf 'WeConnect-Backup\n'
    printf 'Zeitpunkt: %s\n' "$(format_now '%Y-%m-%d %H:%M:%S %Z')"
    printf 'Projekt: %s\n' "$WECONNECT_ROOT"
    printf 'Datenbank: %s auf %s:%s\n' "$DB_DATABASE" "$DB_HOST" "$DB_PORT"
    if [[ -n "$EXCLUDED_TABLES_DISPLAY" ]]; then
        printf 'Ausgeschlossene DB-Tabellen: %s\n' "$EXCLUDED_TABLES_DISPLAY"
    fi
    printf 'Dateiarchiv: %s\n' "$(path_basename "$FILES_ARCHIVE")"
    printf 'Datenbankarchiv: %s\n' "$(path_basename "$DATABASE_ARCHIVE")"
    printf '.git im Dateiarchiv: ausgeschlossen\n'
    printf 'ZIP-Verschlüsselung: aus (bewusst konfiguriert)\n'
    printf 'Integritätsprüfung: erfolgreich\n'
} > "$REPORT_FILE"

upload_snapshot() {
    local class="$1"
    local target="${RCLONE_REMOTE}:${RCLONE_BASE_PATH}/${class}/${DATE_PATH}"
    log "Übertrage Sicherung nach ${target}."
    rclone_call copy "$OUTPUT_DIR" "$target" --immutable --create-empty-src-dirs
}

purge_expired() {
    local class="$1"
    local days="$2"
    local target="${RCLONE_REMOTE}:${RCLONE_BASE_PATH}/${class}"
    log "Entferne abgelaufene ${class}-Sicherungen (älter als ${days} Tage)."
    rclone_call mkdir "$target"
    rclone_call delete "$target" --min-age "${days}d"
    rclone_call rmdirs "$target" --leave-root
}

if [[ "$LOCAL_ONLY" == false ]]; then
    upload_snapshot daily
    if [[ "$DAY_OF_WEEK" == 7 ]]; then upload_snapshot weekly; fi
    if [[ "$DAY_OF_MONTH" == 01 ]]; then upload_snapshot monthly; fi
    if [[ "$MONTH_OF_YEAR" == 01 && "$DAY_OF_MONTH" == 01 ]]; then upload_snapshot yearly; fi
    purge_expired daily "$DAILY_RETENTION_DAYS"
    purge_expired weekly "$WEEKLY_RETENTION_DAYS"
    purge_expired monthly "$MONTHLY_RETENTION_DAYS"
    purge_expired yearly "$YEARLY_RETENTION_DAYS"
fi

if [[ "$LOCAL_ONLY" == true || "$KEEP_LOCAL_AFTER_UPLOAD" == true ]]; then
    LOCAL_TARGET="${LOCAL_BACKUP_DIR}/${DATE_PATH}"
    mkdir -p "$LOCAL_TARGET"
    cp -p "$OUTPUT_DIR"/* "$LOCAL_TARGET"/
    log "Lokale Sicherung gespeichert: ${LOCAL_TARGET}"
fi

log 'Backup erfolgreich abgeschlossen.'
