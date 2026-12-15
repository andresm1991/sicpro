# Pantalla de roles: árbol completo de permisos (3 niveles) y permisos hoja de Gerencial

La pantalla `sistema.roles.edit` renderiza solo dos niveles del árbol de permisos
(raíces + hijos directos). Los permisos hoja (nivel 2) no se muestran, no se pueden
marcar y `syncPermissions` los borra al guardar el rol. Gerencial quedó sin esos
permisos hoja y por eso recibe 403 en `/sistema/usuarios` y en las acciones que
exigen un permiso hoja.

## Specs

- **S1** — "los permisos no esta funcionando bien, por ejemplo entre con un usuario con perfil gerencial que tiene todos los permisos pero cuando quise entrar a usuarios salio el error 403".
  La pantalla de edición de un rol muestra todos los permisos del catálogo, incluidos los de nivel 2 (hojas como `sistema.usuarios.ver` o `adquisiciones.editar`), con su estado actual, y al guardar el formulario no se pierde ninguno de los permisos que el rol ya tenía. Un rol al que se le marca `sistema.usuarios.ver` puede entrar a `/sistema/usuarios` y sin ese permiso sigue en 403.
- **S2** — Decisión: la causa raíz es la pantalla (`RoleController::edit` + `sistema/roles/edit.blade.php` solo arman dos niveles); se corrige la pantalla, no se agregan parches por ruta. `sistema.roles.*` sigue colgando de `sistema` como está y no se mueve ningún permiso de lugar.
- **S3** — Decisión: la base viva se repara con un script SQL idempotente (`INSERT IGNORE`, sin borrar nada) que le devuelve a Gerencial los permisos hoja que fija `RoleTableSeeder` (prefijos `adquisiciones.`, `caja.`, `contratistas.`, `mano_obra.`, `prestamos.`, `jp_limpieza.`, `sistema.` salvo `sistema.roles.*` y `reporteria.financiero.ver`). No se corre `db:seed --class=RoleTableSeeder`.

## Tasks

| ID | Spec | Ruta | Commit |
| --- | --- | --- | --- |
| T1 | S1, S2 | Árbol completo en `RoleController::edit` y `edit.blade.php`; guardar no pierde hojas | 3de22662 |
| T2 | S1 | Tests del árbol de 3 niveles, round-trip del formulario y 200/403 en `/sistema/usuarios` | 3de22662 |
| T3 | S3 | Script `database/scripts/2026_12_15_gerencial_permisos_nivel_2.sql` | 3de22662 |

## Log

**L1** — Pedido original, textual:

> vamo con lo siguiente los permisos no esta funcionando bien, por ejemplo entre con un usuario con perfil gerencial que tiene todos los permisos pero cuando quise entrar a usuarios salio el error 403.

**L2** — Evidencia del relevamiento (base local y código):

- `permissions` tiene 130 filas en 3 niveles: nivel 0 (11 módulos, `parent_id` null), nivel 1 (62 grupos/acciones) y nivel 2 (57 hojas, p. ej. `sistema.usuarios.ver..gestionar`, `adquisiciones.ver..eliminar`, `caja.ver..eliminar`, `jp_limpieza.adquisiciones.*`).
- `RoleController::edit` consulta `Permission::whereNull('parent_id')` y solo sus hijos directos; `edit.blade.php` recorre `module['children']`. `update()` hace `syncPermissions($permissionIds)` con lo enviado: las hojas del nivel 2 nunca viajan y se borran.
- Gerencial en la base local tiene 62 permisos: los 11 módulos, los grupos de nivel 1 y `sistema.roles.ver/gestionar`, pero **ninguna** hoja de nivel 2 (le faltan 57: `sistema.usuarios.ver..gestionar`, `sistema.configuracion.*`, `sistema.rubros.ver`, `adquisiciones.*`, `caja.*`, `contratistas.*`, `mano_obra.*`, `prestamos.*`, `jp_limpieza.*`, `sistema.proveedores/productos/inventario/clientes.*`).
- `routes/modules/sistema.php:36-44` exige `sistema.usuarios.ver/crear/editar/eliminar`; además `app/helpers.php:684`, `app/Models/User.php:169`, `AdministrativoController`, `AdquisicionController`, `TareaController`, `Solicitud` y varias vistas usan `can('adquisiciones.editar'|'adquisiciones.eliminar'|'caja.eliminar'|'agenda.editar'|'solicitudes.editar'|'jp_limpieza.*.editar')`. Todos esos son permisos hoja que Gerencial perdió.
- Ya existía `database/scripts/2026_10_19_gerencial_permisos_sistema.sql` con los `sistema.*` hoja de Gerencial: el script los otorgaba, pero cualquier guardado del rol desde la pantalla los volvía a borrar (por eso la base viva no los tiene).
- `RoleTableSeeder` define Gerencial con comodines (`adquisiciones%`, `caja%`, `contratistas%`, `mano_obra%`, `prestamos%`, `jp_limpieza%`, `sistema%`) menos `reporteria.financiero.ver`, `sistema.roles.ver`, `sistema.roles.gestionar`. Correr el seeder completo en producción cambiaría el acceso de cuatro roles; de ahí el script dirigido.
- `PermissionTableSeeder.php:308` comenta que `sistema.roles.*` cuelga directamente de `sistema` porque la pantalla solo renderiza dos niveles.

**L3** — Implementación y verificación:

- `RoleController::edit` construye el árbol recursivo desde `parent_id`; `edit.blade.php` renderiza todos los permisos (raíz en el header de la tarjeta, nivel 1 como antes, grupos de nivel 1 con sus hojas anidadas). `update()` queda igual (`syncPermissions`): el formulario ahora envía el catálogo completo, así que guardar ya no borra hojas.
- Tests: `tests/Feature/PermisosArbolRolTest.php` (3 tests): cantidad de inputs = `Permission::count()`, hojas visibles y con estado, round-trip del formulario conserva el mismo set de permisos, Gerencial sin `sistema.usuarios.ver` → 403 y luego de otorgarlo por el formulario → 200. RED observado antes del fix (62 inputs vs 130; hojas borradas).
- Script `database/scripts/2026_12_15_gerencial_permisos_nivel_2.sql` aplicado en la base local: 57 filas insertadas, Gerencial 62 → 119 permisos (`sistema.usuarios.ver`, `adquisiciones.editar`, `caja.eliminar`, `sistema.roles.ver` presentes); segunda pasada inserta 0 (idempotente); `permission:cache-reset` + `cache:clear`. En producción queda pendiente correrlo a mano.
- Suite completa: 351 tests, 1532 aserciones, 0 fallos.

**L4** — Cierre:

- `gentle-ai-verify` (`Risk: item 2`): S1-S3 **MET**; 36 tests preservados/nuevos y probes propios en base aislada.
- Review nativo RDD, linaje `review-7eb7df0af43415ec`, lentes `review-risk` + `review-reliability`, tier medium, transporte `pi_host_relay`, `model_runs: 2`: **aprobado** y autoridad quemada. Hallazgos informativos no bloqueantes: R3-001 (el arbol recursivo no tiene guarda de ciclos ante `parent_id` corrupto) y R3-002 (el script no matchea grupos sin punto; el estado actual ya los tiene).
- Suite completa: 351 tests, 1532 aserciones, 0 fallos (mas los 2 tests de `PermisosArbolRolScriptTest` en verde junto a los 3 de `PermisosArbolRolTest`: 5 tests, 63 aserciones).
- Commit: 3de22662.
