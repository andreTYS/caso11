# Evidencias de pruebas · Caso 11

Alumno: **Yucra, Andre** · Actividad 04 · Caso 11 · Reparto de excedentes de energía solar.

Todas las pruebas se ejecutaron contra **MariaDB 10.11** real (esquema y datos de `sql/schema.sql`, estado inicial
restaurado antes de cada escenario) con PHP 8.3. Commit del código probado: `bccab57` (los commits posteriores solo
tocan documentación). Reproducción: `composer install`, `cp config/ejemplo.php config/config.php`, y luego
`php pruebas/P0X_....php` (ver `LEEME.md`). Las capturas están en `capturas/`.

## Verificación del algoritmo (R01/R02, sin base de datos)

```
$ php pruebas/test_algoritmo.php
[OK] P01 · 02=4,05=3,08=3 (suma 10)
[OK] P01 · suma total = excedente
[OK] P02 · 1,3,6 Wh respectivamente
[OK] P02 · suma total = excedente
[OK] P03 · tres líneas de 0
[OK] R02 · lista vacía rechazada (Sin socios elegibles, se rechaza la confirmación.)
[OK] Variación docente · 02=2,05=2,08=2,13=4
[OK] Variación docente · estable ante cambio de orden de lectura

TODAS LAS PRUEBAS DEL ALGORITMO PASARON
```

## Variación individual para la demostración

Dato: el docente añade al socio 13 con peso 2; 02, 05 y 08 quedan en peso 1. Excedente 10 Wh.

**Predicción antes de ejecutar:** `sumaPesos = 1+1+1+2 = 5`. Para cada socio, `10*peso` es múltiplo exacto de 5
(2, 2, 2, 4), así que **no hay residuo ni empate que resolver**: 02=2, 05=2, 08=2, 13=4 (suma 10). Rama esperada:
la de "sin sobrantes" de R01 (el `if ($sobrantes > 0)` no se ejecuta).

**Resultado real:** 2, 2, 2 y 4 Wh, confirmado por `pruebas/test_algoritmo.php`, y estable aunque se lea a los
socios en otro orden.

## Tabla de pruebas

Datos de partida comunes: P-08 de Solar Norte, Pendiente, corte 2026-11-30, 10 Wh; socios activos 02, 05 y 08
(peso 1), socio 09 inactivo (peso 10), socio 11 activo con peso 0; Solar Valle con su propio periodo. Cuentas
(clave `demo1234`): `coord.norte` (coordinación en Solar Norte) y `coord.valle` (coordinación solo en Solar Valle).

| Prueba | Requisito | Cuenta | Datos iniciales | Pasos | Resultado esperado | Resultado real | Estado MySQL | Commit |
|---|---|---|---|---|---|---|---|---|
| P01 | RF03, R01 | coord.norte | Datos de partida | Confirmar P-08 | 02=4, 05=3, 08=3; 09 y 11 sin línea | 4, 3, 3; Distribuido; 09 y 11 sin líneas | Distribuido, 3 líneas, 1 movimiento | bccab57 |
| P02 | R01 | coord.norte | Pesos 1, 2 y 4 para 02, 05 y 08; 10 Wh | Confirmar P-08 | 1, 3 y 6 Wh; total intacto | 1, 3, 6 (suma 10) | 3 líneas, suma 10 | bccab57 |
| P03 | R02 | coord.norte | Periodo equivalente con 0 Wh | Confirmar | Distribuido con 3 líneas de 0 | 3 líneas de 0; Distribuido | 3 líneas con 0 Wh | bccab57 |
| P04 | R02, RF03 | coord.norte | 02, 05 y 08 inactivos antes del corte | Confirmar P-08 | Rechazo; sigue Pendiente; sin líneas | Rechazado (409); Pendiente; 0 líneas | Pendiente, 0 líneas, 0 movimientos | bccab57 |
| P05 | RF04 | coord.norte | Datos de partida | Confirmar y anular P-08 con motivo | 4, 3 y 3 conservadas; vigente = 0; motivo registrado | Líneas intactas; Anulado con motivo; vigente = 0 | 3 líneas, 2 movimientos (confirmar y anular) | bccab57 |
| P06 | RF03, CU06 | coord.valle (ajena) y coord.norte | Datos de partida | Confirmar P-08 con coord.valle; luego con coord.norte | Rechazo 403 sin escrituras; coord.norte sí confirma | coord.valle rechazada (403); coord.norte confirma | Tras el rechazo: Pendiente, 0 líneas, 0 movimientos | bccab57 |
| P07 | RF03 (atomicidad) | coord.norte | Trigger que falla al insertar en `movimientos` | Confirmar P-08; quitar el trigger; confirmar de nuevo | Reversión total; luego confirma sin el fallo | Error controlado; Pendiente, 0 líneas, 0 movimientos; sin el fallo: Distribuido con 3 líneas | Tras el fallo: Pendiente, 0 líneas, 0 movimientos | bccab57 |

