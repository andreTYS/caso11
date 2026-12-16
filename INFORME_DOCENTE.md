# Informe de la Actividad 04 · Caso 11

**Reparto de excedentes de energía solar** · Taller de Programación Web (PHP · MySQL)
**Dirigido a:** Ing. Fernando Leandro Flores Coayla · IESTP Benjamín Franklin
**Alumno:** Yucra, Andre · Trabajo individual

---

Estimado docente:

Le presento el informe de mi entrega del Caso 11. Resumo qué implementé, cómo lo comprobé y dónde se decide cada
punto crítico que pide la guía. El detalle de cada prueba, con sus capturas, está en `evidencias.md` y `capturas/`.

## 1. Qué implementé

Una aplicación en PHP y MySQL en la que una cooperativa reparte unidades enteras de excedente por periodo entre
sus socios elegibles.

| Requerimiento | Dónde está |
|---|---|
| RF01 Consultar periodo y socios | `Controlador::mostrarDetalle()` (GET `accion=detalle`) |
| RF02 Preparar periodo | `Controlador::procesarPreparar()` (POST), código único por cooperativa |
| RF03 Confirmar reparto | `ServicioCaso::confirmarReparto()`, transacción en `RepositorioPDO` |
| RF04 Anular reparto | `ServicioCaso::anularReparto()`; conserva líneas y fecha originales |
| RF05 Resumen y CSV | procedimiento `sp_resumen_periodos` y `ReporteVista` / `ReporteCsv` con los mismos filtros |
| R01 y R02 | `ServicioCaso::calcularLineas()`, método del mayor residuo con desempate por menor código |

Consulto por GET y modifico por POST. Valido en el servidor con funciones reutilizables (`Validacion`), uso la
sesión de PHP entre peticiones y registro cada cambio de estado en `movimientos` con actor, fecha y acción.

## 2. Cómo lo comprobé

Ejecuté las pruebas P01 a P07 contra una base MariaDB 10.11 real, restaurando el estado inicial entre escenarios.
Todas dieron el resultado esperado:

- **P01:** 4, 3 y 3 Wh para 02, 05 y 08; los socios 09 y 11 no tienen líneas.
- **P02:** con pesos 1, 2 y 4 se reparten 1, 3 y 6 Wh.
- **P03:** con 0 Wh queda Distribuido con tres líneas de 0.
- **P04:** sin elegibles se rechaza, el periodo sigue Pendiente y no hay líneas.
- **P05:** tras anular se conservan 4, 3 y 3 Wh, el aporte al resumen vigente pasa a 0 y queda el motivo.
- **P06:** `coord.valle` es rechazada con 403 sobre P-08 sin ninguna escritura; `coord.norte` sí confirma.
- **P07:** al fallar el guardado del movimiento se revierte todo; luego la operación funciona sin el fallo.

También probé la aplicación en el navegador (login, detalle, confirmación y resumen de auditoría).

## 3. Puntos que pide la guía

**Dónde se decide el permiso.** En `Controlador::procesarConfirmar()` (y de la misma forma en preparar y anular),
con `Auth::autorizar(['coordinacion'], $cooperativaId)`. El `cooperativa_id` sale del periodo leído de la base de
datos, no del formulario. La cuenta sale de la sesión.

**Dónde se revierten los cambios.** En `ServicioCaso::confirmarReparto()`: los bloques `catch` llaman a
`RepositorioPDO::revertir()`, que ejecuta `ROLLBACK`. La lectura del periodo dentro de la transacción usa
`SELECT ... FOR UPDATE`, para que dos confirmaciones simultáneas no pasen ambas.

**Qué actor queda excluido de CU03.** Auditoría. Su rol no está en la lista de roles que exige la confirmación.

**Dos cuentas con el mismo rol, respuestas distintas.** `coord.norte` y `coord.valle` tienen el rol
coordinación, pero en cooperativas distintas. Sobre P-08, que es de Solar Norte, la primera confirma y la segunda
recibe 403 sin cambios en estado, líneas ni historial (prueba P06).

**Restricción de la regla crítica.** La suma de las unidades asignadas debe ser igual al excedente. Se refleja en
la composición periodo–líneas del diagrama de clases, en `calcularLineas()` (cociente entero más reparto de
sobrantes de uno en uno, sin redondeo por socio) y en MySQL con `UNIQUE (periodo_id, socio_id)` y la escritura en
una sola transacción.

**Variación del socio 13.** Con pesos 1, 1, 1 y 2, la suma de pesos es 5 y cada producto `10 × peso` es múltiplo
de 5. Predije 2, 2, 2 y 4 Wh sin residuos, es decir, que no se ejecuta la rama de reparto de sobrantes. El
resultado coincidió y no cambia al alterar el orden de lectura de los socios.

## 4. Uso de inteligencia artificial

Desarrollé este trabajo con la ayuda de Claude, un asistente de IA. Verifiqué sus sugerencias con pruebas:

- **Sugerencia que se confirmó:** usar el método del mayor residuo para R01. La confirmaron `test_algoritmo.php`
  y P01, P02 y P03; no tuve que cambiar el algoritmo.
- **Sugerencia que se contradijo:** el código inicial sembraba un hash de contraseña que no correspondía a
  `demo1234`, y devolvía 500 en lugar de 403 ante un permiso denegado. Lo descubrí al abrir la aplicación en el
  navegador, porque las pruebas por terminal simulan la sesión y no pasan por el login. Corregí el hash en
  `sql/schema.sql` y agregué `PermisoDenegadoException`, atendida en `public/index.php` con 403.

## 5. Contenido de la entrega

`public/`, `src/`, `vistas/`, `sql/` (esquema, datos ficticios y procedimiento almacenado), `pruebas/` (P01 a P07,
`test_algoritmo.php` y el script MySQLi de solo lectura), `diagramas/` (casos de uso, secuencia y clases),
`composer.json`, `composer.lock`, `config/ejemplo.php`, `LEEME.md`, `evidencias.md`, `capturas/` y este informe.

Quedo atento a cualquier observación o ajuste que desee para la demostración.

Atentamente,
**Andre Yucra**
