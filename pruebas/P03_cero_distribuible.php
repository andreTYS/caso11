<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use App\Db;
use App\Repositorio\RepositorioPDO;
use App\Servicio\ServicioCaso;

echo "=== P03 · Cero distribuible ===\n";
restaurarEstadoInicial();
$pdo = Db::conexion();

// Periodo equivalente con 0 Wh (mismos socios elegibles que P-08).
$pdo->exec("INSERT INTO periodos_solares (cooperativa_id, codigo, fecha_corte, excedente_wh, estado) VALUES (1, 'P-08-CERO', '2026-11-30', 0, 'Pendiente')");
$periodoId = (int) $pdo->lastInsertId();

$repo = new RepositorioPDO($pdo);
$servicio = new ServicioCaso($repo);
$actorId = (int) $pdo->query("SELECT id FROM cuentas WHERE usuario='coord.norte'")->fetchColumn();

$lineas = $servicio->confirmarReparto($periodoId, $actorId);

$ok = count($lineas) === 3 && array_sum(array_column($lineas, 'unidades_wh')) === 0;
echo ($ok ? "[OK] " : "[FALLA] ") . "tres líneas de 0 (" . json_encode(array_column($lineas, 'unidades_wh')) . ")\n";

$estado = $pdo->query("SELECT estado FROM periodos_solares WHERE id=$periodoId")->fetchColumn();
echo ($estado === 'Distribuido' ? "[OK] " : "[FALLA] ") . "estado=$estado (esperado Distribuido)\n";
