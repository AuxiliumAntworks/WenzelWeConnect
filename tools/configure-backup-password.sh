#!/bin/bash

set -Eeuo pipefail
umask 077

PASSWORD_FILE="${BACKUP_PASSWORD_FILE:-/private/weconnect-backup-password}"
HINT_FILE="${BACKUP_PASSWORD_HINT_FILE:-/private/weconnect-backup-password.hint}"
BACKUP_PASSWORD=""
BACKUP_PASSWORD_CONFIRM=""
PASSWORD_HINT=""

cleanup_secrets() {
    unset BACKUP_PASSWORD BACKUP_PASSWORD_CONFIRM
}
trap cleanup_secrets EXIT

printf 'WeConnect-Backup: ZIP-Verschlüsselung einrichten\n'

IFS= read -r -s -p 'Neues ZIP-Passwort (mindestens 20 Zeichen): ' BACKUP_PASSWORD
printf '\n'
(( ${#BACKUP_PASSWORD} >= 20 )) || {
    printf 'FEHLER: Das Passwort muss mindestens 20 Zeichen lang sein.\n' >&2
    exit 1
}

IFS= read -r -s -p 'ZIP-Passwort wiederholen: ' BACKUP_PASSWORD_CONFIRM
printf '\n'
[[ "$BACKUP_PASSWORD" == "$BACKUP_PASSWORD_CONFIRM" ]] || {
    printf 'FEHLER: Die Passwörter stimmen nicht überein.\n' >&2
    exit 1
}

IFS= read -r -p 'Passworthinweis (z. B. Name des Passwortmanager-Eintrags): ' PASSWORD_HINT
[[ -n "$PASSWORD_HINT" ]] || {
    printf 'FEHLER: Ein nicht geheimer Passworthinweis ist erforderlich.\n' >&2
    exit 1
}
[[ "$PASSWORD_HINT" != "$BACKUP_PASSWORD" ]] || {
    printf 'FEHLER: Der Hinweis darf nicht das Passwort selbst enthalten.\n' >&2
    exit 1
}

printf '%s' "$BACKUP_PASSWORD" > "$PASSWORD_FILE"
printf '%s\n' "$PASSWORD_HINT" > "$HINT_FILE"
chmod 600 "$PASSWORD_FILE" "$HINT_FILE"

printf 'Passwortdatei und Hinweis wurden sicher gespeichert.\n'
printf 'Hinweis: %s\n' "$PASSWORD_HINT"
