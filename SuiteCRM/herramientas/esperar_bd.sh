#!/usr/bin/env bash
# Espera a que SuiteCRM pueda conectarse a MariaDB.
#
# WSL apaga la máquina cuando no se usa y la vuelve a arrancar con la orden
# siguiente; durante los primeros segundos MariaDB todavía no acepta las
# conexiones de SuiteCRM. Se comprueba la conexión con el usuario y la
# contraseña de config.php (no como root) y se exigen dos éxitos seguidos.
#
# Uso: source esperar_bd.sh   (desde desplegar.sh y ejecutar_pruebas.sh)

CONFIG="/var/www/suitecrm/public/legacy/config.php"
COMPROBAR='include $argv[1]; $c = $sugar_config["dbconfig"];
exit(@mysqli_connect($c["db_host_name"], $c["db_user_name"], $c["db_password"], $c["db_name"]) ? 0 : 1);'

seguidos=0
for _ in $(seq 1 180); do
  if php -r "$COMPROBAR" "$CONFIG" 2>/dev/null; then
    seguidos=$((seguidos + 1))
    [ "$seguidos" -ge 2 ] && break
  else
    seguidos=0
  fi
  sleep 1
done
if [ "$seguidos" -lt 2 ]; then
  echo "SuiteCRM no puede conectarse a MariaDB" >&2
  exit 1
fi
