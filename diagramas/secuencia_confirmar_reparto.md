# Diagrama de secuencia · Confirmar reparto (CU03), ajustado a la implementación

```mermaid
sequenceDiagram
    actor Cuenta
    participant Controlador as Controlador PHP (public/index.php)
    participant Servicio as ServicioCaso
    participant Repo as RepositorioPDO
    participant MySQL

    Cuenta->>Controlador: POST accion=confirmar (periodo_id)
    Controlador->>Repo: buscarPeriodo(periodo_id)
    Repo->>MySQL: SELECT parametrizado
    MySQL-->>Repo: periodo (incluye cooperativa_id)
    Repo-->>Controlador: periodo

    alt rol/recurso fuera de alcance (Auth::autorizar)
        Controlador-->>Cuenta: 403 · sin escrituras
    else rol y recurso autorizados
        Controlador->>Servicio: confirmarReparto(periodo_id, actor_id)
        Servicio->>Repo: iniciarTransaccion()
        Repo->>MySQL: BEGIN
        Servicio->>Repo: releerPeriodoParaActualizar(periodo_id)
        Repo->>MySQL: SELECT ... FOR UPDATE
        MySQL-->>Repo: periodo (verificado dentro de la transacción)
        Repo-->>Servicio: periodo

        alt periodo no Pendiente o sin socios elegibles
            Servicio->>Repo: revertir()
            Repo->>MySQL: ROLLBACK
            Servicio-->>Controlador: ConflictoNegocioException
            Controlador-->>Cuenta: 409 · conflicto de negocio
        else reglas del caso válidas (R01/R02)
            Servicio->>Servicio: calcularLineas(excedente, socios)
            Servicio->>Repo: persistirReparto(lineas, actor_id)
            Repo->>MySQL: INSERT líneas + UPDATE estado + INSERT movimiento

            alt falla una escritura
                MySQL-->>Repo: error de persistencia
                Repo-->>Servicio: excepción
                Servicio->>Repo: revertir()
                Repo->>MySQL: ROLLBACK
                Servicio-->>Controlador: RuntimeException (500)
                Controlador-->>Cuenta: 500 · error controlado, operación revertida
            else escrituras correctas
                Servicio->>Repo: confirmarTransaccion()
                Repo->>MySQL: COMMIT
                Servicio-->>Controlador: líneas confirmadas
                Controlador-->>Cuenta: 303 → GET accion=detalle (resultado)
            end
        end
    end
```

Correspondencia con el código:

| Paso del diagrama | Código |
|---|---|
| Leer recurso y alcance | `Controlador::procesarConfirmar()` → `RepositorioPDO::buscarPeriodo()` |
| 403 sin escrituras | `Auth::autorizar(['coordinacion'], $periodo['cooperativa_id'])` falla antes de cualquier llamada al servicio |
| BEGIN + releer dentro de la transacción | `RepositorioCaso::iniciarTransaccion()` + `releerPeriodoParaActualizar()` (con `SELECT ... FOR UPDATE`) |
| 409 conflicto de negocio | `ConflictoNegocioException` en `ServicioCaso::confirmarReparto()` |
| Persistir decisión | `RepositorioPDO::persistirReparto()` (líneas + estado + movimiento, misma transacción) |
| 500 error controlado | `catch (Throwable)` en `ServicioCaso::confirmarReparto()` → `revertir()` + `RuntimeException` |
| COMMIT | `RepositorioCaso::confirmarTransaccion()` |

Ver `pruebas/P07_fallo_despues_escritura.php` para la reproducción real de la rama de fallo tras una escritura.
