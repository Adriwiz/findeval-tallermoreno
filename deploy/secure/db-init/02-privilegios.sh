#!/usr/bin/env bash
# Privilegios mínimos para el usuario de la aplicación (requisito 5).
# La imagen de MariaDB concede a MARIADB_USER "ALL PRIVILEGES" sobre MARIADB_DATABASE;
# aquí se le quita todo y se le da solo lo que usan las consultas del código:
#   login.php  -> SELECT personal, UPDATE personal(password) (rehash)
#   panel.php  -> SELECT citas, clientes; UPDATE citas(estado, observaciones)
#   info.php   -> SELECT 1
# (SELECT en citas/personal también hace falta para el WHERE id = ? de los UPDATE.)
# La imagen ejecuta este script una sola vez, al inicializar un volumen de datos vacío.
set -Eeuo pipefail

mariadb --protocol=socket -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
REVOKE ALL PRIVILEGES, GRANT OPTION FROM '${MARIADB_USER}'@'%';
GRANT SELECT                                 ON \`${MARIADB_DATABASE}\`.personal TO '${MARIADB_USER}'@'%';
GRANT UPDATE (password)                      ON \`${MARIADB_DATABASE}\`.personal TO '${MARIADB_USER}'@'%';
GRANT SELECT                                 ON \`${MARIADB_DATABASE}\`.clientes TO '${MARIADB_USER}'@'%';
GRANT SELECT, UPDATE (estado, observaciones) ON \`${MARIADB_DATABASE}\`.citas    TO '${MARIADB_USER}'@'%';
SQL
