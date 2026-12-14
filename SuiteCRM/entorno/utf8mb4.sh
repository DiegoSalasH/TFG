#!/usr/bin/env bash
# Pasa la base de datos de SuiteCRM a utf8mb4 (apartado 5.4.1 de la memoria).
#
# La instalación de SuiteCRM crea las tablas en utf8mb3 aunque la base de datos
# sea utf8mb4. Este script:
#   1. fija en config_override.php las opciones charset y collation de
#      dbconfigoption, que SuiteCRM aplica a la conexión y a las tablas nuevas;
#   2. convierte la base de datos y todas las tablas existentes a
#      utf8mb4 / utf8mb4_unicode_ci.
# Se puede repetir: las tablas ya convertidas se saltan.
#
# Uso (como root en WSL): bash utf8mb4.sh

set -euo pipefail

LEGACY="/var/www/suitecrm/public/legacy"
OVERRIDE="$LEGACY/config_override.php"
COLACION="utf8mb4_unicode_ci"

source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/../herramientas/esperar_bd.sh"

if ! grep -q "dbconfigoption'\]\['charset'\]" "$OVERRIDE"; then
  cat >> "$OVERRIDE" <<PHP

// Juego de caracteres utf8mb4 (apartado 5.4.1 de la memoria)
\$sugar_config['dbconfigoption']['charset'] = 'utf8mb4';
\$sugar_config['dbconfigoption']['collation'] = '$COLACION';
PHP
  echo "config_override.php actualizado"
fi

BD=$(php -r 'include $argv[1]; echo $sugar_config["dbconfig"]["db_name"];' "$LEGACY/config.php")
mysql -e "ALTER DATABASE \`$BD\` CHARACTER SET utf8mb4 COLLATE $COLACION"

tablas=$(mysql -N -e "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '$BD'
  AND TABLE_TYPE = 'BASE TABLE' AND TABLE_COLLATION <> '$COLACION'")
n=0
for t in $tablas; do
  mysql "$BD" -e "ALTER TABLE \`$t\` CONVERT TO CHARACTER SET utf8mb4 COLLATE $COLACION"
  n=$((n + 1))
done
echo "Tablas convertidas: $n"
restantes=$(mysql -N -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '$BD'
  AND TABLE_TYPE = 'BASE TABLE' AND TABLE_COLLATION <> '$COLACION'")
echo "Tablas que no están en $COLACION: $restantes"

cd /var/www/suitecrm
sudo -u www-data php bin/console cache:clear -q
