# Decisiones (Week 6)

Continúa la numeración de `trabajo_en_curso/week5/DECISIONES.md`. Si una decisión corrige otra, lo dice expresamente («corrige D-NN»).

---

## D-08 · La inscripción vincula alumno y grupo

- **Problema:** la memoria (1.2.7) dice que una inscripción vincula alumno y **grupo**; el caso de uso CU02 habla de las inscripciones de la **actividad**.
- **Opciones:** (a) inscripción en la actividad; (b) inscripción en el grupo, con la actividad obtenida a través del grupo.
- **Decisión:** (b).
- **Justificación:** una actividad puede tener varios grupos con horarios y monitores distintos, y la lista de una sesión solo debe contener a los alumnos de su grupo. La lista por actividad sigue siendo posible.
- **Cambios aplicados:** diseño conceptual, lógico y físico del capítulo 5 (`ext_inscripciones.grupo_id`).
- **Validación:** **pendiente de confirmar con la directora** (era una de las preguntas abiertas de la Week 5). Si se confirma, conviene ajustar el texto de CU02.

## D-09 · Correcciones de asistencia mediante la auditoría de SuiteCRM

- **Problema:** OCL03 exige un único registro de asistencia por alumno y sesión, y la regla R07 pide conservar el historial de las correcciones.
- **Opciones:** (a) una entidad propia de historial de asistencia; (b) un único registro por alumno y sesión con la auditoría de campos de SuiteCRM (`ext_asistencias_audit`).
- **Decisión:** (b).
- **Justificación:** cumple las dos reglas sin duplicar datos y usa un mecanismo que la plataforma ya ofrece y que también sirve para autorizaciones, entregas e incidencias.
- **Cambios aplicados:** capítulo 5 (5.2, 5.4.3) y diagrama físico.
- **Validación:** pendiente de confirmar con la directora; se comprobará en la prueba P03.

## D-10 · Criterio eliminatorio «gratuito y de código abierto» en la selección del CRM

- **Problema:** la matriz provisional (Tabla 3) trataba el coste y la licencia como un criterio más (10 %) y solo comparaba tres plataformas.
- **Decisión:** lista larga de 9 CRM; filtro eliminatorio (licencia aprobada por la OSI, sin coste por usuario, autoalojable); matriz de 6 criterios sobre la lista corta (SuiteCRM 8, Odoo Community, EspoCRM, CiviCRM), en la que «Comunidad y documentación» sustituye a «Coste y licencia»; análisis de sensibilidad.
- **Justificación:** lo pidió el estudiante (23/11/2026) y encaja con el presupuesto (3.1.1) y con RNF02.
- **Resultado:** SuiteCRM 4,00; EspoCRM 3,80; Odoo Community 3,75; CiviCRM 3,50. Con pesos iguales, SuiteCRM sigue primero.
- **Validación:** las notas son documentales; se confirman con las pruebas de concepto del apartado 1.2.5 de la memoria (equivalen al guion PC01–PC07 de `Docu_Parcial/01_Analisis_y_preparacion.docx`, que la memoria no recoge). Por decisión del estudiante (23/11/2026), las pruebas con los CRM distintos de SuiteCRM se harán más adelante.

## D-11 · Detalles del modelo de datos

- La autorización es una entidad asociativa entre alumno y persona autorizada.
- Las personas autorizadas reutilizan `contacts` del núcleo (campo `relacion_c`); los usuarios, `users`.
- El estado «vencida» de una autorización se calcula con las fechas; solo se guarda activa/revocada.
- No se declaran claves ajenas en la base de datos (convención de SuiteCRM); hay un índice en cada columna de clave ajena.
- OCL03 y OCL04 se implementan con índices únicos sobre columnas generadas que valen nulo cuando el registro está borrado (borrado lógico).
- Los diagramas de base de datos (figuras 6–8) van en página apaisada (`sidewaysfigure`) para que se puedan leer.

## D-12 · Correcciones de la directora (29/11/2026)

- **Problema:** la directora pidió no anticipar SuiteCRM antes de describir el proceso de selección, desarrollar el establecimiento de criterios y los candidatos del mercado («es lo más importante del TFG»), explicar qué es MariaDB y por qué se usa, y explicar la implementación y qué se hace para que se cumplan los RF. Sobre el diseño anotó «acabado y bordado».
- **Decisión y cambios aplicados:**
  - 5.1 reescrito: el orden es planteamiento, establecimiento de criterios (origen, pesos razonados y escala 1/3/5 por criterio), candidatos (cómo se formó la lista y una descripción de cada uno), filtro eliminatorio, evaluación y adecuación. Candidatos y matriz en orden alfabético; SuiteCRM no aparece como elegido hasta el resultado. Figura 5 regenerada sin el resultado.
  - 5.4.1 «Sistema gestor: MariaDB» (qué es y por qué) y 5.4.2 «Tipos de datos». Referencias [53] y [54].
  - Capítulo 6 nuevo, «Implementación» (entorno, organización del código, cumplimiento de RF01–RF09 con su estado, verificación, desviaciones). Sostenibilidad pasa a ser el capítulo 7.
  - El diseño (5.2–5.4) no se ha tocado, porque la nota de la directora es positiva.

## D-13 · Pulido del diseño (29/11/2026)

- **Motivo:** la directora quiere el diseño, que es el grueso del TFG, lo más perfeccionado posible.
- **Cambios:**
  - Tabla de clases del modelo conceptual con los requisitos de cada una.
  - Restricciones de diseño RD01–RD08, que la especificación no recogía, cada una con su mecanismo físico.
  - Se explica la redundancia deliberada de `ext_entregas` (alumno y receptor junto a la autorización), garantizada por RD07; antes el texto afirmaba una 3FN estricta que no se cumplía.
  - OCL06: el mecanismo pasa a ser los permisos más un informe de control, porque un hook al guardar el usuario no detecta que se le retire el último grupo.
  - `utf8mb4` / `utf8mb4_unicode_ci` fijados con `dbconfigoption` (`charset`, `collation`).
  - Enumeraciones como `VARCHAR(100)`, igual que en la implementación.
  - Tablas nuevas de índices por consulta frecuente y de campos auditados; HTTPS.
  - Anexo A con el diccionario de datos completo.
  - Las citas a «R07» (regla del documento de análisis, no definida en la memoria) se sustituyen por RF03 y RF07.
  - Figura 8 actualizada.
