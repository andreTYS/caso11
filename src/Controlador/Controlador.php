<?php

namespace App\Controlador;

use App\Auth;
use App\Reporte\ReporteCsv;
use App\Reporte\ReporteVista;
use App\Repositorio\RepositorioCaso;
use App\Servicio\ConflictoNegocioException;
use App\Servicio\ServicioCaso;
use App\Validacion;
use PDO;

/**
 * Controlador PHP. Valida permisos en el servidor, identifica el recurso con
 * datos de la base (nunca con lo que mande el cliente) y la cuenta con la sesión.
 * Consulta por GET, modifica por POST (ver public/index.php).
 */
final class Controlador
{
    public function __construct(private PDO $pdo, private RepositorioCaso $repo)
    {
    }

    // ------------------------- CU01 · Consultas (GET) ----------------------

    public function mostrarDetalle(int $periodoId): string
    {
        $periodo = $this->repo->buscarPeriodo($periodoId);
        if ($periodo === null) {
            http_response_code(404);
            return 'Periodo no encontrado.';
        }

        $cooperativaId = (int) $periodo['cooperativa_id'];
        if (!Auth::autorizar(['operacion', 'coordinacion', 'auditoria'], $cooperativaId)) {
            http_response_code(403);
            return 'Sin permiso sobre esta cooperativa.';
        }

        $socios = $this->repo->buscarSociosElegibles($cooperativaId, $periodo['fecha_corte']);
        $lineas = $periodo['estado'] !== 'Pendiente' ? $this->repo->lineasDePeriodo($periodoId) : [];

        ob_start();
        ?>
        <h2>Periodo <?= htmlspecialchars($periodo['codigo'], ENT_QUOTES) ?> · <?= htmlspecialchars($periodo['cooperativa_codigo'], ENT_QUOTES) ?></h2>
        <p>Corte: <?= htmlspecialchars($periodo['fecha_corte'], ENT_QUOTES) ?> · Excedente: <?= (int) $periodo['excedente_wh'] ?> Wh · Estado: <strong><?= htmlspecialchars($periodo['estado'], ENT_QUOTES) ?></strong></p>
        <?php if ($periodo['estado'] === 'Anulado') : ?>
            <p>Motivo de anulación: <?= htmlspecialchars((string) $periodo['motivo_anulacion'], ENT_QUOTES) ?></p>
        <?php endif; ?>

        <h3>Socios elegibles a la fecha de corte</h3>
        <table border="1" cellpadding="4" cellspacing="0">
            <tr><th>Código</th><th>Peso</th></tr>
            <?php foreach ($socios as $s) : ?>
                <tr><td><?= htmlspecialchars($s['codigo'], ENT_QUOTES) ?></td><td><?= (int) $s['peso'] ?></td></tr>
            <?php endforeach; ?>
        </table>

        <?php if ($lineas) : ?>
            <h3>Líneas del reparto</h3>
            <table border="1" cellpadding="4" cellspacing="0">
                <tr><th>Socio</th><th>Peso aplicado</th><th>Wh asignados</th><th>Residuo</th></tr>
                <?php foreach ($lineas as $l) : ?>
                    <tr>
                        <td><?= htmlspecialchars($l['socio_codigo'], ENT_QUOTES) ?></td>
                        <td><?= (int) $l['peso_aplicado'] ?></td>
                        <td><?= (int) $l['unidades_wh'] ?></td>
                        <td><?= (int) $l['residuo'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
        <?php
        return (string) ob_get_clean();
    }

    public function mostrarResumen(string $cooperativaCodigo, string $desde, string $hasta, string $formato): string
    {
        $cooperativa = $this->repo->buscarCooperativaPorCodigo($cooperativaCodigo);
        if ($cooperativa === null) {
            http_response_code(404);
            return 'Cooperativa no encontrada.';
        }
        $cooperativaId = (int) $cooperativa['id'];

        $esAuditoria = in_array($cooperativaId, Auth::ambitoAuditoria(), true);
        if (!$esAuditoria && !Auth::autorizar(['operacion', 'coordinacion'], $cooperativaId)) {
            http_response_code(403);
            return 'Sin permiso sobre esta cooperativa.';
        }

        $resumen = $this->repo->resumen($cooperativaId, $desde, $hasta);
        $datos = [
            'resumen' => $resumen,
            'cooperativa' => $cooperativaCodigo,
            'cooperativa_codigo' => $cooperativaCodigo,
            'desde' => $desde,
            'hasta' => $hasta,
        ];

        $reporte = $formato === 'csv' ? new ReporteCsv() : new ReporteVista();
        return $reporte->render($datos);
    }

    // ------------------------- CU02 · Preparar periodo (POST) --------------

    public function procesarPreparar(array $post): array
    {
        Validacion::exigir(Validacion::codigoValido($post['cooperativa_codigo'] ?? null), 'Cooperativa inválida.');
        Validacion::exigir(Validacion::codigoValido($post['codigo'] ?? null), 'Código de periodo inválido.');
        Validacion::exigir(Validacion::fechaValida($post['fecha_corte'] ?? null), 'Fecha de corte inválida.');
        Validacion::exigir(Validacion::enteroNoNegativo($post['excedente_wh'] ?? null), 'Excedente debe ser entero no negativo.');

        $cooperativa = $this->repo->buscarCooperativaPorCodigo($post['cooperativa_codigo']);
        Validacion::exigir($cooperativa !== null, 'Cooperativa no encontrada.');
        $cooperativaId = (int) $cooperativa['id'];

        if (!Auth::autorizar(['operacion', 'coordinacion'], $cooperativaId)) {
            http_response_code(403);
            throw new \App\Servicio\PermisoDenegadoException('Sin permiso para preparar periodos en esta cooperativa.');
        }

        if ($this->repo->existeCodigoPeriodo($cooperativaId, $post['codigo'])) {
            http_response_code(409);
            throw new ConflictoNegocioException('Ya existe un periodo con ese código en la cooperativa.');
        }

        $id = $this->repo->crearPeriodoPendiente($cooperativaId, $post['codigo'], $post['fecha_corte'], (int) $post['excedente_wh']);
        $this->repo->registrarMovimiento($id, (int) Auth::cuentaId(), 'preparar_periodo', null);

        return ['periodo_id' => $id];
    }

    // ------------------------- CU03 · Confirmar reparto (POST) -------------

    public function procesarConfirmar(int $periodoId): array
    {
        $periodo = $this->repo->buscarPeriodo($periodoId);
        if ($periodo === null) {
            http_response_code(404);
            throw new \RuntimeException('Periodo no encontrado.');
        }

        // CU06: la decisión usa el rol y el RECURSO cargado desde la base (cooperativa_id del periodo),
        // nunca un cooperativa_id que venga en el POST.
        if (!Auth::autorizar(['coordinacion'], (int) $periodo['cooperativa_id'])) {
            http_response_code(403);
            throw new \App\Servicio\PermisoDenegadoException('Sin permiso: el rol coordinación no está asignado a la cooperativa de este periodo.');
        }

        $servicio = new ServicioCaso($this->repo);
        $lineas = $servicio->confirmarReparto($periodoId, (int) Auth::cuentaId());

        return ['lineas' => $lineas];
    }

    // ------------------------- CU04 · Anular reparto (POST) -----------------

    public function procesarAnular(int $periodoId, string $motivo): void
    {
        $periodo = $this->repo->buscarPeriodo($periodoId);
        if ($periodo === null) {
            http_response_code(404);
            throw new \RuntimeException('Periodo no encontrado.');
        }

        if (!Auth::autorizar(['coordinacion'], (int) $periodo['cooperativa_id'])) {
            http_response_code(403);
            throw new \App\Servicio\PermisoDenegadoException('Sin permiso: el rol coordinación no está asignado a la cooperativa de este periodo.');
        }

        if ($periodo['estado'] !== 'Distribuido') {
            http_response_code(409);
            throw new ConflictoNegocioException('Solo se puede anular desde el estado Distribuido.');
        }

        $servicio = new ServicioCaso($this->repo);
        $servicio->anularReparto($periodoId, (int) Auth::cuentaId(), $motivo);
    }
}
