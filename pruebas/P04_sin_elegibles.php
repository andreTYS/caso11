<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use App\Db;
use App\Repositorio\RepositorioPDO;
use App\Servicio\ServicioCaso;
use App\Servicio\ConflictoNegocioException;

echo "=== P04 · Sin elegibles ===\n";
restaurarEstadoInicial();
$pdo = Db::conexion();

// Inactiva a 02, 05 y 08 ANTES del corte (30/11): fecha_baja = 01/11.
$pdo->exec("UPDATE socios SET fecha_baja='2026-11-01' WHERE cooperativa_id=1 AND codigo IN ('02','05','08')");

$periodoId = (int) $pdo->query("SELECT id FROM periodos_solares WHERE codigo='P-08'")->fetchColumn();
$repo = new RepositorioPDO($pdo);
$servicio = new ServicioCaso($repo);
$actorId = (int) $pdo->query("SELECT id FROM cuentas WHERE usuario='coord.norte'")->fetchColumn();

try {
    $servicio->confirmarReparto($periodoId, $actorId);
    echo "[FALLA] debía rechazar por falta de elegibles\n";
} catch (ConflictoNegocioException $e) {
    echo "[OK] rechazado: " . $e->getMessage() . "\n";
}

$estado = $pdo->query("SELECT estado FROM periodos_solares WHERE id=$periodoId")->fetchColumn();
echo ($estado === 'Pendiente' ? "[OK] " : "[FALLA] ") . "P-08 sigue Pendiente (estado=$estado)\n";

$cnt = (int) $pdo->query("SELECT COUNT(*) FROM lineas_reparto WHERE periodo_id=$periodoId")->fetchColumn();
echo ($cnt === 0 ? "[OK] " : "[FALLA] ") . "no se crean líneas (count=$cnt)\n";
