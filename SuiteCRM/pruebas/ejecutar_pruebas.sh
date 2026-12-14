#!/usr/bin/env bash
# Ejecuta todas las pruebas automáticas (prueba_*.php) contra la instancia local.
#
# Uso (desde PowerShell):
#   wsl -u root -e bash "/mnt/c/.../TFG/SuiteCRM/pruebas/ejecutar_pruebas.sh"

set -uo pipefail

AQUI="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# WSL puede estar arrancando: se espera a que SuiteCRM pueda conectarse a MariaDB
source "$AQUI/../herramientas/esperar_bd.sh"
TRABAJO="/tmp/pruebas_extraescolares"
rm -rf "$TRABAJO"
mkdir -p "$TRABAJO"
cp "$AQUI"/prueba_*.php "$AQUI"/comun.php "$TRABAJO"/
chown -R www-data:www-data "$TRABAJO"

total=0
fallidas=0
for prueba in "$TRABAJO"/prueba_*.php; do
  total=$((total + 1))
  if ! sudo -u www-data php "$prueba"; then
    fallidas=$((fallidas + 1))
  fi
  echo
done
echo "Pruebas: $total, fallidas: $fallidas"
[ "$fallidas" -eq 0 ]
