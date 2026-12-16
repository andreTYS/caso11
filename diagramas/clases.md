# Diagrama de clases · ajustado a la implementación

```mermaid
classDiagram
    class Controlador {
        +mostrarDetalle(periodoId) string
        +mostrarResumen(cooperativaCodigo, desde, hasta, formato) string
        +procesarPreparar(post) array
        +procesarConfirmar(periodoId) array
        +procesarAnular(periodoId, motivo) void
    }

    class ServicioCaso {
        +calcularLineas(excedenteWh, socios)$ array
        +confirmarReparto(periodoId, actorId) array
        +anularReparto(periodoId, actorId, motivo) void
    }

    class RepositorioCaso {
        <<interface>>
        +buscarPeriodo(id) array
        +buscarSociosElegibles(cooperativaId, corte) array
        +iniciarTransaccion() void
        +releerPeriodoParaActualizar(id) array
        +persistirReparto(id, lineas, actorId) void
        +confirmarTransaccion() void
        +anularRepartoAtomico(id, motivo, actorId) void
        +resumen(cooperativaId, desde, hasta) array
    }

    class RepositorioPDO {
        -PDO pdo
        +buscarPeriodo(id) array
        +releerPeriodoParaActualizar(id) array
        +persistirReparto(id, lineas, actorId) void
        +resumen(cooperativaId, desde, hasta) array
    }

    class Auth {
        +login(pdo, usuario, password)$ bool
        +autorizar(rolesRequeridos, cooperativaId)$ bool
        +rolesPorAmbito()$ array
        +ambitoAuditoria()$ array
    }

    class Cooperativa {
        +string codigo
    }

    class PeriodoSolar {
        +string codigo
        +date corte
        +int excedenteWh
        +string estado
    }

    class LineaReparto {
        +int socioId
        +int peso
        +int unidadesWh
        +int residuo
    }

    class Socio {
        +string codigo
        +int peso
        +bool activoAlCorte
    }

    class Cuenta {
        +int id
        +array rolesPorAmbito
    }

    class Movimiento {
        +int actorId
        +string accion
        +datetime registradoEn
    }

    class ReporteCaso {
        <<abstract>>
        +render(filas) string
    }
    class ReporteVista {
        +render(filas) string
    }
    class ReporteCsv {
        +render(filas) string
    }

    Controlador --> ServicioCaso
    Controlador --> Auth
    Controlador --> RepositorioCaso
    ServicioCaso --> RepositorioCaso : aplica reglas
    RepositorioCaso <|.. RepositorioPDO

    Cooperativa "1" --> "0..*" PeriodoSolar
    Cooperativa "1" --> "0..*" Socio
    PeriodoSolar "1" o-- "0..*" LineaReparto
    Socio "1" --> "0..*" LineaReparto : socioId
    Cooperativa "1" --> "0..*" Cuenta : ámbito de cuenta (cuenta_roles)
    PeriodoSolar "1" --> "0..*" Movimiento

    ReporteCaso <|-- ReporteVista
    ReporteCaso <|-- ReporteCsv
```

## Comprobación de diseño

**Restricción que respalda la regla crítica (R01: "conserva exactamente el total, incluso si la proporción deja
residuos").** La restricción es de **conservación de suma**: `Σ unidades_wh = excedente_wh` siempre, sin
importar cómo se repartan los residuos. Se refleja en tres niveles:

- **Multiplicidad:** `PeriodoSolar "1" o-- "0..*" LineaReparto` es una composición — las líneas no existen sin
  su periodo y, una vez creadas, su conjunto es append-only (no se editan ni se borran, ver CU04). Eso permite
  que la suma sea siempre verificable contra el `excedente_wh` original del periodo, incluso después de anular.
- **Código PHP:** `ServicioCaso::calcularLineas()` nunca redondea por socio de forma independiente; calcula
  `intdiv()` y `%` sobre el **total** `excedente × peso`, y reparte las `$sobrantes = $excedente - $asignado`
  unidades una por una. Matemáticamente, `array_sum(cocientes) + $sobrantes == $excedente` siempre, así que el
  bucle `for ($i = 0; $i < $sobrantes; $i++)` jamás puede sobrepasar el total.
- **MySQL:** `lineas_reparto` tiene `UNIQUE (periodo_id, socio_id)` para impedir líneas duplicadas que inflarían
  la suma, y la escritura ocurre dentro de una única transacción (`persistirReparto` + `UPDATE estado`), de modo
  que nunca existe un estado intermedio en la base donde solo parte de las líneas estén guardadas.

El código numérico (`CAST(codigo AS UNSIGNED)` en las consultas, `codigoNumerico()` en `ServicioCaso`) resuelve
los empates de residuo de forma determinista, por lo que el resultado no depende del orden de lectura de los
socios (ver prueba de la variación docente en `pruebas/test_algoritmo.php`).
