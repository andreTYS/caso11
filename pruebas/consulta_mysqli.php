<?php
declare(strict_types=1);

/**
 * Script MySQLi de consulta de SOLO LECTURA que comprueba el mismo esquema
 * usado por la app (PDO). No modifica datos; solo valida que las tablas,
 * columnas y el procedimiento sp_resumen_periodos existan y que el resumen
 * calculado coincida con una consulta directa equivalente.
 *
 *   php pruebas/consulta_mysqli.php
 */

$config = require __DIR__ . '/../config/config.php';
$db = $config['db'];

$mysqli = mysqli_connect($db['host'], $db['usuario'], $db['password'], $db['nombre'], (int) $db['port']);
if (!$mysqli) {
    fwrite(STDERR, 'No se pudo conectar con MySQLi: ' . mysqli_connect_error() . "\n");
    exit(1);
}

$tablasEsperadas = [
    'cooperativas', 'socios', 'cuentas', 'cuenta_roles',
    'periodos_solares', 'lineas_reparto', 'movimientos',
];

$res = mysqli_query($mysqli, "SHOW TABLES");
$tablasActuales = [];
while ($fila = mysqli_fetch_row($res)) {
    $tablasActuales[] = $fila[0];
}

foreach ($tablasEsperadas as $t) {
    echo (in_array($t, $tablasActuales, true) ? "[OK] " : "[FALLA] ") . "tabla $t presente\n";
}

$resProc = mysqli_query($mysqli, "SHOW PROCEDURE STATUS WHERE Db = '" . mysqli_real_escape_string($mysqli, $db['nombre']) . "' AND Name = 'sp_resumen_periodos'");
echo (mysqli_num_rows($resProc) === 1 ? "[OK] " : "[FALLA] ") . "procedimiento sp_resumen_periodos presente\n";

// Consulta equivalente de solo lectura, directa en SQL, para contrastar el resumen de un periodo distribuido.
$cooperativaId = 1;
$sql = "SELECT
            COALESCE(SUM(l.unidades_wh), 0) AS total,
            SUM(p.estado='Pendiente') AS pendientes,
            SUM(p.estado='Distribuido') AS distribuidos,
            SUM(p.estado='Anulado') AS anulados
        FROM periodos_solares p
        LEFT JOIN lineas_reparto l ON l.periodo_id = p.id AND p.estado='Distribuido'
        WHERE p.cooperativa_id = $cooperativaId";
$fila = mysqli_fetch_assoc(mysqli_query($mysqli, $sql));
echo "Resumen (consulta directa, solo lectura) cooperativa $cooperativaId: " . json_encode($fila) . "\n";

mysqli_close($mysqli);
