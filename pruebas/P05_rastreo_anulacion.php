<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use App\Db;
use App\Repositorio\RepositorioPDO;
use App\Servicio\ServicioCaso;

echo "=== P05 · Rastreo tras anulación ===\n";
restaurarEstadoInicial();
$pdo = Db::conexion();

$periodoId = (int) $pdo->query("SELECT id FROM periodos_solares WHERE codigo='P-08'")->fetchColumn();
$cooperativaId = (int) $pdo->query("SELECT cooperativa_id FROM periodos_solares WHERE id=$periodoId")->fetchColumn();
$repo = new RepositorioPDO($pdo);
$servicio = new ServicioCaso($repo);
$actorId = (int) $pdo->query("SELECT id FROM cuentas WHERE usuario='coord.norte'")->fetchColumn();

$servicio->confirmarReparto($periodoId, $actorId);
$servicio->anularReparto($periodoId, $actorId, 'Error en el registro del excedente del periodo');

// Se conservan 4, 3 y 3 Wh históricas.
$lineas = $repo->lineasDePeriodo($periodoId);
$porCodigo = [];
foreach ($lineas as $l) {
    $porCodigo[$l['socio_codigo']] = (int) $l['unidades_wh'];
}
$ok = $porCodigo === ['02' => 4, '05' => 3, '08' => 3];
echo ($ok ? "[OK] " : "[FALLA] ") . "líneas originales conservadas: " . json_encode($porCodigo) . "\n";

$estado = $pdo->query("SELECT estado, motivo_anulacion FROM periodos_solares WHERE id=$periodoId")->fetch();
echo ($estado['estado'] === 'Anulado' ? "[OK] " : "[FALLA] ") . "estado=Anulado, motivo='" . $estado['motivo_anulacion'] . "'\n";

// La contribución al informe vigente pasa a 0 (resumen solo suma periodos Distribuido).
$resumen = $repo->resumen($cooperativaId, '2026-01-01', '2026-12-31');
echo (($resumen['total_distribuido_vigente'] === 0) ? "[OK] " : "[FALLA] ") . "total_distribuido_vigente=" . $resumen['total_distribuido_vigente'] . " (esperado 0)\n";
echo "por_estado=" . json_encode($resumen['por_estado']) . "\n";

$mov = $pdo->query("SELECT accion, detalle FROM movimientos WHERE periodo_id=$periodoId ORDER BY id")->fetchAll();
echo "[OK] historial de movimientos: " . json_encode($mov) . "\n";