### Cómo provocar el fallo de P07

En la base de pruebas se crea un `TRIGGER BEFORE INSERT` sobre `movimientos` que lanza
`SIGNAL SQLSTATE '45000'`. El INSERT del historial falla **después** de que el servicio ya escribió las
3 líneas y el cambio de estado dentro de la transacción. Se comprueba que todo se revirtió (Pendiente,
0 líneas, 0 movimientos); luego se elimina el trigger y se confirma sin el fallo. Ver
`pruebas/P07_fallo_despues_escritura.php`.

## Reproducción de una comprobación desde el PHP entregado

Ejecuta, con el servidor embebido levantado (`php -S localhost:8000 -t public`):

1. Inicia sesión como `coord.valle` (contraseña `demo1234`).
2. Visita `http://localhost:8000/index.php?accion=detalle&periodo_id=1` (el id real depende de tu importación;
   confírmalo con `SELECT id FROM periodos_solares WHERE codigo='P-08';`).
3. Intenta confirmar el reparto de ese periodo (`accion=confirmar`, POST con `periodo_id`): debe responder
   **403**, porque `coord.valle` solo tiene el rol `coordinacion` en la cooperativa 2 (Solar Valle), y el
   periodo `P-08` pertenece a la cooperativa 1 (Solar Norte).
4. Repite el paso 3 autenticado como `coord.norte`: la operación se confirma (redirección 303 al detalle).

**Dónde se decide el permiso:** `Controlador::procesarConfirmar()`, línea que llama a
`Auth::autorizar(['coordinacion'], (int) $periodo['cooperativa_id'])` — el `cooperativa_id` viene de la fila
del periodo ya leída de MySQL, no del formulario.

**Dónde se revierten los cambios:** `ServicioCaso::confirmarReparto()`, en los bloques `catch` que llaman a
`$this->repo->revertir()` (que ejecuta `ROLLBACK` sobre la conexión PDO) antes de relanzar la excepción hacia el
controlador.

## Uso de IA

- **Sugerencia verificada:** usar el método del mayor residuo (*largest remainder method*) con desempate por
  menor código numérico para R01.
- **Prueba que la confirmó:** `pruebas/test_algoritmo.php` (P01, P02, P03 y la variación del socio 13), todas en
  verde contra los resultados exactos del enunciado.
- **Ajuste aplicado:** ninguno al algoritmo en sí (pasó a la primera); sí se ajustó el **orden de salida** de las
  líneas (se reordena por código numérico al final) para que el resultado sea estable independientemente del
  orden en que `buscarSociosElegibles()` devuelva las filas de MySQL.

### Sugerencia de IA contradicha por una prueba (segunda verificación)

- **Sugerencia:** la versión inicial del código (generada con IA) sembraba las cuentas con un hash bcrypt y
  documentaba la contraseña `demo1234`, y respondía 403 ante un permiso denegado.
- **Prueba que la contradijo:** al abrir la aplicación en el navegador (capturas 01 a 05), el login con
  `demo1234` fallaba (el hash sembrado era un valor inventado) y el rechazo de `coord.valle` salía como
  **500** en vez de **403**. Las pruebas P01 a P07 por terminal no lo detectaban porque simulan la sesión y no
  pasan por el login ni por `public/index.php`.
- **Ajuste:** se sembró un hash real generado con `password_hash('demo1234', PASSWORD_BCRYPT)` en
  `sql/schema.sql`, y se agregó `PermisoDenegadoException` (lanzada por el controlador y atendida en
  `public/index.php` con 403), en lugar de una `RuntimeException` genérica que caía en el `catch` del 500.

## Capturas (carpeta `capturas/`)

| Archivo | Qué muestra |
|---|---|
| `01_login.png` | Pantalla de ingreso (sesión de PHP) |
| `02_P06_rechazo_coord_valle_403.png` | P06: `coord.valle` (mismo rol, otro ámbito) intenta confirmar P-08: 403, sin escrituras |
| `03_detalle_P-08_pendiente.png` | RF01: P-08 Pendiente, 10 Wh, socios elegibles 02, 05 y 08 |
| `04_P01_detalle_distribuido_4_3_3.png` | P01: reparto 4, 3 y 3 Wh con residuos |
| `05_resumen_auditoria.png` | RF05: resumen vigente (10 Wh, 1 Distribuido) |
| `06_pruebas_algoritmo_P01_P02_P03.png` | Salida de `test_algoritmo.php`, P01, P02 y P03 |
| `07_pruebas_P04_P05_P06.png` | Salida de P04, P05 y P06 |
| `08_pruebas_P07_y_mysqli.png` | Salida de P07 (rollback total) y del script MySQLi |
