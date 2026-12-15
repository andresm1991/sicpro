-- ============================================================================
-- Gerencial: devolverle los permisos hoja (nivel 2) del arbol de permisos
-- Base: sicpro (principal).  NO aplica a jp_limpieza (esa base no usa RBAC;
-- el modulo `jp_limpieza` vive en sicpro).
-- ============================================================================
--
-- QUE HACE
--   Le otorga al rol `Gerencial` todos los permisos del catalogo que
--   `RoleTableSeeder` le asigna bajo los prefijos:
--
--     adquisiciones.%  caja.%  contratistas.%  mano_obra.%
--     prestamos.%  jp_limpieza.%  sistema.%
--
--   salvo `sistema.roles.%` y `reporteria.financiero.ver`, que el seeder
--   excluye de forma explicita.
--
--   Incluye tanto los grupos de nivel 1 (p. ej. `sistema.usuarios`,
--   `adquisiciones`) como las hojas de nivel 2 (p. ej.
--   `sistema.usuarios.ver`, `adquisiciones.editar`, `caja.eliminar`,
--   `jp_limpieza.adquisiciones.editar`, `sistema.configuracion.gestionar`,
--   `sistema.rubros.ver`). Los grupos ya suelen estar asignados; `INSERT
--   IGNORE` los salta sin tocar nada.
--
--   Los nombres no son decorativos: son exactamente los que el codigo exige.
--   `routes/modules/sistema.php:36-44` exige `sistema.usuarios.ver/crear/
--   editar/eliminar`; ademas `app/helpers.php:684`,
--   `app/Models/User.php:169`, `AdministrativoController`,
--   `AdquisicionController`, `TareaController`, `Solicitud` y varias vistas
--   usan `can('adquisiciones.editar'|'adquisiciones.eliminar'|
--   'caja.eliminar'|'agenda.editar'|'solicitudes.editar'|
--   'jp_limpieza.*.editar')`. Todos esos son permisos hoja que Gerencial
--   perdio porque la pantalla `sistema.roles.edit` solo renderizaba dos
--   niveles y `syncPermissions` borraba lo no enviado al guardar.
--
-- POR QUE UN SCRIPT Y NO `db:seed`
--   `RoleTableSeeder` NO describe la base viva y correr
--   `db:seed --class=RoleTableSeeder` en produccion cambiaria el acceso de
--   varios roles de una vez. Este script toca UN rol y SOLO INSERTA.
--
-- COMO CORRERLO
--   mysql -u <usuario> -p sicpro < 2026_12_15_gerencial_permisos_nivel_2.sql
--   o dentro de una sesion:  source <ruta>/este_archivo.sql
--
--   Es idempotente: `INSERT IGNORE` sobre la PK (permission_id, role_id) de
--   Spatie, asi que correrlo dos veces no duplica ni falla.
--   NO se ejecuta contra ninguna base viva desde este repositorio: lo corre
--   un operador con acceso a la base de produccion.
--
-- DESPUES DE CORRERLO
--   Spatie cachea el mapa de permisos 24 h (`config/permission.php`), y el store
--   por defecto de este proyecto es `file`. Limpiar la cache del servidor:
--     php artisan permission:cache-reset
--   Si ese comando imprime "Unable to flush cache", no es un error del grant:
--   el driver `file` de ese proceso no pudo borrar la clave (visto en Windows).
--   Usar el martillo y listo:
--     php artisan cache:clear
--   Sin limpiar la cache, los usuarios ya logueados siguen viendo el menu viejo.
--
-- VERIFICACION
--   Las consultas del final listan lo otorgado bajo esos prefijos y el total
--   por rol. Antes de correrlo, anotar los numeros: despues, el unico rol que
--   cambia es `Gerencial` (solo suma; ningun otro rol cambia y nada se borra).
-- ============================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- 1) Otorgar los permisos (idempotente, solo INSERT)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO role_has_permissions (permission_id, role_id)
SELECT p.id, r.id
FROM permissions p
JOIN roles r
  ON r.name = 'Gerencial'
 AND r.guard_name = 'web'
WHERE p.guard_name = 'web'
  AND (
      p.name LIKE 'adquisiciones.%'
   OR p.name LIKE 'caja.%'
   OR p.name LIKE 'contratistas.%'
   OR p.name LIKE 'mano_obra.%'
   OR p.name LIKE 'prestamos.%'
   OR p.name LIKE 'jp_limpieza.%'
   OR p.name LIKE 'sistema.%'
  )
  AND p.name NOT LIKE 'sistema.roles.%'
  AND p.name <> 'reporteria.financiero.ver';

-- ---------------------------------------------------------------------------
-- 2) Verificacion: que quedo otorgado bajo esos prefijos
-- ---------------------------------------------------------------------------
SELECT p.name AS permiso
FROM role_has_permissions rp
JOIN roles r       ON r.id = rp.role_id
JOIN permissions p ON p.id = rp.permission_id
WHERE r.name = 'Gerencial'
  AND (
      p.name LIKE 'adquisiciones.%'
   OR p.name LIKE 'caja.%'
   OR p.name LIKE 'contratistas.%'
   OR p.name LIKE 'mano_obra.%'
   OR p.name LIKE 'prestamos.%'
   OR p.name LIKE 'jp_limpieza.%'
   OR p.name LIKE 'sistema.%'
  )
  AND p.name NOT LIKE 'sistema.roles.%'
  AND p.name <> 'reporteria.financiero.ver'
ORDER BY p.name;

-- ---------------------------------------------------------------------------
-- 3) Verificacion: cuantos permisos tiene cada rol (control de no-regresion)
--    Antes de correr esto, anotar los numeros. Despues, el unico que cambia
--    es `Gerencial` (solo suma filas; este script nunca borra ni modifica).
-- ---------------------------------------------------------------------------
SELECT r.name AS rol, COUNT(rp.permission_id) AS permisos
FROM roles r
LEFT JOIN role_has_permissions rp ON rp.role_id = r.id
GROUP BY r.name
ORDER BY r.name;
