<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use App\Auth;
use App\Controlador\Controlador;
use App\Db;
use App\Repositorio\RepositorioPDO;

echo "=== P06 · Mismo rol, recurso ajeno ===\n";
restaurarEstadoInicial();
$pdo = Db::conexion();

$periodoId = (int) $pdo->query("SELECT id FROM periodos_solares WHERE codigo='P-08'")->fetchColumn();
$repo = new RepositorioPDO($pdo);
$controlador = new Controlador($pdo, $repo);

// Cuenta autorizada para CU03 sobre Solar Norte (recurso correcto).
$autorizada = (int) $pdo->query("SELECT id FROM cuentas WHERE usuario='coord.norte'")->fetchColumn();
// Misma función (rol 'coordinacion'), pero asignada SOLO a Solar Valle (ámbito ajeno al recurso).
$ajena = (int) $pdo->query("SELECT id FROM cuentas WHERE usuario='coord.valle'")->fetchColumn();

simularSesion($ajena, [['rol' => 'coordinacion', 'cooperativa_id' => 2]]);

$estadoAntes = $pdo->query("SELECT estado FROM periodos_solares WHERE id=$periodoId")->fetchColumn();
$lineasAntes = (int) $pdo->query("SELECT COUNT(*) FROM lineas_reparto WHERE periodo_id=$periodoId")->fetchColumn();
$historialAntes = (int) $pdo->query("SELECT COUNT(*) FROM movimientos WHERE periodo_id=$periodoId")->fetchColumn();

$rechazado = false;
try {
    $controlador->procesarConfirmar($periodoId);
} catch (\Throwable $e) {
    $rechazado = true;
    echo "[OK] rechazado con la cuenta de ámbito ajeno: " . $e->getMessage() . "\n";
}
if (!$rechazado) {
    echo "[FALLA] la cuenta de ámbito ajeno NO debía poder confirmar\n";
}

$estadoDespues = $pdo->query("SELECT estado FROM periodos_solares WHERE id=$periodoId")->fetchColumn();
$lineasDespues = (int) $pdo->query("SELECT COUNT(*) FROM lineas_reparto WHERE periodo_id=$periodoId")->fetchColumn();
$historialDespues = (int) $pdo->query("SELECT COUNT(*) FROM movimientos WHERE periodo_id=$periodoId")->fetchColumn();

echo ($estadoAntes === $estadoDespues ? "[OK] " : "[FALLA] ") . "estado sin cambios ($estadoAntes == $estadoDespues)\n";
echo ($lineasAntes === $lineasDespues ? "[OK] " : "[FALLA] ") . "filas de detalle sin cambios ($lineasAntes == $lineasDespues)\n";
echo ($historialAntes === $historialDespues ? "[OK] " : "[FALLA] ") . "historial sin cambios ($historialAntes == $historialDespues)\n";

// Ahora con la cuenta correctamente autorizada sobre el mismo recurso: debe poder.
simularSesion($autorizada, [['rol' => 'coordinacion', 'cooperativa_id' => 1]]);
try {
    $controlador->procesarConfirmar($periodoId);
    echo "[OK] la cuenta autorizada sobre Solar Norte sí pudo confirmar el mismo recurso\n";
} catch (\Throwable $e) {
    echo "[FALLA] la cuenta autorizada no debía ser rechazada: " . $e->getMessage() . "\n";
}
