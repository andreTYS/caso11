<?php

namespace App\Repositorio;

use PDO;
use RuntimeException;

final class RepositorioPDO implements RepositorioCaso
{
    public function __construct(private PDO $pdo)
    {
    }

    public function buscarPeriodo(int $periodoId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, c.codigo AS cooperativa_codigo
             FROM periodos_solares p
             JOIN cooperativas c ON c.id = p.cooperativa_id
             WHERE p.id = ?'
        );
        $stmt->execute([$periodoId]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function buscarCooperativaPorCodigo(string $codigo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM cooperativas WHERE codigo = ?');
        $stmt->execute([$codigo]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function buscarSociosElegibles(int $cooperativaId, string $fechaCorte): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, codigo, peso
             FROM socios
             WHERE cooperativa_id = ?
               AND peso > 0
               AND fecha_alta <= ?
               AND (fecha_baja IS NULL OR fecha_baja > ?)
             ORDER BY CAST(codigo AS UNSIGNED) ASC, codigo ASC'
        );
        $stmt->execute([$cooperativaId, $fechaCorte, $fechaCorte]);
        return $stmt->fetchAll();
    }

    public function existeCodigoPeriodo(int $cooperativaId, string $codigo): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM periodos_solares WHERE cooperativa_id = ? AND codigo = ?');
        $stmt->execute([$cooperativaId, $codigo]);
        return (bool) $stmt->fetchColumn();
    }

    public function crearPeriodoPendiente(int $cooperativaId, string $codigo, string $fechaCorte, int $excedenteWh): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO periodos_solares (cooperativa_id, codigo, fecha_corte, excedente_wh, estado)
             VALUES (?, ?, ?, ?, "Pendiente")'
        );
        $stmt->execute([$cooperativaId, $codigo, $fechaCorte, $excedenteWh]);
        return (int) $this->pdo->lastInsertId();
    }

    public function iniciarTransaccion(): void
    {
        $this->pdo->beginTransaction();
    }

    public function releerPeriodoParaActualizar(int $periodoId): ?array
    {
        // SELECT ... FOR UPDATE dentro de la transacción: evita que dos confirmaciones
        // concurrentes sobre el mismo periodo pasen ambas la validación de estado.
        $stmt = $this->pdo->prepare(
            'SELECT p.*, c.codigo AS cooperativa_codigo
             FROM periodos_solares p
             JOIN cooperativas c ON c.id = p.cooperativa_id
             WHERE p.id = ?
             FOR UPDATE'
        );
        $stmt->execute([$periodoId]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function revertir(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    public function persistirReparto(int $periodoId, array $lineas, int $actorId): void
    {
        $stmtLinea = $this->pdo->prepare(
            'INSERT INTO lineas_reparto (periodo_id, socio_id, peso_aplicado, unidades_wh, residuo)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($lineas as $l) {
            $stmtLinea->execute([
                $periodoId,
                $l['socio_id'],
                $l['peso_aplicado'],
                $l['unidades_wh'],
                $l['residuo'],
            ]);
        }

        $stmtEstado = $this->pdo->prepare(
            'UPDATE periodos_solares SET estado = "Distribuido" WHERE id = ?'
        );
        $stmtEstado->execute([$periodoId]);

        $this->registrarMovimiento($periodoId, $actorId, 'confirmar_reparto', 'Reparto confirmado con ' . count($lineas) . ' línea(s)');
    }

    public function confirmarTransaccion(): void
    {
        $this->pdo->commit();
    }

    public function anularRepartoAtomico(int $periodoId, string $motivo, int $actorId): void
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT estado FROM periodos_solares WHERE id = ? FOR UPDATE');
            $stmt->execute([$periodoId]);
            $fila = $stmt->fetch();

            if (!$fila || $fila['estado'] !== 'Distribuido') {
                $this->pdo->rollBack();
                throw new RuntimeException('Solo se puede anular un reparto en estado Distribuido.');
            }

            $upd = $this->pdo->prepare(
                'UPDATE periodos_solares SET estado = "Anulado", motivo_anulacion = ? WHERE id = ?'
            );
            $upd->execute([$motivo, $periodoId]);

            // Las líneas originales y su fecha se conservan: no se tocan ni se borran.
            $this->registrarMovimiento($periodoId, $actorId, 'anular_reparto', $motivo);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function resumen(int $cooperativaId, string $desde, string $hasta): array
    {
        $stmt = $this->pdo->prepare('CALL sp_resumen_periodos(?, ?, ?)');
        $stmt->execute([$cooperativaId, $desde, $hasta]);
        $totalFila = $stmt->fetch();
        $stmt->nextRowset();

        $porEstado = ['Pendiente' => 0, 'Distribuido' => 0, 'Anulado' => 0];
        while ($fila = $stmt->fetch()) {
            $porEstado[$fila['estado']] = (int) $fila['cantidad'];
        }
        // Agota los rowsets restantes para poder reutilizar la conexión.
        while ($stmt->nextRowset()) {
            // no-op
        }

        return [
            'total_distribuido_vigente' => (int) ($totalFila['total_distribuido_vigente'] ?? 0),
            'por_estado' => $porEstado,
        ];
    }

    public function lineasDePeriodo(int $periodoId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.*, s.codigo AS socio_codigo
             FROM lineas_reparto l
             JOIN socios s ON s.id = l.socio_id
             WHERE l.periodo_id = ?
             ORDER BY CAST(s.codigo AS UNSIGNED) ASC, s.codigo ASC'
        );
        $stmt->execute([$periodoId]);
        return $stmt->fetchAll();
    }

    public function registrarMovimiento(int $periodoId, int $actorId, string $accion, ?string $detalle): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO movimientos (periodo_id, actor_id, accion, detalle) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$periodoId, $actorId, $accion, $detalle]);
    }
}
