#!/usr/bin/env bash
# Carga los datos ficticios de demostración (datos_demo.php) en la instancia local.
#
# Uso (desde PowerShell):
#   wsl -u root -e bash "/mnt/c/.../TFG/SuiteCRM/herramientas/datos_demo.sh"

set -euo pipefail
AQUI="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
source "$AQUI/esperar_bd.sh"
cp "$AQUI/datos_demo.php" /tmp/datos_demo.php
chown www-data:www-data /tmp/datos_demo.php
sudo -u www-data php /tmp/datos_demo.php
