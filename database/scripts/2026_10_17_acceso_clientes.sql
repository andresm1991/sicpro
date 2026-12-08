-- ============================================================================
-- Acceso de CLIENTES externos: rol `Cliente` + permisos por seccion
-- Base: sicpro (principal).  NO aplica a jp_limpieza (esa base no usa RBAC).
-- ============================================================================
--
-- QUE HACE
--   1. Crea los siete permisos nuevos que el codigo exige ahora:
--        proyectos.informacion.ver      tile "Información General" del proyecto
--        proyectos.adquisiciones.ver    tile "Adquisiciones" del proyecto
--        proyectos.presupuesto.ver      tile "Presupuesto" del proyecto
--        proyectos.cronograma.ver       tile "Cronograma Valorado" del proyecto
--        reporteria.adquisiciones.ver   tile "Adquisiciones" de Reportería
--        reporteria.gasolina.ver        tile "Gasolina camioneta"
--        reporteria.solicitudes.ver     tile "Solicitudes & reposiciones"
--      (reporteria.caja.ver ya existía.)
--   2. Crea el rol `Cliente` con exactamente cuatro permisos:
--        proyectos.ver
--        proyectos.cronograma.ver
--        reporteria.ver
--        reporteria.adquisiciones.ver
--   3. Le devuelve a `Gerencial` y `Operativo` el acceso que YA tenían a las
--      secciones del proyecto, ahora que cada tile pide permiso: les otorga
--      los cuatro `proyectos.*.ver` nuevos.
--   4. Le devuelve a `Gerencial` los tres reportes que ya veía, ahora que cada
--      tile de Reportería pide permiso.
--   5. Le devuelve a `Administrativo` el reporte de caja que ya usaba
--      (es dueño del módulo de caja): `reporteria.ver` + `reporteria.caja.ver`.
--
--   El alcance por proyecto del rol Cliente NO se resuelve acá: vive en la
--   tabla `usuario_proyectos` (migración 2026_10_17_000000) y se carga desde
--   Sistema > Usuarios eligiendo el perfil Cliente.
--
-- POR QUE UN SCRIPT Y NO `db:seed`
--   `RoleTableSeeder` NO describe la base viva: a Gerencial le faltan decenas
--   de permisos, a Operativo le sobran más de veinte y el seeder le daría a
--   Gerencial `reporteria.financiero.ver`, que excluye a propósito. Correr
--   `db:seed --class=RoleTableSeeder` en producción cambiaría el acceso de
--   cuatro roles de una vez. Este script sólo AGREGA: no borra ningún permiso
--   de ningún rol, y no toca `Marketing`, `Sistema` ni `Administrador`.
--
-- IMPACTO ESPERADO
--   filas insertadas en `permissions` ......... 7
--   filas insertadas en `roles` ............... 1 (`Cliente`)
--   filas insertadas en `role_has_permissions` . 4 (Cliente) + 8 (Gerencial y
--                                                Operativo, 4 cada uno)
--                                                + 3 (Gerencial) + 2
--                                                (Administrativo), salvo las
--                                                que ya existan
--   filas borradas o modificadas .............. 0
--   Medir con la consulta final ANTES y DESPUÉS: los únicos roles que cambian
--   son `Cliente` (0 -> 4), `Gerencial`, `Operativo` y `Administrativo`
--   (+2: reporteria.ver y reporteria.caja.ver).
--
-- COMO CORRERLO
--   mysql -u <usuario> -p sicpro < 2026_10_17_acceso_clientes.sql
--   Es idempotente: `INSERT IGNORE` sobre las claves únicas de Spatie, así que
--   correrlo dos veces no duplica ni falla.
--
-- ANTES DE CORRERLO
--   Aplicar la migración que crea el pivote:
--     php artisan migrate --path=database/migrations/2026_10_17_000000_create_usuario_proyectos_table.php
--
-- DESPUES DE CORRERLO
--   php artisan permission:cache-reset   (o `php artisan cache:clear` si falla)
--   Sin limpiar la caché, los usuarios ya logueados siguen viendo el menú viejo.
--
-- VERIFICACION FUNCIONAL
--   Con un usuario de perfil Cliente y un proyecto asignado:
--     - el inicio muestra sólo Operativo y Reportes;
--     - dentro del proyecto sólo aparece Cronograma Valorado;
--     - el Cronograma no muestra contemplado / ejecutado / pendiente;
--     - en Reportería sólo aparece Adquisiciones, y sin botón de Excel;
--     - cambiar el proyecto en la URL devuelve 403.
-- ============================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- 1) Permisos nuevos (idempotente). El padre se resuelve por nombre.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO permissions (name, guard_name, descripcion, parent_id, created_at, updated_at)
SELECT x.name, 'web', x.descripcion, p.id, NOW(), NOW()
FROM (
    SELECT 'proyectos.informacion.ver'   AS name, 'Ver información general del proyecto' AS descripcion, 'proyectos'  AS padre
    UNION ALL SELECT 'proyectos.adquisiciones.ver', 'Ver adquisiciones del proyecto',   'proyectos'
    UNION ALL SELECT 'proyectos.presupuesto.ver',   'Ver presupuesto del proyecto',     'proyectos'
    UNION ALL SELECT 'proyectos.cronograma.ver',    'Ver cronograma valorado del proyecto', 'proyectos'
    UNION ALL SELECT 'reporteria.adquisiciones.ver','Ver reporte de adquisiciones',     'reporteria'
    UNION ALL SELECT 'reporteria.gasolina.ver',     'Ver reporte de gasolina de camioneta', 'reporteria'
    UNION ALL SELECT 'reporteria.solicitudes.ver',  'Ver reporte de solicitudes y reposiciones', 'reporteria'
) x
JOIN permissions p
  ON p.name = x.padre
 AND p.guard_name = 'web';

