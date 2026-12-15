# Acceso de CLIENTES externos a SICPRO

Perfil `Cliente` de sólo lectura, limitado a los proyectos/subproyectos que se le asignen, con acceso únicamente a Reportería (reporte de Adquisiciones) y Cronograma Valorado.

## Specs

- **S1** — "vamos a crear un perfil CLIENTES con accesos que solo va a tener acceso a REPORTERIA Y CRONOGRAMA VALORADO pero solo del proyecto o subproyecto especifico".
  El rol `Cliente` sólo recibe: `proyectos.ver`, `proyectos.cronograma.ver`, `reporteria.ver`, `reporteria.adquisiciones.ver`. No recibe permisos de adquisiciones, presupuesto, caja, gerencia, agenda, marketing, proformas, jp_limpieza ni sistema.
- **S2** — "el usuario se creo y se le asigna el perfil pero aqui es donde se debe asignar el proyecto o subproyecto pero esta opcion solo debe aparece cuando se escoga el perfil CLIENTE".
  En el formulario de usuario (alta y edición) aparece un bloque "Acceso a proyectos" únicamente cuando el perfil seleccionado es `Cliente`; con `Cliente` es obligatorio al menos un proyecto, y cada fila puede llevar subproyecto opcional (vacío = proyecto completo). Al cambiar a otro perfil se borran las asignaciones.
- **S3** — "en CRONOGRAMA VALORADO hay que olcultar la tabla del final que muestra los valores de CONTEMPLADO y EJECUTADO el CLIENTE no necesita verlo".
  El bloque `<tfoot>` de totales (presupuesto / contemplado / ejecutado / pendiente de ejecución) no se renderiza para `Cliente`. Se ocultan además los controles de escritura (Agregar Actividad, edición de semanas, borrado) porque el perfil es de sólo lectura.
- **S4** — "cuando sea este perfil ocultar los modulos al que no tiene el acceso".
  Cada tarjeta del inicio se muestra según su permiso: Gerencia `gerencia.ver`, Operativo `proyectos.ver`, Comunicación `solicitudes.ver`, Marketing `marketing.ver`, Administrativo `administrativo.ver`, Agenda `agenda.ver`, Proformas `proformas.ver`, Reportes `reporteria.ver`, Sistema `sistema.ver`.
- **S5** — "como CRONOGRAMA VALORADO esta dentro de operativo->proyectos propios/proyecto operativos->nombre del proyecto hay que olcultar los otros items que no tenga accesos".
  En el menú del proyecto sólo ve Cronograma Valorado; Información General, Adquisiciones y Presupuesto quedan ocultos para `Cliente`. El listado de proyectos se filtra a los asignados y no muestra "Agregar Proyecto".
- **S6** — (decisión L2) "ambos el cliente puede tener solo proyecto o proyecto + subproyecto y se filtra por subproyecto cuando este este asignado".
  Pivote `usuario_proyectos(usuario_id, proyecto_id, subproyecto)` con `subproyecto` vacío = proyecto completo. El filtro por subproyecto se aplica donde el dato existe: reporte de Adquisiciones (`adquisiciones.subproyecto`). `cronograma`, `rubro_cronogramas` y `presupuesto_proyecto` no tienen subproyecto, así que el Cronograma Valorado es siempre a nivel proyecto.
- **S7** — (decisión L2) "solo adquisiciones".
  En Reportería el `Cliente` ve únicamente la tarjeta Adquisiciones; gasolina, solicitudes/resposiciones y caja quedan fuera. El reporte se fuerza a sus proyectos y, si tiene subproyectos asignados, a esos subproyectos; se bloquean `GENERAL`, `global` y `comparativo` (agregan datos de otros proyectos).
- **S12** — (cambio de requerimiento, L8) En el reporte el Cliente ve todas las variantes de `tipo_reporte` menos `comparativo` (vacío, Administrativo, Operativo, Global; Global por defecto), y el selector de subproyecto se carga con los subproyectos del proyecto cuando tiene el proyecto configurado.

