#!/usr/bin/env bash
# Copia el paquete generado a WSL, lo instala en SuiteCRM y limpia la caché.
#
# Uso (desde PowerShell, después de «python SuiteCRM/paquete/generar_paquete.py»):
#   wsl -u root -e bash "/mnt/c/.../TFG/SuiteCRM/herramientas/desplegar.sh"

set -euo pipefail

AQUI="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ORIGEN="$AQUI/../paquete/build/GestionExtraescolares"
TRABAJO="/tmp/GestionExtraescolares"
RAIZ="/var/www/suitecrm"

if [ ! -f "$ORIGEN/manifest.php" ]; then
  echo "No hay paquete generado: ejecuta antes generar_paquete.py" >&2
  exit 1
fi

echo "Comprobando la sintaxis PHP"
if find "$ORIGEN" -name '*.php' -print0 | xargs -0 -n1 php -l | grep -v '^No syntax errors'; then
  echo "Hay errores de sintaxis: no se despliega" >&2
  exit 1
fi

rm -rf "$TRABAJO"
cp -r "$ORIGEN" "$TRABAJO"
cp "$AQUI/instalar_paquete.php" /tmp/instalar_paquete.php
chown -R www-data:www-data "$TRABAJO" /tmp/instalar_paquete.php

cd "$RAIZ"
sudo -u www-data php /tmp/instalar_paquete.php "$TRABAJO"
sudo -u www-data php bin/console cache:clear -q
echo "Desplegado"
