<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use App\Db;
use App\Repositorio\RepositorioPDO;
use App\Servicio\ServicioCaso;

echo "=== P07 · Fallo después de una escritura ===\n";
restaurarEstadoInicial();
$pdo = Db::conexion();

$periodoId = (int) $pdo->query("SELECT id FROM periodos_solares WHERE codigo='P-08'")->fetchColumn();
$socio05Id = (int) $pdo->query("SELECT id FROM socios WHERE cooperativa_id=1 AND codigo='05'")->fetchColumn();

// Cómo se provoca el fallo: se inserta de antemano, en una transacción YA COMMITEADA
// (fuera del flujo de CU03), una línea para el socio 05 en este periodo. La restricción
// UNIQUE (periodo_id, socio_id) hará que, cuando el servicio intente insertar su propia
// línea para 05 (tras haber insertado ya la de 02), el INSERT falle con un duplicado:
// un error real de persistencia ocurrido DESPUÉS de la primera escritura del escenario válido.
$pdo->exec("INSERT INTO lineas_reparto (periodo_id, socio_id, peso_aplicado, unidades_wh, residuo) VALUES ($periodoId, $socio05Id, 999, 999, 0)");

$repo = new RepositorioPDO($pdo);
$servicio = new ServicioCaso($repo);
$actorId = (int) $pdo->query("SELECT id FROM cuentas WHERE usuario='coord.norte'")->fetchColumn();

$fallo = false;
try {
    $servicio->confirmarReparto($periodoId, $actorId);
} catch (\RuntimeException $e) {
    $fallo = true;
    echo "[OK] error de persistencia controlado: " . $e->getMessage() . "\n";
}
echo ($fallo ? "[OK] " : "[FALLA] ") . "se forzó el fallo tras la primera escritura\n";

// Verifica la reversión de TODOS los cambios del escenario fallido:
// el periodo sigue Pendiente y solo queda la línea "999" que insertamos antes de la transacción
// (no la de 02, que sí se había escrito y debió revertirse).
$estado = $pdo->query("SELECT estado FROM periodos_solares WHERE id=$periodoId")->fetchColumn();
echo ($estado === 'Pendiente' ? "[OK] " : "[FALLA] ") . "periodo sigue Pendiente (estado=$estado)\n";

$lineas = $pdo->query("SELECT socio_id, unidades_wh FROM lineas_reparto WHERE periodo_id=$periodoId")->fetchAll();
$soloLaPrevia = count($lineas) === 1 && (int) $lineas[0]['socio_id'] === $socio05Id && (int) $lineas[0]['unidades_wh'] === 999;
echo ($soloLaPrevia ? "[OK] " : "[FALLA] ") . "solo persiste la línea previa a la transacción, la de 02 se revirtió: " . json_encode($lineas) . "\n";

// Ejecuta después la operación SIN el fallo: quita la línea provocadora y confirma de nuevo.
$pdo->exec("DELETE FROM lineas_reparto WHERE periodo_id=$periodoId AND socio_id=$socio05Id");
$lineasOk = $servicio->confirmarReparto($periodoId, $actorId);
$estadoFinal = $pdo->query("SELECT estado FROM periodos_solares WHERE id=$periodoId")->fetchColumn();
echo ($estadoFinal === 'Distribuido' && count($lineasOk) === 3 ? "[OK] " : "[FALLA] ") . "sin el fallo, confirma correctamente (estado=$estadoFinal, líneas=" . count($lineasOk) . ")\n";