- **S11** — (bugs de la vista del cronograma, L7) La vista del Cronograma Valorado debe compilar completa (sin directivas Blade impresas como texto y con las semanas en la cabecera); el Cliente no ve el modal "Agregar Actividades", no tiene links de edición por semana, y sí puede exportar el cronograma a PDF de su proyecto (sin totales), mientras que un proyecto ajeno sigue en 403.

- **S10** — (cambio de requerimiento, L6) El Cliente no ve el campo "Costos indirectos %" ni la línea "Total General" al final del reporte; no ve la campanita de notificaciones; y sí puede abrir los PDF de documentos que enlaza su reporte (mano de obra, orden de trabajo de contratista, recepción), con el mismo alcance por proyecto y subproyecto del reporte.

- **S9** — (cambio de requerimiento, L5) El reporte del Cliente es siempre la variante consolidada de SU proyecto: el select `tipo_reporte` se muestra con la única opción `global` (antes estaba oculto), `global` se acepta cuando el `proyecto` pedido es uno de los asignados, y `comparativo` se rechaza. Si el Cliente tiene un solo proyecto asignado, el proyecto no se elige: se muestra fijo (`disabled` + input oculto), y lo mismo con el subproyecto cuando su pivote tiene uno solo.

- **S8** — (decisión L2) "Normalizar todos los roles".
  Las tarjetas del inicio, del menú del proyecto y de Reportería se rijen por permiso. Efecto conocido y aceptado: `Operativo` deja de ver la tarjeta Reportes (hoy es un enlace muerto) y conserva su acceso real al menú del proyecto mediante permisos explícitos `proyectos.informacion.ver`, `proyectos.adquisiciones.ver`, `proyectos.presupuesto.ver`, `proyectos.cronograma.ver`.

- **S13** — (cambio de requerimiento, L14) "en accesos clientes que hicimos en reporte adquisiciones faltan campos como selector proveedores, productos, cargos hay que mostrarlos".
  El Cliente ve los selectores Proveedores, Productos y Cargos en la pantalla del reporte de Adquisiciones y `datos-filtro-reporte-adquisiciones` le devuelve las mismas listas que a los perfiles internos; el alcance por proyecto y subproyecto del reporte no cambia.

- **S14** — (cambio de requerimiento, L15) "mostrar las facturas cargadas a las adquisiciones... en reporte adquisiciones global cuando se hace click en los items se despliega un modal que lista y al final colocar este enlace con la factura cargada solo si existe y validar porque se borrar solas del sevidor".
  El modal de detalle del reporte global agrega la columna `Factura` con el número de factura de cada adquisición y el enlace a la imagen cargada solo si el archivo existe en el servidor. El enlace pasa por `reporte.adquisiciones.factura`, que aplica el mismo alcance por proyecto/subproyecto del Cliente y redirige a la URL firmada. La purga diaria `files:delete-old` deja de borrar los archivos referenciados por `adquisiciones.archivo` y solo elimina huérfanos con más de 90 días (L17).

- **S15** — (cambio de requerimiento, L16) "ahora con el resto de reportes que mustre tambine colocar la factura".
  Donde el reporte de Adquisiciones ya muestra la columna `factura` (variantes operativo/administrativo en pantalla y su PDF) el número es enlace a la imagen solo si el archivo existe en el servidor, con la misma regla y la misma ruta `reporte.adquisiciones.factura` de S14. El Excel conserva el número sin enlace; global, comparativo y gasolina no tienen esa columna y no cambian.

## Tasks

