<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use App\Db;
use App\Repositorio\RepositorioPDO;
use App\Servicio\ServicioCaso;

echo "=== P02 · Residuos distintos ===\n";
restaurarEstadoInicial();
$pdo = Db::conexion();

// Ajusta los pesos de los tres elegibles de P-08 a 1, 2 y 4 para este escenario.
$pdo->exec("UPDATE socios SET peso=1 WHERE cooperativa_id=1 AND codigo='02'");
$pdo->exec("UPDATE socios SET peso=2 WHERE cooperativa_id=1 AND codigo='05'");
$pdo->exec("UPDATE socios SET peso=4 WHERE cooperativa_id=1 AND codigo='08'");

$periodoId = (int) $pdo->query("SELECT id FROM periodos_solares WHERE codigo='P-08'")->fetchColumn();
$repo = new RepositorioPDO($pdo);
$servicio = new ServicioCaso($repo);
$actorId = (int) $pdo->query("SELECT id FROM cuentas WHERE usuario='coord.norte'")->fetchColumn();

$lineas = $servicio->confirmarReparto($periodoId, $actorId);

$porCodigo = [];
foreach ($lineas as $l) {
    $cod = $pdo->prepare('SELECT codigo FROM socios WHERE id=?');
    $cod->execute([$l['socio_id']]);
    $porCodigo[$cod->fetchColumn()] = $l['unidades_wh'];
}

$esperado = ['02' => 1, '05' => 3, '08' => 6];
$ok = $porCodigo === $esperado && array_sum($porCodigo) === 10;
echo $ok ? "[OK] " : "[FALLA] ";
echo json_encode($porCodigo) . " (esperado " . json_encode($esperado) . ", total sin modificar = 10)\n";
