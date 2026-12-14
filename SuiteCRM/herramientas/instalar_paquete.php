<?php
/**
 * Instala (o reinstala) el paquete «Gestión de Extraescolares» desde la línea
 * de comandos y hace un «Quick Repair and Rebuild», que crea o actualiza las
 * tablas (y las tablas _audit) a partir de los vardefs.
 *
 * Es lo mismo que subir el zip en Administración > Module Loader, pero sin
 * navegador, para poder repetirlo en cada cambio. Solo para desarrollo.
 *
 * Uso (como www-data, desde la raíz de SuiteCRM):
 *   php instalar_paquete.php /ruta/a/build/GestionExtraescolares
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if ($argc < 2 || !is_file($argv[1] . '/manifest.php')) {
    fwrite(STDERR, "Uso: php instalar_paquete.php <carpeta del paquete con manifest.php>\n");
    exit(1);
}
$paquete = realpath($argv[1]);
$legacy = getenv('SUITECRM_LEGACY') ?: '/var/www/suitecrm/public/legacy';

define('sugarEntry', true);
chdir($legacy);
require_once 'include/entryPoint.php';
require_once 'ModuleInstall/ModuleInstaller.php';
require_once 'modules/Administration/QuickRepairAndRebuild.php';

global $current_user, $mod_strings;
$current_user = BeanFactory::getBean('Users', '1');
$mod_strings = return_module_language('en_us', 'Administration');

echo "Instalando {$paquete}\n";
$_REQUEST['install_file'] = $paquete;  // lo espera ModuleInstaller (en el Module Loader es el zip subido)
$instalador = new ModuleInstaller();
$instalador->silent = true;
$instalador->install($paquete);

echo "Reparando y reconstruyendo\n";
$reparar = new RepairAndClear();
$reparar->repairAndClearAll(array('clearAll'), array(translate('LBL_ALL_MODULES')), true, false);

// Restricciones CHECK e índices únicos que la reparación no crea (scripts/post_install.php)
echo "Aplicando las restricciones físicas\n";
require_once $paquete . '/scripts/post_install.php';
if (!post_install()) {
    exit(1);
}

echo "Hecho\n";
