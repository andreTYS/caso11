<?php

namespace App;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Conexión PDO única (singleton por request) hacia MySQL.
 */
final class Db
{
    private static ?PDO $instancia = null;

    public static function conexion(): PDO
    {
        if (self::$instancia !== null) {
            return self::$instancia;
        }

        $configPath = __DIR__ . '/../config/config.php';
        if (!file_exists($configPath)) {
            // Permite correr sin config/config.php real usando config/ejemplo.php como fallback de desarrollo.
            $configPath = __DIR__ . '/../config/ejemplo.php';
        }
        $config = require $configPath;
        $db = $config['db'];

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'],
            $db['port'],
            $db['nombre'],
            $db['charset']
        );

        try {
            self::$instancia = new PDO($dsn, $db['usuario'], $db['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('No se pudo conectar a MySQL: ' . $e->getMessage(), 0, $e);
        }

        return self::$instancia;
    }

    /** Útil para pruebas: fuerza una conexión nueva con config distinta. */
    public static function reiniciar(): void
    {
        self::$instancia = null;
    }
}
