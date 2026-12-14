# SuiteCRM: paquete «Gestión de Extraescolares»

Implementación del prototipo sobre SuiteCRM 8 (tareas T7–T10 del plan), siguiendo el diseño del capítulo 5 de la memoria. Solo contiene configuración, extensiones y pruebas con datos sintéticos; nunca datos reales.

## Estructura

| Carpeta | Contenido |
|---|---|
| `entorno/instalar_entorno.sh` | Instala un entorno local de desarrollo en WSL2 (Ubuntu 24.04): Apache, PHP 8.3, MariaDB 10.11 y SuiteCRM 8.10.2 |
| `paquete/modelo.py` | Definición de los módulos (traducción del diseño lógico, apartado 5.3) |
| `paquete/generar_paquete.py` | Genera el paquete instalable (estructura de Module Builder) en `paquete/build/` |
| `paquete/src/` | Código escrito a mano (logic hooks); el generador lo copia al paquete |
| `herramientas/desplegar.sh` | Comprueba la sintaxis PHP, instala el paquete en la instancia, repara la base de datos y aplica `post_install.php` |
| `herramientas/instalar_paquete.php` | Instalación por línea de comandos (equivale al Module Loader) |
| `pruebas/` | Pruebas automáticas contra la instancia local (`ejecutar_pruebas.sh`) |

`paquete/build/` no se versiona: se regenera con el generador.

## Uso

Desde PowerShell, en la raíz del repositorio (`wsl -u root` no pide la contraseña de Linux):

```powershell
# 1. Entorno (una vez; tarda unos minutos)
wsl -u root -e bash "/mnt/c/Users/Diego Salas/OneDrive/Escritorio/TFG/SuiteCRM/entorno/instalar_entorno.sh"

# 1b. utf8mb4 en una instalación ya existente (instalar_entorno.sh ya lo hace)
wsl -u root -e bash "/mnt/c/Users/Diego Salas/OneDrive/Escritorio/TFG/SuiteCRM/entorno/utf8mb4.sh"

# 2. Generar e instalar el paquete (cada vez que cambie modelo.py o src/)
python SuiteCRM/paquete/generar_paquete.py
wsl -u root -e bash "/mnt/c/Users/Diego Salas/OneDrive/Escritorio/TFG/SuiteCRM/herramientas/desplegar.sh"

# 3. Pruebas
wsl -u root -e bash "/mnt/c/Users/Diego Salas/OneDrive/Escritorio/TFG/SuiteCRM/pruebas/ejecutar_pruebas.sh"
```

SuiteCRM queda en http://localhost/. El usuario y la contraseña de administración se generan al azar y se guardan dentro de WSL:

```powershell
wsl -u root -e cat /root/suitecrm_dev_credenciales.txt
```

Si WSL se ha apagado por inactividad, la primera orden lo arranca y MariaDB y Apache se inician solos (systemd). Los scripts esperan a que SuiteCRM pueda conectarse a MariaDB (`herramientas/esperar_bd.sh`) antes de empezar.

Desde Git Bash hay que anteponer `MSYS_NO_PATHCONV=1` a `wsl`, porque si no convierte las rutas `/mnt/c/...`.

## Estado

Los once módulos del diseño están implementados, con sus reglas de integridad, la seguridad por grupo y pruebas automáticas (P01–P08 de la memoria, 7 ficheros y 78 comprobaciones, todas correctas).

| Pieza | Qué hace |
|---|---|
| Módulos `ext_*` | Actividades, Alumnos, Autorizaciones, Grupos, Inscripciones, Sesiones, Asistencias, Entregas, Incidencias, Actuaciones y Comunicaciones, con claves ajenas (campos relacionados), subpaneles y auditoría de los campos de la Tabla «Campos auditados» |
| `Contacts.relacion_c` | Relación de la persona autorizada con el alumno (campo personalizado del núcleo) |
| `ext_grupos_users` | Monitores asignados a cada grupo (muchos a muchos; subpanel «Monitores asignados») |
| Logic hooks (`paquete/src/modules/*`) | OCL01–OCL08 y RD01–RD08 que necesitan consultar otras tablas, nombres visibles, autor y hora de los registros, bloqueo y escalado de entregas no autorizadas |
| `paquete/src/scripts/post_install.php` | Restricciones `CHECK` (OCL01, OCL07, RD02, RD03, RD08), columnas generadas con índice único (OCL03, OCL04, RD04, RD05), roles y grupos de seguridad |
| `paquete/src/include/Extraescolares/Seguridad.php` | Un grupo de seguridad por grupo de actividad; cada registro se vincula al grupo que le corresponde y los monitores del grupo son sus miembros (RF07, OCL06) |
| Roles | `Extraescolares - Monitor` (solo sus grupos), `- Coordinación` (todo), `- Administración` (alumnos, autorizaciones, actividades, grupos, inscripciones y contactos) y `- Dirección` (consulta de actividades, sesiones e incidencias) |
| `entorno/utf8mb4.sh` | Pasa la base de datos y las tablas a `utf8mb4_unicode_ci` y lo fija en `config_override.php` |

Los roles se crean al instalar el paquete, pero hay que asignarlos a los usuarios en Administración > Gestión de roles. Los monitores se asignan a un grupo desde el subpanel «Monitores asignados» de la ficha del grupo.

### Pendiente

- Comprobar en el navegador cómo muestra la interfaz de SuiteCRM 8 los mensajes de las reglas (los hooks lanzan una excepción con el mensaje).
- Vistas simplificadas para los monitores (registro en tres acciones, RNF06).
- Informe de control de monitores sin grupo en la interfaz (la consulta existe: `Seguridad::monitoresSinGrupo()`).
- Prueba de importación CSV (RF08), indicadores (RF09) y prueba P09 de calidad y rendimiento (RNF03 con 10.000 alumnos sintéticos).
