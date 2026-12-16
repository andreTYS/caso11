<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use App\Db;
use App\Repositorio\RepositorioPDO;
use App\Servicio\ServicioCaso;

echo "=== P01 · Unidad sobrante ===\n";
restaurarEstadoInicial();
$pdo = Db::conexion();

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

$esperado = ['02' => 4, '05' => 3, '08' => 3];
$ok = $porCodigo === $esperado && array_sum($porCodigo) === 10;
echo $ok ? "[OK] " : "[FALLA] ";
echo "02,05,08 = " . json_encode($porCodigo) . " (esperado " . json_encode($esperado) . ")\n";

$estado = $pdo->query("SELECT estado FROM periodos_solares WHERE id=$periodoId")->fetchColumn();
echo ($estado === 'Distribuido' ? "[OK] " : "[FALLA] ") . "estado=$estado (esperado Distribuido)\n";

$sinLinea = $pdo->query("SELECT COUNT(*) FROM lineas_reparto l JOIN socios s ON s.id=l.socio_id WHERE l.periodo_id=$periodoId AND s.codigo IN ('09','11')")->fetchColumn();
echo ((int) $sinLinea === 0 ? "[OK] " : "[FALLA] ") . "socios 09 y 11 sin líneas (count=$sinLinea)\n";

echo "commit de referencia: " . trim((string) shell_exec('git -C ' . escapeshellarg(dirname(__DIR__)) . ' rev-parse --short HEAD 2>/dev/null')) . "\n";