| ID | Spec | Ruta | Commit |
| --- | --- | --- | --- |
| T1 | S1, S6 | Migración `usuario_proyectos`, relaciones y helpers en `User` / `Proyecto` | 5c4b0d63 |
| T2 | S1, S8 | Permisos nuevos + rol `Cliente` en seeders | 5c4b0d63 |
| T3 | S1, S6, S7 | `ProyectoPolicy` + `can:view,proyecto` en rutas + bloqueo de escritura | 48b4d12c |
| T4 | S2 | Formulario de usuario: bloque condicional, validación y sync del pivote | bdd02585 |
| T5 | S4 | Tarjetas del inicio por permiso | 3b203cf3 |
| T6 | S5 | Listado y menú del proyecto filtrados | 3b203cf3 |
| T7 | S3 | `tfoot` del Cronograma Valorado oculto para `Cliente` | 3b203cf3 |
| T8 | S7 | Alcance del reporte de Adquisiciones (pantalla, ajax y PDF/Excel) | 3b203cf3 |
| T9 | S1-S8 | Tests de feature y actualización de los existentes | acd84cb3 |
| T10 | S14, S15 | Enlace de factura en modal global, preview y PDF del reporte de adquisiciones | 78a654d9 |

## Log

**L1** — Pedido original, textual:

> hola quiero que me ayudes con algo, vamos hacer un acceso para clientes externos a sicpro, la idea es la siguiente vamos a crear un perfil CLIENTES con accesos que solo va a tener acceso a REPORTERIA Y CRONOGRAMA VALORADO pero solo del proyecto o subproyecto especifico, el usuario se creo y se le asigna el perfil pero aqui es donde se debe asignar el proyecto o subproyecto pero esta opcion solo debe aparece cuando se escoga el perfil CLIENTE y en CRONOGRAMA VALORADO hay que olcultar la tabla del final que muestra los valores de CONTEMPLADO y EJECUTADO el CLIENTE no necesita verlo. y cuando sea este perfil ocultar los modulos al que no tiene el acesso y otra cosa como CRONOGRAMA VALORADO esta dentro de operativo->proyectos propios/proyecto operativos->nombre del proyecto hay que olcultar los otros items que no tenga accesos, primero el plan luego codeamos

**L2** — Decisiones del humano (respuestas al plan):

- Proyectos por usuario: "Varios proyectos (multiselección)".
- Subproyecto: "ambos el cliente puede tener solo proyecto o proyecto + subproyecto y se filtra por subproyecto cuando este este asignado".
- Reportería: "solo adquisiciones".
- Roles existentes: "Normalizar todos los roles".

**L3** — Evidencia del modelo de datos (relevamiento):

- No existe pivote usuario–proyecto; `Proyecto` no tiene relación con usuarios.
- `subproyecto` es `string` nullable en `adquisiciones`, `mano_obra`, `contratistas`; `cronograma`, `rubro_cronogramas` y `presupuesto_proyecto` no lo tienen.
- `proyectos`, `cronograma` y `reporteria` no tienen middleware de permisos; sólo `sistema.*`. Ocultar en pantalla no protege la URL.
- `resources/views/home.blade.php` sólo protege 4 de 9 tarjetas.
- Los hijos del catálogo de proyectos son "Proyectos Propios" y "Proyectos Particulares" (no existe "Proyectos Operativos").

**L4** — Hallazgos y decisiones de implementación:

