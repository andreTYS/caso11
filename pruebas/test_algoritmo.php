<?php

declare(strict_types=1);

/**
 * Prueba unitaria PURA del algoritmo de reparto (R01/R02), sin tocar MySQL.
 * Corresponde a la parte de cálculo de P01, P02 y P03. Se puede ejecutar
 * en cualquier máquina con PHP, sin levantar base de datos:
 *
 *   php pruebas/test_algoritmo.php
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Servicio\ServicioCaso;
use App\Servicio\ConflictoNegocioException;

function socios(array $pares): array
{
    // $pares: ['02' => 1, '05' => 1, ...] -> ids ficticios 1..n en el mismo orden
    $out = [];
    $i = 1;
    foreach ($pares as $codigo => $peso) {
        $out[] = ['id' => $i++, 'codigo' => (string) $codigo, 'peso' => $peso];
    }
    return $out;
}

function lineasPorCodigo(array $lineas, array $socios): array
{
    $codigoPorId = [];
    foreach ($socios as $s) {
        $codigoPorId[$s['id']] = $s['codigo'];
    }
    $out = [];
    foreach ($lineas as $l) {
        $out[$codigoPorId[$l['socio_id']]] = $l['unidades_wh'];
    }
    return $out;
}

$fallos = 0;

function verificar(string $nombre, $esperado, $real, int &$fallos): void
{
    if ($esperado === $real) {
        echo "[OK] $nombre\n";
    } else {
        $fallos++;
        echo "[FALLA] $nombre -> esperado=" . json_encode($esperado) . " real=" . json_encode($real) . "\n";
    }
}

// --- P01 · Unidad sobrante --------------------------------------------
// P-08: 10 Wh, socios 02,05,08 peso 1 (09 inactivo y 11 peso 0 ya excluidos antes de llamar)
$s = socios(['02' => 1, '05' => 1, '08' => 1]);
$lineas = ServicioCaso::calcularLineas(10, $s);
$resultado = lineasPorCodigo($lineas, $s);
verificar('P01 · 02=4,05=3,08=3 (suma 10)', ['02' => 4, '05' => 3, '08' => 3], $resultado, $fallos);
verificar('P01 · suma total = excedente', 10, array_sum($resultado), $fallos);

// --- P02 · Residuos distintos ------------------------------------------
$s2 = socios(['02' => 1, '05' => 2, '08' => 4]);
$lineas2 = ServicioCaso::calcularLineas(10, $s2);
$resultado2 = lineasPorCodigo($lineas2, $s2);
verificar('P02 · 1,3,6 Wh respectivamente', ['02' => 1, '05' => 3, '08' => 6], $resultado2, $fallos);
verificar('P02 · suma total = excedente', 10, array_sum($resultado2), $fallos);

// --- P03 · Cero distribuible --------------------------------------------
$s3 = socios(['02' => 1, '05' => 1, '08' => 1]);
$lineas3 = ServicioCaso::calcularLineas(0, $s3);
$resultado3 = lineasPorCodigo($lineas3, $s3);
verificar('P03 · tres líneas de 0', ['02' => 0, '05' => 0, '08' => 0], $resultado3, $fallos);

// --- R02 · Sin socios elegibles -> rechazar -----------------------------
try {
    ServicioCaso::calcularLineas(10, []);
    echo "[FALLA] R02 · debía lanzar ConflictoNegocioException con lista vacía\n";
    $fallos++;
} catch (ConflictoNegocioException $e) {
    echo "[OK] R02 · lista vacía rechazada (" . $e->getMessage() . ")\n";
}

// --- Variación individual de la demostración ----------------------------
// El docente añade al socio 13 con peso 2, los demás en 1 (02,05,08 peso 1; 13 peso 2). Excedente 10 Wh.
// Predicción: sumaPesos=5. 02:10*1/5=2 r0; 05:2 r0; 08:2 r0; 13:10*2/5=4 r0. Suma=10, sin sobrantes -> sin empates que resolver.
$s4 = socios(['02' => 1, '05' => 1, '08' => 1, '13' => 2]);
$lineas4 = ServicioCaso::calcularLineas(10, $s4);
$resultado4 = lineasPorCodigo($lineas4, $s4);
verificar('Variación docente · 02=2,05=2,08=2,13=4', ['02' => 2, '05' => 2, '08' => 2, '13' => 4], $resultado4, $fallos);

// El resultado no depende del orden de lectura de los socios (se reordena por código al final):
$s4b = socios(['13' => 2, '08' => 1, '02' => 1, '05' => 1]);
$lineas4b = ServicioCaso::calcularLineas(10, $s4b);
$resultado4b = lineasPorCodigo($lineas4b, $s4b);
verificar('Variación docente · estable ante cambio de orden de lectura', $resultado4, $resultado4b, $fallos);

echo "\n" . ($fallos === 0 ? "TODAS LAS PRUEBAS DEL ALGORITMO PASARON\n" : "$fallos prueba(s) fallaron\n");
exit($fallos === 0 ? 0 : 1);
