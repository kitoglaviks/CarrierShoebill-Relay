#!/bin/sh
set -eu
umask 077
cd /var/www/html
case "${1:-serve}" in
  migrate)
    for sql in schema.sql migrations/*.sql; do
      php tools/apply_migration.php "$PWD" "$sql"
    done ;;
  reap) exec php src/reaper.php ;;
  serve|apache2-foreground)
    test -w /data || { echo "Mount /data writable by UID 33" >&2; exit 1; }
    mkdir -p /tmp/apache
    [ "${AUTO_MIGRATE:-1}" != 1 ] || "$0" migrate
    /opt/cs-verify/bin/cs-verify &
    verifier=$!
    (while kill -0 "$verifier" 2>/dev/null; do sleep 5; done; kill -TERM $$) &
    (while :; do php src/reaper.php || echo 'Cleanup failed' >&2; sleep 30; done) &
    exec apache2 -DFOREGROUND -C 'Define APACHE_RUN_DIR /tmp/apache' -C 'Define APACHE_PID_FILE /tmp/apache/httpd.pid' -C 'Define APACHE_RUN_USER www-data' -C 'Define APACHE_RUN_GROUP www-data' -C 'Define APACHE_LOG_DIR /tmp/apache' -C 'Define APACHE_LOCK_DIR /tmp/apache' ;;
  *) exec "$@" ;;
esac