- `can:view,proyecto` deniega a todos los perfiles salvo Administrador en las rutas cuyo controlador no type-hintea `Proyecto $proyecto`: el parámetro llega como id crudo, Gate no resuelve la policy y el único camino que queda es el bypass de `Gate::before`. Se reemplazó por el middleware `acceso.proyecto` (`App\Http\Middleware\AutorizarAccesoProyecto`), que resuelve el modelo y consulta la misma policy. Regresión pinneada en `tests/Feature/AccesoProyectoTest.php`.
- El perfil Cliente no puede escribir nada: middleware `cliente.solo.lectura` bloquea todo método no-GET en los grupos de adquisiciones, presupuesto y cronograma, y `abort_if` en las pantallas de edición GET y en `proyecto.create`/`proyecto.store`. También se bloqueó `proyecto.download.files` (POST con ruta de archivo arbitraria del bucket) para no abrir una vía de exfiltración externa.
- El reporte de Adquisiciones se acota en `App\Support\ReporteAdquisicionesCliente`: proyecto asignado obligatorio, subproyecto asignado cuando el pivote no tiene fila de proyecto completo, y `global`/`comparativo` rechazados. Se aplica en la pantalla (ajax), en `obtener_detalle` y en el PDF/Excel.
- Cada reporte tiene su permiso (`reporteria.adquisiciones.ver`, `.gasolina.ver`, `.solicitudes.ver`, `.caja.ver`) y cada sección del menú del proyecto también (`proyectos.informacion.ver`, `.adquisiciones.ver`, `.presupuesto.ver`, `.cronograma.ver`). `Operativo` pasa de 4 a 8 permisos para conservar el acceso real que ya tenía a esas pantallas.
- El Excel queda cerrado para el Cliente (el reporte se publica en PDF) y los desplegables de proveedores/productos/cargos le devuelven listas vacías: ambos son controles del documento `odd/propuestas/portal-clientes.md` (seccion 4). Del mismo documento se ocultan al Cliente el select "Tipo reporte" (global/comparativo) y "Proyecto 2".
- Verificacion: `php artisan test` → 306 pasaron, 0 fallaron, 1224 aserciones (2 avisos de deprecacion preexistentes de PHP 8.5 en `config/database.php`).
- Despliegue (PENDIENTE del humano, no ejecutado por el agente): `php artisan migrate --path=database/migrations/2026_10_17_000000_create_usuario_proyectos_table.php` y luego `database/scripts/2026_10_17_acceso_clientes.sql`. **No** correr `db:seed --class=RoleTableSeeder`: la base viva no coincide con el seeder y cambiaria el acceso de cuatro roles de golpe (memoria `sicpro/rbac/seeder-vs-base-viva`). Despues del script: `php artisan permission:cache-reset`.
- `public/js/user_scripts.js` publicado con `npm run dev` (sincronizado: `diff -r resources/js public/js` limpio).


**L5** — Correcciones pedidas por el humano mientras probaba:

> dos cosas veo que no estas usando la url de laragon si no que estas levantando en otro puerto y no deberia ser asi, y segundo algo que me di cuenta y es que cuando el cliente tenga sub proyecto no deberia darle la opcion de seleccionar el proyecto es decir debe cargar directamente el proyecto y sub proyecto sin poder cambiar y tambien veo que esta oculta el tipo reporte pero si debe estar solo con la opcion de global los demas hay que ocultarlos. hagamos esas correciones

- Entorno: el server de prueba en 8090 se apagó; la app se usa en `http://sicpro.test` (Apache de Laragon). El MySQL que corre sobre 3306 es un proceso levantado por el agente sobre el datadir de Laragon porque Laragon no lo tenía iniciado; para que lo administre Laragon hay que bajar ese proceso y darle Start en Laragon.
- Incidente de diagnóstico: dos 403 consecutivos al probar por curl se debían a que la shell de Windows corrompía los acentos del subproyecto enviado, no a la app. La comparación estricta se mantiene.
- Verificación con datos reales (usuario `cliente1`, proyecto 17 con un subproyecto): página con proyecto y subproyecto fijos, `tipo_reporte` sólo `Global`, y POST de `global` devuelve 200, `success: true`, 4 filas y totales.
- Suite: 323 tests, 1381 aserciones, 0 fallos.

**L6** — Pedido textual:

> listo vamos puliendo, ocultemos el campo que esta al final COSTOS INDIRECTOS % y TOTAL GENERAL, tambien ocultemos la campanita de notificaciones, y dale permisos para que el rol cliente pueda ver los PDF ya que en los reportes hay link que hace eso y me salio 403.