-- ---------------------------------------------------------------------------
-- 2) Rol Cliente
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO roles (name, guard_name, created_at, updated_at)
VALUES ('Cliente', 'web', NOW(), NOW());

-- ---------------------------------------------------------------------------
-- 3) Permisos del rol Cliente (sólo lectura, alcance en usuario_proyectos)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO role_has_permissions (permission_id, role_id)
SELECT p.id, r.id
FROM permissions p
JOIN roles r
  ON r.name = 'Cliente'
 AND r.guard_name = 'web'
WHERE p.guard_name = 'web'
  AND p.name IN (
      'proyectos.ver',
      'proyectos.cronograma.ver',
      'reporteria.ver',
      'reporteria.adquisiciones.ver'
  );

-- ---------------------------------------------------------------------------
-- 4) Gerencial y Operativo: secciones del proyecto que ya usaban
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO role_has_permissions (permission_id, role_id)
SELECT p.id, r.id
FROM permissions p
JOIN roles r
  ON r.name IN ('Gerencial', 'Operativo')
 AND r.guard_name = 'web'
WHERE p.guard_name = 'web'
  AND p.name IN (
      'proyectos.informacion.ver',
      'proyectos.adquisiciones.ver',
      'proyectos.presupuesto.ver',
      'proyectos.cronograma.ver'
  );

-- ---------------------------------------------------------------------------
-- 5) Gerencial: los tres reportes que ya veía
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO role_has_permissions (permission_id, role_id)
SELECT p.id, r.id
FROM permissions p
JOIN roles r
  ON r.name = 'Gerencial'
 AND r.guard_name = 'web'
WHERE p.guard_name = 'web'
  AND p.name IN (
      'reporteria.adquisiciones.ver',
      'reporteria.gasolina.ver',
      'reporteria.solicitudes.ver'
  );

-- ---------------------------------------------------------------------------
-- 6) Administrativo: el reporte de caja que ya usaba (dueño del módulo caja)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO role_has_permissions (permission_id, role_id)
SELECT p.id, r.id
FROM permissions p
JOIN roles r
  ON r.name = 'Administrativo'
 AND r.guard_name = 'web'
WHERE p.guard_name = 'web'
  AND p.name IN (
      'reporteria.ver',
      'reporteria.caja.ver'
  );

-- ---------------------------------------------------------------------------
-- 7) Verificación: que quedó otorgado al rol Cliente
-- ---------------------------------------------------------------------------
SELECT p.name AS permiso_cliente
FROM role_has_permissions rp
JOIN roles r       ON r.id = rp.role_id
JOIN permissions p ON p.id = rp.permission_id
WHERE r.name = 'Cliente'
ORDER BY p.name;

-- ---------------------------------------------------------------------------
-- 8) Verificación: permisos por rol (control de no-regresión)
--    Anotar los números antes de correr: sólo Cliente, Gerencial, Operativo
--    y Administrativo deben subir.
-- ---------------------------------------------------------------------------
SELECT r.name AS rol, COUNT(rp.permission_id) AS permisos
FROM roles r
LEFT JOIN role_has_permissions rp ON rp.role_id = r.id
GROUP BY r.name
ORDER BY r.name;
