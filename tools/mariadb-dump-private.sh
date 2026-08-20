#!/bin/bash

set -Eeuo pipefail

readonly RUNTIME_DIR=/private/lib/mariadb-runtime
readonly LOADER="${RUNTIME_DIR}/ld-linux-x86-64.so.2"
readonly DUMP_BINARY=/private/libexec/mariadb-dump

[[ -x "$LOADER" ]] || { printf 'FEHLER: Privater Linux-Loader fehlt: %s\n' "$LOADER" >&2; exit 1; }
[[ -x "$DUMP_BINARY" ]] || { printf 'FEHLER: Privater MariaDB-Dump-Client fehlt: %s\n' "$DUMP_BINARY" >&2; exit 1; }

exec "$LOADER" --library-path "$RUNTIME_DIR" "$DUMP_BINARY" "$@"