- `#form-reporte` lleva `data-es-cliente`; `reportes_scripts.js` saltea el bloque de costos indirectos y total general cuando vale `1`.
- `partials/header_page.blade.php` no incluye `partials.notificaciones` para el perfil Cliente.
- `GenerarPdfController::autorizarDocumento($proyectoId, $subproyecto)` valida el pivote; se aplicó a `pdf.recepcion`, `pdf.planificacion.mano.obra` y `pdf.orden.trabajo.contratista`, que dejaron de estar cerrados con `no.cliente`. El mismo guard cubre la ruta `pago.mano.obra`, que llamaba al mismo método y no estaba protegida.
- Verificado con el usuario real: recepción de su subproyecto 200 `application/pdf`; recepción de otro proyecto 403; contratista del mismo proyecto pero otro subproyecto 403.
- Suite: 329 pasan, 1 falla transitoria por corte de conexión de MySQL local (`2006 server has gone away`) que pasa aislada; las variables del servidor son holgadas (packet 512MB, timeouts 28800), así que es ruido de la máquina bajo carga, no del código.

**L7** — Pedido textual:

> ok ahora mira cronograma valorado hay errores en la vista

- Causa raíz: en `resources/views/cronograma/index.blade.php` quedó un `@php($solo_lectura = ...)` en línea y más abajo dos bloques `@php ... @endphp`. `BladeCompiler::storePhpBlocks()` usa `/(?<!@)@php(.*?)@endphp/s`: el `@php(` en línea se toma como apertura de bloque y se traga todo hasta el primer `@endphp`, dejando el resto del archivo sin compilar. Efecto visible: `@for`, `@unless` y el `{{-- --}}` salían como texto y la tabla del cronograma quedaba con 3 columnas en vez de 39.
- Fix: forma de bloque `@php ... @endphp`. Se verificó que ningún otro archivo de `resources/views` mezcla las dos formas.
- El botón "Exportar a PDF" del cronograma daba 403 al Cliente (el endurecimiento previo había cerrado todos los PDF por id): se quitó `no.cliente` de `pdf.export.cronograma` y `pdf.export.cronograma.actividades.dias`; siguen con `acceso.proyecto` y no muestran totales.
- El modal de alta de actividades ya no se incluye para el Cliente.
- Verificado en vivo (proyecto 17): página 200 sin directivas literales, 39 columnas, sin `tfoot`, sin links de edición, sin modal, con botón de PDF; PDF del cronograma 200 `application/pdf`; proyecto ajeno 403.
- Suite: 333 tests, 1420 aserciones, 0 fallos (sin corte de conexión en esta corrida).

**L8** — Pedido textual:

> vamos con otras modifcaciones, en TIPO de reporte deben estar todos excepto comparativo y cuando el cliente tiene configurado el proyecto deberia poder ver los subproyectos porque no les esta cargando en el selector.

- `tipo_reporte` del Cliente: vacío + Administrativo + Operativo + Global, con Global seleccionado; Comparativo sigue fuera (servidor lo rechaza con mensaje propio).
- Bug de la precarga: el ajax de subproyectos colgaba del `change` del `select` de proyecto, y para el cliente el proyecto es un `input` oculto, así que nunca se disparaba. Ahora el controlador pasa `$subproyectos_select` (todos los del proyecto si el pivote da proyecto completo, o sólo los permitidos) y la vista los renderiza; además el JS lee el proyecto del hidden cuando no hay select.
- Defecto encontrado por los tests: `proyectosPermitidos()` devolvía una fila por subproyecto, así que `count() === 1` fallaba con un proyecto y varios subproyectos y la precarga quedaba vacía. Ahora devuelve ids distintos (`distinct()`).
- Verificado en vivo (usuario 9, proyecto 15 con proyecto completo): `tipo_reporte` con las 4 opciones y Global seleccionado; selector de subproyecto precargado con los subproyectos del proyecto; POST `global` sin subproyecto → 200/4 filas; POST `operativo` con subproyecto → 200/1 fila; `comparativo` → 403 con mensaje.
**L9** — Cierre y commits:

