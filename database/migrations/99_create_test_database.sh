#!/bin/sh

set -eu

test_database="${MYSQL_DATABASE}_test"

mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" -e "CREATE DATABASE \`${test_database}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;"
mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" -e "GRANT ALL PRIVILEGES ON \`${test_database}\`.* TO '${MYSQL_USER}'@'%';"

for migration in /docker-entrypoint-initdb.d/[0-9][0-9]_*.sql; do
	mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" "${test_database}" < "${migration}"
done
