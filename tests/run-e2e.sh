#!/bin/bash
# Reproduce the end-to-end suite against an isolated database (does not touch the demo data).
set -e
PROJECT="$(cd "$(dirname "$0")/.." && pwd)"
MYSQL="/Applications/MAMP/Library/bin/mysql80/bin/mysql"
DB="wms_e2e"

"$MYSQL" -uroot -proot -h127.0.0.1 -P8889 -e "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4;"
sed "s/drygoods_wms/$DB/g" "$PROJECT/database/wms.sql" | "$MYSQL" -uroot -proot -h127.0.0.1 -P8889

PHP_BIN="/Applications/MAMP/bin/php/php8.3.36/bin/php"
[ -x "$PHP_BIN" ] || PHP_BIN="$(command -v php)"
( cd "$PROJECT" && WMS_DB_NAME=$DB WMS_DB_PORT=8889 WMS_DB_PASS=root WMS_DB_HOST=127.0.0.1 \
    "$PHP_BIN" -S 127.0.0.1:8098 -t . >/tmp/wms-e2e-server.log 2>&1 & echo $! > /tmp/wms-e2e.pid )
sleep 2
python3 "$PROJECT/tests/e2e_test.py"
STATUS=$?
kill "$(cat /tmp/wms-e2e.pid)" 2>/dev/null || true
exit $STATUS