- Suite completa: **340 tests, 1449 aserciones, 0 fallos** (`php artisan test`, 3m57s, exit 0).
- El trabajo quedó en cinco unidades revisables sobre `sicpro-laravel`:
  1. `5c4b0d63` feat(rbac): rol Cliente, pivote, permisos y script de despliegue.
  2. `48b4d12c` feat(security): policy, middleware de acceso y bloqueo de escritura.
  3. `3b203cf3` feat(reports): reportería y cronograma acotados, menúes por permiso.
  4. `bdd02585` feat(users): asignación de proyectos en el formulario de usuario.
  5. `acd84cb3` test(clientes): cobertura end to end de la feature.
- El review nativo quedó pendiente en su momento por `lens_context_budget_exceeded`; con los commits ya se puede revisar candidato por candidato (`base-ref HEAD~1 --committed-only`).
- `odd/propuestas/` sigue sin commitear: es el documento comercial previo, ajeno a este cambio.

**L10** — Review nativo del commit de seguridad (`48b4d12c`, linaje `review-d2b37b11f4d4a240`):

- Riesgo alto, lentes `review-risk` y `review-reliability`. Resultado final: **aprobado** con una corrección acotada de 4 líneas de diff.
- Hallazgo **CRÍTICO R1-001** (confirmado por el refuter): la ruta `proyecto.edit` es GET, así que `cliente.solo.lectura` no la frenaba y el Cliente podía abrir el formulario interno de edición del proyecto (el PUT sí estaba bloqueado). Se reemplazó por `no.cliente` en `edit` y en `update`; el validador dirigido dio por buena la corrección.
- Hallazgo **advisory R3-001** (no bloqueante, informativo): ese commit no trae tests propios; la cobertura del borde de acceso vive en el commit `acd84cb3`. Se deja como trabajo posterior, no reabre el review.
- El commit enmendado del worktree de review (`43afddc9`) no es el del branch: la corrección entra al branch como commit propio.

**L11** — Review nativo del commit de reportería (`3b203cf3`, linaje `review-3c2af7c46fb10b4b`): **detenido por un falso positivo documentado**.

- Riesgo medio, lente `review-risk`. El revisor marcó **CRÍTICO** `R1-cliente-global-pdf-export-regression`: afirmó que el nuevo `abort_if(esCliente)` de `GenerarPdfController:836` (variantes `operativo`/`global`/`balance`) bloquea el export del reporte que el Cliente tiene preseleccionado en `global`.
- **Es falso**: ese `abort_if` vive en `exportarReporteJPLimpieza` (ruta `/exportar-reporte/{tipo}`), enlazada únicamente desde `resources/views/jp_limpieza/reportes/adquisiciones.blade.php`, pantalla que el Cliente no puede abrir (módulo cerrado con `no.cliente`). El export del Cliente usa `pdf.reporte.adquisiciones` (`/generar-pdf/reporte/{tipo}`), permitido para `global`/`operativo`/`administrativo`.
- Prueba empírica con `cliente1` (proyecto 15): `POST /generar-pdf/reporte/pdf` con `tipo_reporte=global` → **200, `application/pdf`, 151913 bytes**.
- Se presentó una corrección de aclaración (6 líneas de comentario en el guard de JP Limpieza). El validador dirigido la **rechazó** porque no cambia comportamiento, y dejó el linaje en `escalated`/detenido. Su nota de seguimiento admite la otra vía: "prueba de que el reporte del cliente usa `pdf.reporte.adquisiciones`", que es justamente la evidencia de arriba. No se abre JP Limpieza al Cliente ni se toca el guard para satisfacer un hallazgo incorrecto.
- El worktree `C:/laragon/sicpro-review` se elimina: no se sigue la ruta de reparación del linaje.

**L12** — Reviews de los commits de formulario y de rol/permisos:

