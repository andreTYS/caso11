<?php

namespace App\Repositorio;

/**
 * Puerto de acceso a datos del caso. ServicioCaso depende de esta interfaz,
 * nunca de PDO directamente, para que la regla de negocio sea independiente
 * del motor de persistencia. Los nombres siguen el diagrama de secuencia
 * de CU03 (Confirmar reparto).
 */
interface RepositorioCaso
{
    public function buscarPeriodo(int $periodoId): ?array;

    public function buscarCooperativaPorCodigo(string $codigo): ?array;

    /** Socios activos a la fecha de corte y con peso positivo, de la cooperativa del periodo. */
    public function buscarSociosElegibles(int $cooperativaId, string $fechaCorte): array;

    public function existeCodigoPeriodo(int $cooperativaId, string $codigo): bool;

    public function crearPeriodoPendiente(int $cooperativaId, string $codigo, string $fechaCorte, int $excedenteWh): int;

    // --- Operación atómica CU03 (ver diagrama de secuencia) --------------

    /** BEGIN. */
    public function iniciarTransaccion(): void;

    /** Relee el periodo DENTRO de la transacción (SELECT ... FOR UPDATE) para evitar carreras. */
    public function releerPeriodoParaActualizar(int $periodoId): ?array;

    /** ROLLBACK. */
    public function revertir(): void;

    /** Inserta líneas + cambia estado a Distribuido + registra movimiento. No hace commit. */
    public function persistirReparto(int $periodoId, array $lineas, int $actorId): void;

    /** COMMIT. */
    public function confirmarTransaccion(): void;

    // ---------------------------------------------------------------------

    public function anularRepartoAtomico(int $periodoId, string $motivo, int $actorId): void;

    /** @return array{total_distribuido_vigente:int, por_estado: array<string,int>} */
    public function resumen(int $cooperativaId, string $desde, string $hasta): array;

    public function lineasDePeriodo(int $periodoId): array;

    public function registrarMovimiento(int $periodoId, int $actorId, string $accion, ?string $detalle): void;
}
