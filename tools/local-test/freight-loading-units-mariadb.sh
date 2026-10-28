#!/bin/bash
set -euo pipefail
# No .env, user my.cnf, application bootstrap or production connection is read.
base="/opt/homebrew/opt/mariadb@10.11"
runtime="/private/tmp/weconnect-mariadb-$(id -u)-loadingunits"
socket="$runtime/mysql.sock"
user_name="$(id -un)"
if [ ! -x "$base/bin/mariadbd" ]; then
  echo 'MariaDB 10.11 fehlt: brew install mariadb@10.11' >&2; exit 1
fi
if [ -L "$runtime" ] || { [ -e "$runtime" ] && [ ! -O "$runtime" ]; }; then
  echo 'Unsicheres Laufzeitverzeichnis.' >&2; exit 1
fi
umask 077
mkdir -p "$runtime"
chmod 700 "$runtime"
client=("$base/bin/mariadb" --no-defaults --protocol=socket "--socket=$socket" "--user=$user_name")
admin=("$base/bin/mariadb-admin" --no-defaults --protocol=socket "--socket=$socket" "--user=$user_name")
case "${1:-status}" in
  start)
    if "${admin[@]}" ping >/dev/null 2>&1; then echo "MariaDB läuft: $socket"; exit 0; fi
    if [ ! -d "$runtime/data/mysql" ]; then
      "$base/bin/mariadb-install-db" --no-defaults "--datadir=$runtime/data" \
        --auth-root-authentication-method=socket "--auth-root-socket-user=$user_name" \
        --skip-test-db >"$runtime/init.log" 2>&1
    fi
    printf '%s\n' 'weconnect-local-synthetic-only-v1' > "$runtime/instance-marker"
    nohup "$base/bin/mariadbd" --no-defaults "--datadir=$runtime/data" \
      "--socket=$socket" "--pid-file=$runtime/mysql.pid" "--log-error=$runtime/server.log" \
      --skip-networking --event-scheduler=OFF --skip-log-bin --local-infile=0 \
      --skip-symbolic-links --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci \
      >"$runtime/launcher.log" 2>&1 < /dev/null &
    server_pid=$!
    for ((attempt=0; attempt<40; attempt++)); do
      if "${admin[@]}" ping >/dev/null 2>&1; then echo "MariaDB bereit: $socket (Prozess läuft bis stop/Terminalende)"; wait "$server_pid"; exit $?; fi
      sleep 0.25
    done
    echo "Start fehlgeschlagen. Protokoll: $runtime/server.log" >&2; exit 1 ;;
  stop) "${admin[@]}" shutdown; echo 'Lokale Testinstanz gestoppt.' ;;
  status) "${client[@]}" --batch --execute='SELECT VERSION() AS version, @@skip_networking AS socket_only, @@event_scheduler AS events, @@datadir AS data_directory;' ;;
  client) shift; exec "${client[@]}" "$@" ;;
  *) echo 'Verwendung: bash tools/local-test/freight-loading-units-mariadb.sh start|status|stop|client' >&2; exit 1 ;;
esac