- `bdd02585` (formulario de usuario), linaje `review-790190f7236b6780`, lente `review-risk`: **aprobado sin hallazgos** en la primera pasada.
- `5c4b0d63` (rol y permisos), linaje `review-d7464399eb4ada51`, lente `review-risk`: **aprobado** tras una corrección de 6 líneas de diff. Hallazgo CRÍTICO `R1-001`: el comodín `reporteria.%` en el seeder de Gerencial "otorga también `reporteria.financiero.ver`". El hecho es incorrecto (el `whereNotIn` lo excluye), pero la inquietud de fondo es válida: un comodín concede permisos **futuros** sin revisión. Se reemplazó por una lista explícita de los cinco permisos de reportería, sin cambiar el acceso actual de Gerencial.
- El worktree `C:/laragon/sicpro-review` se eliminó entre reviews y se recrea por commit.

**L13** — Review del commit de tests (`acd84cb3`, linaje `review-2797fb1c121ff7b7`): **detenido por un segundo falso positivo**.

- Lente `review-reliability`. El revisor marcó **BLOCKER** `R3-001`: dice que `AccesoClienteTest:644` afirma que la página de Gerencial contiene "Proyecto 2" sin crear ese proyecto, y que por eso el test falla siempre.
- **Es falso**: "Proyecto 2" es la **etiqueta** del selector del reporte comparativo (`resources/views/reportes/adquisiciones.blade.php:181`), que está dentro de `@unless (auth()->user()->esCliente())`. El Cliente no la ve (`assertDontSee` pasa) y Gerencial sí (`assertSee` pasa). La suite completa en verde (340 tests) es la prueba directa de que el test no falla.
- No se presentó corrección: habría implicado reescribir una aserción correcta. El linaje queda detenido con esta evidencia.
- Balance de los cinco reviews: `48b4d12c` aprobado (con corrección real), `bdd02585` aprobado sin hallazgos, `5c4b0d63` aprobado (con corrección real), `3b203cf3` y `acd84cb3` detenidos por hallazgos que la evidencia desmiente.

**L14** — Pedido textual:

> hola quiero que ayudes con unas cosas, en accesos clientes que hicimos en reporte adquisiciones faltan campos como selector proveedores, productos, cargos hay que mostrarlos, empecesmo por este luego te digo que mas hay que hacer

- Se quita el `@unless (auth()->user()->esCliente())` que ocultaba los tres selectores en `resources/views/reportes/adquisiciones.blade.php` y el corte que devolvía listas vacías al Cliente en `ReporteriaController::filtroReportesAdquisiciones`. El alta de opciones ocurre por el mismo ajax de siempre (`select[name=tipo]` → `datos-filtro-reporte-adquisiciones`), sin cambios de JS.
- Tests: `test_datos_filtro_cliente_y_gerencial_reciben_las_listas` (antes esperaba listas vacías) y `test_pagina_reporte_oculta_bloques_internos_al_cliente` ahora afirman que el Cliente ve `Proveedores`, `Productos`, `Cargos` y sus `<select>`. RED observado antes del fix; ambos en verde después.
- Suite completa: 340 tests, 1455 aserciones, 0 fallos.

**L15** — Pedido textual:

> lo siguientes es mostrar las facturas cargadas a las adquisiciones, la idea es que al generar los reportes estos puedar tener su factura que fue cargada en la adquisicion que es una imagen y tiene su numero ingresado, en reporte adquisiciones global cuando se hace click en los items se despliega un modal que lista y al final colocar este enlace con la factura cargada solo si existe y validar porque se borrar solas del sevidor.

