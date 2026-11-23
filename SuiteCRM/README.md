# SuiteCRM: paquete «Gestión de Extraescolares»

Implementación del prototipo sobre SuiteCRM 8 (tareas T7–T10 del plan), siguiendo el diseño del capítulo 5 de la memoria. Solo contiene configuración, extensiones y pruebas con datos sintéticos; nunca datos reales.

## Estructura

| Carpeta | Contenido |
|---|---|
| `entorno/instalar_entorno.sh` | Instala un entorno local de desarrollo en WSL2 (Ubuntu 24.04): Apache, PHP 8.3, MariaDB 10.11 y SuiteCRM 8.10.2 |
| `paquete/modelo.py` | Definición de los módulos (traducción del diseño lógico, apartado 5.3) |
| `paquete/generar_paquete.py` | Genera el paquete instalable (estructura de Module Builder) en `paquete/build/` |
| `paquete/src/` | Código escrito a mano (logic hooks); el generador lo copia al paquete |
| `herramientas/desplegar.sh` | Comprueba la sintaxis PHP, instala el paquete en la instancia y repara la base de datos |
| `herramientas/instalar_paquete.php` | Instalación por línea de comandos (equivale al Module Loader) |
| `pruebas/` | Pruebas automáticas contra la instancia local (`ejecutar_pruebas.sh`) |

`paquete/build/` no se versiona: se regenera con el generador.

## Uso

Desde PowerShell, en la raíz del repositorio (`wsl -u root` no pide la contraseña de Linux):

```powershell
# 1. Entorno (una vez; tarda unos minutos)
wsl -u root -e bash "/mnt/c/Users/Diego Salas/OneDrive/Escritorio/TFG/SuiteCRM/entorno/instalar_entorno.sh"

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

Si WSL se ha apagado por inactividad, la primera orden lo arranca y MariaDB y Apache se inician solos (systemd).

Desde Git Bash hay que anteponer `MSYS_NO_PATHCONV=1` a `wsl`, porque si no convierte las rutas `/mnt/c/...`.

## Estado

| Módulo | Tabla | Estado |
|---|---|---|
| Actividades (`ext_Actividades`) | `ext_actividades` | Hecho |
| Alumnos (`ext_Alumnos`) | `ext_alumnos` | Hecho: hook de nombre completo y código único, auditoría del curso, prueba automática |
| Grupos, inscripciones, sesiones, asistencias, entregas, autorizaciones, incidencias, actuaciones, comunicaciones | `ext_*` | Pendiente |
| Roles y grupos de seguridad, workflows | – | Pendiente |

El detalle de lo hecho y lo pendiente está en `trabajo_en_curso/week6/INFORME_implementacion.md`.
