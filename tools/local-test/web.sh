#!/bin/bash
set -euo pipefail
runtime="/private/tmp/weconnect-web-$(id -u)"
socket="/private/tmp/weconnect-mariadb-$(id -u)/mysql.sock"
if [ -L "$runtime" ] || [ ! -O "$runtime" ] || [ ! -f "$runtime/ready.json" ]; then
  echo 'Lokale Webinstallation noch nicht vorbereitet.' >&2; exit 1
fi
php_binary="$(command -v php)"
if [ "${1:-start}" = 'start' ]; then
  cd "$runtime"
  exec env -i PATH='/opt/homebrew/bin:/usr/bin:/bin' HOME="$runtime" TMPDIR="$runtime/tmp" \
    /usr/bin/sandbox-exec -D "WEB_ROOT=$runtime" -D "DB_SOCKET=$socket" -f "$runtime/web-sandbox.sb" \
    "$php_binary" -d "pdo_mysql.default_socket=$socket" -d "session.save_path=$runtime/sessions" \
    -d session.name=WECONNECTLOCAL -d "upload_tmp_dir=$runtime/tmp" -d "sys_temp_dir=$runtime/tmp" \
    -d "error_log=$runtime/logs/php.log" -d log_errors=1 -d display_errors=0 \
    -d opcache.enable_cli=0 -d opcache.enable=0 -d allow_url_fopen=0 -d allow_url_include=0 \
    -d 'disable_functions=exec,shell_exec,system,passthru,proc_open,popen,pcntl_exec,mail' \
    -S 127.0.0.1:8088 -t "$runtime/site/public" "$runtime/web-router.php"
else
  echo 'Verwendung: bash tools/local-test/web.sh start (Stoppen mit Ctrl-C im Startterminal)' >&2; exit 1
fi
