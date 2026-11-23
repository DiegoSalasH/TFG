# Informe: inicio de la implementación del CRM (23/11/2026, Week 6)

Encargo: empezar a implementar el código del CRM por lo más sencillo, parar antes de agotar la sesión, informar y hacer commit sin issue.

## Hecho

### 1. Entorno de desarrollo (WSL2)

- Ubuntu 24.04 en WSL2 con Apache 2.4, PHP 8.3.6 (con las extensiones que pide SuiteCRM) y MariaDB 10.11.
- SuiteCRM **8.10.2** (última estable, 31/07/2026) en `/var/www/suitecrm`, servido en http://localhost/. Se ha comprobado que responde desde Windows.
- Base de datos `suitecrm` con un usuario que solo tiene permisos sobre ella (5.4.3 de la memoria).
- Todo es reproducible con `SuiteCRM/entorno/instalar_entorno.sh`, que verifica el SHA-256 del zip descargado.
- Las credenciales se generan al azar y se guardan en `/root/suitecrm_dev_credenciales.txt`, dentro de WSL. Se ven con `wsl -u root -e cat /root/suitecrm_dev_credenciales.txt`.
- Se usa `wsl -u root`, así que no hace falta la contraseña de Linux.

### 2. Generador del paquete

- `SuiteCRM/paquete/modelo.py` define los módulos (campos, listas, vistas y hooks) a partir del diseño lógico.
- `SuiteCRM/paquete/generar_paquete.py` produce un paquete con la estructura de Module Builder:
  - `manifest.php`, bean y clase `_sugar`, vardefs, menú;
  - idioma `en_us` y `es_ES` (etiquetas en castellano en los dos, porque la instancia funciona en `en_us`);
  - vistas de edición, detalle, lista y búsqueda, más el registro de logic hooks.
- Los hooks escritos a mano están en `SuiteCRM/paquete/src/` y se copian al paquete.
- `SuiteCRM/herramientas/desplegar.sh` comprueba la sintaxis de todos los PHP, instala el paquete desde la línea de comandos y hace un *Quick Repair and Rebuild*, que crea las tablas y sus tablas `_audit`. Después limpia la caché de Symfony.

### 3. Módulos implementados

| Módulo | Campos propios | Lógica |
|---|---|---|
| `ext_Actividades` | `curso_escolar`, `entidad_organizadora` (más `name` y `description` de la plantilla) | – |
| `ext_Alumnos` | `codigo`, `nombre`, `apellidos`, `fecha_nacimiento`, `curso` (lista 1.º–6.º de primaria, **auditado**) | Hook `before_save` (`AlumnosHooks`): normaliza los datos, compone «Apellidos, Nombre» y rechaza un código repetido entre alumnos no borrados |

Los dos módulos usan las plantillas `basic`, `assignable` y `security_groups`, así que ya admiten roles y grupos de seguridad.

Comprobaciones hechas:
- se crearon las tablas `ext_actividades`, `ext_actividades_audit`, `ext_alumnos` y `ext_alumnos_audit`;
- los módulos están en las pestañas del sistema;
- las vistas de lista y edición cargan con las etiquetas en castellano.

### 4. Pruebas automáticas

`SuiteCRM/pruebas/ejecutar_pruebas.sh` ejecuta `prueba_alumnos.php`. Resultado: **5/5 correctas**.
1. Se compone el nombre completo y se normaliza el código.
2. Se rechaza un segundo alumno activo con el mismo código.
3. La auditoría guarda el cambio de curso (1P → 2P) con su autor. Esto comprueba en la práctica el mecanismo de **D-09**, que es gratuito y forma parte del núcleo de SuiteCRM.
4. Tras el borrado lógico, el código se puede reutilizar.

## Observaciones

- **Juego de caracteres:** SuiteCRM crea las tablas en `utf8mb3`, no en el `utf8mb4` del diseño físico (5.4.1). Hay que configurar la colación de la conexión (`dbconfigoption`) o cambiar el texto de la memoria.
- **Interfaz de SuiteCRM 8:** los módulos propios no están en el mapa de nombres de la interfaz nueva (`module_name_map`). SuiteCRM usa entonces el nombre legacy y deja un aviso en el log. Falta comprobarlo en el navegador y, si hace falta, añadir la extensión `ModuleNameMap` al paquete.
- **Errores de validación:** los hooks rechazan el guardado lanzando una excepción. Falta ver cómo muestra el mensaje la interfaz de SuiteCRM 8 y, si sale un error genérico, buscar otra forma de avisar al usuario.
- **WSL se apaga por inactividad:** al volver a arrancar, MariaDB tarda unos segundos; la primera orden puede fallar con «Could not connect to the database».

## Pendiente (en orden de dificultad creciente)

1. Revisar los dos módulos en el navegador: crear, editar, buscar y ver el registro de cambios de un alumno.
2. **Grupos** (`ext_grupos`): primera relación uno a muchos con Actividades (`actividad_id`), con un subpanel de grupos en la actividad y el campo `plazas > 0`.
3. **Personas autorizadas** en `contacts`: campo `relacion_c` con una extensión de vardefs en `custom/Extension/modules/Contacts/`.
4. **Autorizaciones** (alumno–contacto, vigencia, OCL01) e **Inscripciones** (alumno–grupo, D-08).
5. **Sesiones** (grupo, fecha y horas; OCL07) y **monitores asignados** (`ext_grupos_users`, relación muchos a muchos con `users`).
6. **Asistencias**: unicidad por alumno y sesión (OCL03, con columna generada e índice único), auditoría y prueba P03.
7. **Entregas**: hook OCL02 (autorización vigente; bloqueo y escalado) y OCL04, pruebas P04 y P05.
8. **Incidencias, actuaciones y comunicaciones**: OCL05 y OCL08, pruebas P06 y P07.
9. **Roles y grupos de seguridad** (monitor, coordinación, administración, dirección; OCL06, P08) y **workflows** de aviso y escalado (RF05 y RF06).
10. Pruebas de concepto del apartado 1.2.5 con SuiteCRM. Las de los otros CRM se harán más adelante.
11. Actualizar la memoria con la implementación cuando haya más módulos.
