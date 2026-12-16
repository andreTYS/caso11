# Diagrama de casos de uso · ajustado a la implementación

```mermaid
flowchart LR
    Operador((Operador))
    Coordinacion((Coordinación))
    Auditoria((Auditoría))

    subgraph SistemaPHP["Sistema PHP (public/index.php + src/)"]
        CU01["CU01 Consultar periodo y socios\n(RF01 · accion=detalle, GET)"]
        CU02["CU02 Preparar periodo\n(RF02 · accion=preparar, POST)"]
        CU03["CU03 Confirmar reparto\n(RF03 · accion=confirmar, POST)"]
        CU04["CU04 Anular reparto\n(RF04 · accion=anular, POST)"]
        CU05["CU05 Consultar resumen\n(RF05 · accion=resumen, GET)"]
        CU06["CU06 Validar permiso y alcance\n(Auth::autorizar)"]
        CU07["CU07 Exportar CSV\n(accion=resumen&formato=csv)"]
    end

    Operador --- CU01
    Operador --- CU02
    Coordinacion --- CU02
    Coordinacion --- CU03
    Coordinacion --- CU04
    Auditoria --- CU05

    CU02 -.include.-> CU06
    CU03 -.include.-> CU06
    CU04 -.include.-> CU06
    CU07 -.extend.-> CU05
```

## Relaciones (idénticas al enunciado, mapeadas a código)

- **CU02, CU03 y CU04 incluyen CU06.** En el código, `Controlador::procesarPreparar/Confirmar/Anular` llaman a
  `Auth::autorizar($roles, $cooperativaId)` **antes** de tocar el repositorio, y `$cooperativaId` siempre proviene
  de un registro ya leído de la base (`$periodo['cooperativa_id']`), nunca del POST crudo.
- **CU05 y CU07.** Ambos pasan por `Controlador::mostrarResumen()`; el parámetro `formato` decide si
  `ReporteVista` o `ReporteCsv` renderiza las mismas filas (patrón *Template Method* vía `ReporteCaso`).
- **CU03** es la operación crítica (ver `diagramas/secuencia_confirmar_reparto.md`).

## Comprobación de diseño

**¿Qué actor queda excluido de CU03?** El actor **Auditoría**. Su rol (`auditoria`) nunca aparece en la lista de
roles que `Controlador::procesarConfirmar()` exige (`['coordinacion']`), así que aunque Auditoría tenga el
`cooperativa_id` correcto en su ámbito, `Auth::autorizar(['coordinacion'], $cooperativaId)` siempre devuelve
`false` para una cuenta cuyo único rol en ese ámbito es `auditoria`. Auditoría solo participa de CU05/CU07
(consulta y exportación), nunca de escrituras.

**Ejemplo: dos cuentas con el mismo rol reciben respuestas distintas (ver `pruebas/P06_mismo_rol_recurso_ajeno.php`).**
`coord.norte` y `coord.valle` tienen ambas el rol `coordinacion`, pero `coord.norte` está asignada a la
cooperativa 1 (Solar Norte) y `coord.valle` solo a la cooperativa 2 (Solar Valle). Al intentar confirmar el
periodo `P-08` (que pertenece a Solar Norte):

- `coord.norte` → `Auth::autorizar(['coordinacion'], 1)` encuentra la fila `{rol: coordinacion, cooperativa_id: 1}` → autorizado, la transacción avanza.
- `coord.valle` → la única fila que tiene es `{rol: coordinacion, cooperativa_id: 2}`, que no coincide con `1` → rechazado con 403, **sin ninguna escritura** (ni líneas, ni cambio de estado, ni historial).

Esto demuestra que la decisión de CU06 depende del **rol + el recurso cargado desde la base**, no solo del rol.
