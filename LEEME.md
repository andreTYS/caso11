# Caso 11 · Reparto de excedentes de energía solar

Actividad 04 · Taller de Programación Web (PHP · MySQL) · IESTP Benjamín Franklin.

## Puesta en marcha

1. **Requisitos:** PHP ≥ 8.1 con `pdo_mysql` y `mysqli`, MySQL/MariaDB, Composer.
2. **Base de datos:**
   ```bash
   mysql -u root -p < sql/schema.sql
   ```
   Esto crea la base `caso11`, el esquema completo, el procedimiento `sp_resumen_periodos` y los **datos
   ficticios de partida** descritos en el enunciado (periodo `P-08` de Solar Norte, socios 02/05/08/09/11,
   el periodo propio de Solar Valle, y las cuentas de prueba).
3. **Configuración:**
   ```bash
   cp config/ejemplo.php config/config.php
   # edita config/config.php con tus credenciales locales de MySQL
   ```
4. **Dependencias:**
   ```bash
   composer install
   ```
5. **Levantar el servidor embebido:**
   ```bash
   php -S localhost:8000 -t public
   ```
   Abre `http://localhost:8000/index.php?accion=login`.

## Cuentas de prueba (contraseña: `demo1234`)

| Usuario | Rol | Ámbito (cooperativa) | Uso |
|---|---|---|---|
| `operador.norte` | operación | Solar Norte | Preparar periodos (CU02) |
| `coord.norte` | coordinación | Solar Norte | Confirmar/anular (CU03/CU04) — cuenta **autorizada** para P06 |
| `coord.valle` | coordinación | Solar Valle | Mismo rol, **ámbito ajeno** — cuenta para P06 |
| `auditoria.todo` | auditoría | Solar Norte + Solar Valle | Consultar y exportar resumen (CU05/CU07) |

> Si cambias las contraseñas de siembra, regenera el hash con
> `php -r "echo password_hash('tu_clave', PASSWORD_BCRYPT), PHP_EOL;"`
> y reemplázalo en `sql/schema.sql` (tabla `cuentas`).

## Estructura

```
public/        Front controller (index.php): rutas GET (consultas) y POST (modificaciones)
src/           Controlador, ServicioCaso (reglas R01/R02 + orquestación transaccional),
               Repositorio (interfaz + implementación PDO), Reporte (vista/CSV), Auth, Validacion, Db
vistas/        Plantillas PHP mínimas (login, preparar periodo)
sql/           schema.sql: DDL + procedimiento almacenado + datos ficticios
pruebas/       P01-P07 (requieren MySQL), test_algoritmo.php (puro, sin BD),
               consulta_mysqli.php (solo lectura), bootstrap.php
diagramas/     Casos de uso, secuencia de CU03 y clases, en Mermaid, con las
               "comprobaciones de diseño" del enunciado resueltas
config/        ejemplo.php (plantilla versionada); config.php (real, en .gitignore)
```

## Ejecutar las pruebas

```bash
# Verificación pura del algoritmo (R01/R02), sin necesidad de MySQL:
php pruebas/test_algoritmo.php

# Pruebas de integración (requieren MySQL ya configurado en config/config.php;
# cada script reimporta sql/schema.sql para restaurar el estado inicial):
php pruebas/P01_unidad_sobrante.php
php pruebas/P02_residuos_distintos.php
php pruebas/P03_cero_distribuible.php
php pruebas/P04_sin_elegibles.php
php pruebas/P05_rastreo_anulacion.php
php pruebas/P06_mismo_rol_recurso_ajeno.php
php pruebas/P07_fallo_despues_escritura.php

# Consulta de solo lectura con MySQLi (comprueba el mismo esquema):
php pruebas/consulta_mysqli.php
```

Los resultados reales, las capturas y el commit de cada corrida están en `evidencias.md` y `capturas/`.

## Decisiones de diseño relevantes

- **R01 (reparto sin perder el total):** `ServicioCaso::calcularLineas()` usa el método del mayor residuo
  (cociente entero `intdiv(excedente*peso, sumaPesos)` + reparto de las unidades sobrantes por residuo
  descendente, empate al menor código numérico). Es una función **pura**, sin acceso a base de datos, para
  poder probarla de forma aislada.
- **Atomicidad de CU03:** `ServicioCaso::confirmarReparto()` re-lee el periodo **dentro** de la transacción con
  `SELECT ... FOR UPDATE` antes de decidir, para que dos confirmaciones concurrentes no pasen ambas la
  validación de estado. Ante un conflicto de negocio o una falla de escritura, se revierte todo (ver
  `pruebas/P07_fallo_despues_escritura.php`).
- **CU06 (permiso y alcance):** la autorización siempre compara contra un `cooperativa_id` **leído de la base**
  (el del periodo), nunca contra un valor que venga del formulario, para que un recurso ajeno con el mismo rol
  sea rechazado (ver `pruebas/P06_mismo_rol_recurso_ajeno.php` y la comprobación de diseño en
  `diagramas/casos_de_uso.md`).
- **Uso de IA:** este proyecto fue construido con asistencia de Claude. La sugerencia verificada explícitamente
  fue el método del mayor residuo para R01; se confirmó ejecutando `pruebas/test_algoritmo.php` contra los
  casos P01/P02/P03 y la variación individual del enunciado (socio 13, peso 2) antes de conectarlo a MySQL.
  Ver el detalle en `evidencias.md`.
