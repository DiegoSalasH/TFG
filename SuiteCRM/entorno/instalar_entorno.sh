#!/usr/bin/env bash
# Instala un entorno local de desarrollo de SuiteCRM 8 en Ubuntu 24.04 (WSL2).
#
# Uso (desde PowerShell, no pide la contraseña de Linux):
#   wsl -u root -e bash "/mnt/c/.../TFG/SuiteCRM/entorno/instalar_entorno.sh"
#
# Resultado:
#   - SuiteCRM 8 en /var/www/suitecrm, servido por Apache en http://localhost/
#   - Base de datos «suitecrm» en MariaDB, con un usuario que solo tiene permisos
#     sobre ella (diseño físico, apartado 5.4.3 de la memoria)
#   - Credenciales generadas al azar en /root/suitecrm_dev_credenciales.txt
#     (dentro de WSL; nunca en el repositorio)
#
# Solo para desarrollo: no usar con datos reales.

set -euo pipefail

VERSION="8.10.2"
ZIP="/tmp/SuiteCRM-${VERSION}.zip"
URL="https://github.com/SuiteCRM/SuiteCRM-Core/releases/download/v${VERSION}/SuiteCRM-${VERSION}.zip"
SHA256="ac4693d10ea2d6cd20b3256098781d134599d88878fb24e8dc127038d624f5a8"
RAIZ="/var/www/suitecrm"
CRED="/root/suitecrm_dev_credenciales.txt"

echo "== 1. Paquetes del sistema"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -y -q apache2 mariadb-server unzip curl \
  php8.3 libapache2-mod-php8.3 php8.3-cli php8.3-mysql php8.3-curl php8.3-intl \
  php8.3-gd php8.3-mbstring php8.3-xml php8.3-zip php8.3-soap php8.3-ldap \
  php8.3-bcmath php8.3-opcache

echo "== 2. Configuración de PHP"
for ini in /etc/php/8.3/apache2/php.ini /etc/php/8.3/cli/php.ini; do
  sed -i 's/^memory_limit = .*/memory_limit = 512M/' "$ini"
  sed -i 's/^upload_max_filesize = .*/upload_max_filesize = 20M/' "$ini"
  sed -i 's/^post_max_size = .*/post_max_size = 20M/' "$ini"
  sed -i 's/^max_execution_time = .*/max_execution_time = 300/' "$ini"
done

echo "== 3. Credenciales"
if [ ! -f "$CRED" ]; then
  umask 077
  {
    echo "DB_USER=suitecrm"
    echo "DB_PASS=$(head -c 18 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 20)"
    echo "ADMIN_USER=admin"
    echo "ADMIN_PASS=$(head -c 18 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 16)"
  } > "$CRED"
fi
# shellcheck disable=SC1090
source "$CRED"

arrancar() {  # WSL con systemd: «service» puede fallar al conectar con el bus
  systemctl "${2:-start}" "$1" 2>/dev/null || service "$1" "${2:-start}" 2>/dev/null || pgrep -f "$1" >/dev/null
}

echo "== 4. Base de datos"
arrancar mariadb
mariadb -u root <<SQL
CREATE DATABASE IF NOT EXISTS suitecrm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON suitecrm.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL

echo "== 5. Código de SuiteCRM ${VERSION}"
if [ ! -f "$ZIP" ]; then
  curl -sSL -o "$ZIP" "$URL"
fi
echo "${SHA256}  ${ZIP}" | sha256sum -c -
if [ ! -f "$RAIZ/bin/console" ]; then
  mkdir -p "$RAIZ"
  unzip -q "$ZIP" -d "$RAIZ"
fi
cd "$RAIZ"
find . -type d -not -perm 2755 -exec chmod 2755 {} \;
find . -type f -not -perm 0644 -exec chmod 0644 {} \;
chown -R www-data:www-data .
chmod +x bin/console

echo "== 6. Apache"
cat > /etc/apache2/sites-available/suitecrm.conf <<'CONF'
<VirtualHost *:80>
    ServerName localhost
    DocumentRoot /var/www/suitecrm/public
    <Directory /var/www/suitecrm/public>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog ${APACHE_LOG_DIR}/suitecrm_error.log
    CustomLog ${APACHE_LOG_DIR}/suitecrm_access.log combined
</VirtualHost>
CONF
a2enmod -q rewrite
a2dissite -q 000-default || true
a2ensite -q suitecrm
arrancar apache2 restart

echo "== 7. Instalación de SuiteCRM"
if [ ! -f "$RAIZ/public/legacy/config.php" ]; then
  sudo -u www-data php bin/console suitecrm:app:install \
    -u "$ADMIN_USER" -p "$ADMIN_PASS" -U "$DB_USER" -P "$DB_PASS" \
    -H "localhost" -N "suitecrm" -S "http://localhost/" -d "no"
fi


echo "== 8. Juego de caracteres utf8mb4"
bash "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/utf8mb4.sh"

echo "== Hecho. SuiteCRM en http://localhost/  (credenciales en $CRED, dentro de WSL)"
