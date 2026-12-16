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

// Cómo se provoca el fallo (base de pruebas): se crea un TRIGGER BEFORE INSERT sobre `movimientos`
// que lanza un SIGNAL. Así el INSERT del historial falla DESPUÉS de que el servicio ya escribió las
// líneas y el cambio de estado dentro de la transacción: es un error real de MySQL al guardar el
// movimiento, sin mockear PDO ni tocar el código entregado.
$pdo->exec("DROP TRIGGER IF EXISTS trg_p07_falla_movimiento");
$pdo->exec("CREATE TRIGGER trg_p07_falla_movimiento BEFORE INSERT ON movimientos FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'P07: fallo provocado al guardar el movimiento'");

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

// Verifica la reversión de TODOS los cambios: estado, líneas e historial.
$estado = $pdo->query("SELECT estado FROM periodos_solares WHERE id=$periodoId")->fetchColumn();
echo ($estado === 'Pendiente' ? "[OK] " : "[FALLA] ") . "periodo sigue Pendiente (estado=$estado)\n";
$nLineas = (int) $pdo->query("SELECT COUNT(*) FROM lineas_reparto WHERE periodo_id=$periodoId")->fetchColumn();
echo ($nLineas === 0 ? "[OK] " : "[FALLA] ") . "las 3 líneas escritas antes del fallo se revirtieron (líneas=$nLineas)\n";
$nMov = (int) $pdo->query("SELECT COUNT(*) FROM movimientos WHERE periodo_id=$periodoId")->fetchColumn();
echo ($nMov === 0 ? "[OK] " : "[FALLA] ") . "sin historial parcial (movimientos=$nMov)\n";

// Ejecuta después la operación SIN el fallo: quita el trigger y confirma de nuevo.
$pdo->exec("DROP TRIGGER trg_p07_falla_movimiento");
$lineasOk = $servicio->confirmarReparto($periodoId, $actorId);
$estadoFinal = $pdo->query("SELECT estado FROM periodos_solares WHERE id=$periodoId")->fetchColumn();
echo ($estadoFinal === 'Distribuido' && count($lineasOk) === 3 ? "[OK] " : "[FALLA] ") . "sin el fallo, confirma correctamente (estado=$estadoFinal, líneas=" . count($lineasOk) . ")\n";