- Causa de ``se borran solas'': `App\Console\Commands\DeleteOldFiles` (`files:delete-old`, programado diario en `app/Console/Kernel.php`) borraba **todos** los archivos de `adquisiciones` con más de 7 días, incluidas las facturas vigentes. Ahora saltea los archivos referenciados por `adquisiciones.archivo` y solo purga huérfanos.
- Modal de detalle (`ReporteriaController::htmladquisiciones`): nueva columna final `Factura`. Si `adquisiciones.archivo` está cargado y el archivo existe en `digitalocean`, muestra el número de factura enlazado a `reporte.adquisiciones.factura`; si falta la imagen muestra solo el número, sin enlace; si no hay nada, celda vacía.
- `ReporteriaController::facturaAdquisicion` + ruta `GET /reportes/adquisiciones/{adquisicion}/factura`: 404 si no hay factura o no existe el archivo, 403 si el Cliente no tiene ese proyecto/subproyecto (`ReporteAdquisicionesCliente::permiteAdquisicion`), y redirect a la URL firmada de DigitalOcean.
- Tests nuevos: `tests/Feature/FacturaReporteAdquisicionesTest.php` (modal solo enlaza si el archivo existe; alcance del Cliente en la descarga; purga conserva facturas referenciadas). RED observado antes del fix; 3 en verde después.
- Suite completa: 343 tests, 1473 aserciones, 0 fallos.
- Verificación independiente (`gentle-ai-verify`, `Risk: item 2`): S13 y S14 **MET**; pruebas propias sobre listas iguales a Gerencial, escape HTML del número, enlace solo con archivo existente, matriz 403/404 de la ruta de factura y purga de huérfanos. Advisory no bloqueante: una adquisición fuera de alcance sin `archivo` responde 404 antes de chequear el alcance (oráculo de existencia menor).

**L16** — Pedido textual:

> ok ya lo pruebo despues ahora con el resto de reportes que mustre tambine colocar la factura

- Alcance: variantes operativo/administrativo del reporte de Adquisiciones (pantalla y PDF), que son las que muestran la columna `factura`. Excel conserva el número sin enlace (hoja de cálculo, sin sesión para la ruta); global y comparativo no listan adquisiciones; gasolina no muestra la columna y queda fuera.
- Una sola fuente para la existencia: `Adquisicion::urlFactura()` resuelve el enlace con una lista única de archivos de DigitalOcean por request (sin un HEAD por fila) y devuelve null si el archivo no está. La usa el modal (S14), el preview (`factura_url` en la respuesta) y el PDF.
- Implementado en `Adquisicion::urlFactura()` (lista memoizada por request, reset al inicio de `dataReporteAdquisiciones`), `ReporteriaController` (`celdaFactura` y `factura_url` solo en la rama materiales/servicios), `resources/js/reportes_scripts.js` (+ `public/js` recompilado con `npm run dev`, `diff -r` limpio) y `resources/views/pdf/reporte_adquisiciones.blade.php`.
- Tests: 5 nuevos en `FacturaReporteAdquisicionesTest` (preview expone `factura_url` solo con archivo existente; global/comparativo no lo exponen; PDF enlaza solo si existe; una sola lista de archivos por request; Excel conserva el número sin enlace). RED observado antes del fix.
- Suite completa: 346 tests, 1495 aserciones, 0 fallos.
- Verificación independiente (`gentle-ai-verify`, `Risk: item 3`): S15 y S14 **MET**; una sola llamada a `allFiles` sin `exists` por fila, `factura_url` solo en la rama materiales/servicios no-global, PDF condicional, JS sincronizado, Excel con número sin hipervínculo y consumidores no pedidos (gasolina, totales, Excel) idénticos a la base.

**L17** — Pedido textual:

> ok ahora en este proyecto hay una tarea programada que se encarga de borrar las facturas a los 7 u 8 dias hay que aumentar a 90 dias.

- `App\Console\Commands\DeleteOldFiles` (`files:delete-old`): el umbral de antigüedad de los huérfanos pasa de 7 a 90 días (los archivos referenciados por `adquisiciones.archivo` siguen sin borrarse nunca). Test actualizado con huérfana de 10 días que se conserva y huérfana de 100 días que se borra; RED observado con el umbral viejo.
- Suite completa: 348 tests, 1503 aserciones, 0 fallos.
