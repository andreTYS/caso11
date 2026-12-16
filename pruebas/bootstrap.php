<?php

declare(strict_types=1);

/**
 * Bootstrap compartido por los scripts de pruebas/P0*.php.
 * Requiere una base MySQL ya creada con sql/schema.sql importado
 * (ese script ya truncará y repoblará los datos ficticios cada vez
 * que se ejecute, porque empieza con DROP DATABASE / CREATE DATABASE).
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Db;

function restaurarEstadoInicial(): void
{
    $config = require __DIR__ . '/../config/config.php';
    $db = $config['db'];

    $mysqlCmd = sprintf(
        'mysql --host=%s --port=%d --user=%s %s %s < %s',
        escapeshellarg($db['host']),
        (int) $db['port'],
        escapeshellarg($db['usuario']),
        $db['password'] !== '' ? '--password=' . escapeshellarg($db['password']) : '',
        escapeshellarg($db['nombre']),
        escapeshellarg(__DIR__ . '/../sql/schema.sql')
    );
    // Nota: sql/schema.sql hace DROP/CREATE DATABASE caso11, así que esto
    // "restaura el estado inicial entre escenarios" como pide el enunciado.
    exec($mysqlCmd, $salida, $codigo);
    if ($codigo !== 0) {
        fwrite(STDERR, "No se pudo restaurar el esquema automáticamente. Impórtalo a mano:\n  mysql -u root -p < sql/schema.sql\n");
    }
    Db::reiniciar();
}

/** Genera un hash real para "demo1234" y lo muestra, útil para refrescar sql/schema.sql. */
function imprimirHashDemo(): void
{
    echo password_hash('demo1234', PASSWORD_BCRYPT), "\n";
}

function pdoConCuenta(int $cuentaId): \PDO
{
    return Db::conexion();
}

/**
 * Simula sesión de PHP para los scripts de prueba (que corren por CLI, sin HTTP).
 * Arranca la sesión una sola vez antes de poblar $_SESSION: así, llamadas
 * posteriores de Auth::iniciar() (session_start ya activo) no la pisan.
 */
function simularSesion(int $cuentaId, array $rolesPorAmbito): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION = [
        'cuenta_id' => $cuentaId,
        'cuenta_nombre' => 'prueba-cli',
        'roles_por_ambito' => $rolesPorAmbito,
    ];
}
