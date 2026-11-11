#!/bin/sh

set -eu

test_database="${MARIADB_DATABASE}_test"

mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" -e "CREATE DATABASE \`${test_database}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" -e "GRANT ALL PRIVILEGES ON \`${test_database}\`.* TO '${MARIADB_USER}'@'%';"

for migration in /docker-entrypoint-initdb.d/[0-9][0-9]_*.sql; do
	mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" "${test_database}" < "${migration}"
done
