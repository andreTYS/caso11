<?php

namespace App;

use PDO;

/**
 * Sesión de PHP entre peticiones + CU06 (validar permiso y alcance).
 *
 * rolesPorAmbito se guarda en sesión como: [ ['rol' => 'coordinacion', 'cooperativa_id' => 1], ... ]
 * La decisión de autorización usa el rol Y el recurso (cooperativa_id) cargado desde la base,
 * nunca un dato que venga crudo del cliente.
 */
final class Auth
{
    public static function iniciar(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public static function haySesion(): bool
    {
        self::iniciar();
        return isset($_SESSION['cuenta_id']);
    }

    public static function requiereSesion(): void
    {
        self::iniciar();
        if (!self::haySesion()) {
            http_response_code(303);
            header('Location: /index.php?accion=login');
            exit;
        }
    }

    public static function login(PDO $pdo, string $usuario, string $password): bool
    {
        self::iniciar();

        $stmt = $pdo->prepare('SELECT id, usuario, password_hash, nombre FROM cuentas WHERE usuario = ?');
        $stmt->execute([$usuario]);
        $cuenta = $stmt->fetch();

        if (!$cuenta || !password_verify($password, $cuenta['password_hash'])) {
            return false;
        }

        $stmtRoles = $pdo->prepare('SELECT rol, cooperativa_id FROM cuenta_roles WHERE cuenta_id = ?');
        $stmtRoles->execute([$cuenta['id']]);
        $roles = $stmtRoles->fetchAll();

        $_SESSION['cuenta_id'] = (int) $cuenta['id'];
        $_SESSION['cuenta_nombre'] = $cuenta['nombre'];
        $_SESSION['roles_por_ambito'] = $roles;

        return true;
    }

    public static function logout(): void
    {
        self::iniciar();
        $_SESSION = [];
        session_destroy();
    }

    public static function cuentaId(): ?int
    {
        self::iniciar();
        return $_SESSION['cuenta_id'] ?? null;
    }

    /** @return array<int,array{rol:string,cooperativa_id:int}> */
    public static function rolesPorAmbito(): array
    {
        self::iniciar();
        return $_SESSION['roles_por_ambito'] ?? [];
    }

    /**
     * CU06 · Validar permiso y alcance.
     * $rolesRequeridos: uno o varios roles válidos para la acción (ej. ['coordinacion']).
     * $cooperativaId: recurso cargado desde la base (nunca desde el POST crudo sin verificar).
     */
    public static function autorizar(array $rolesRequeridos, int $cooperativaId): bool
    {
        foreach (self::rolesPorAmbito() as $r) {
            if (in_array($r['rol'], $rolesRequeridos, true) && (int) $r['cooperativa_id'] === $cooperativaId) {
                return true;
            }
        }
        return false;
    }

    /** Auditoría consulta su ámbito asignado: lista de cooperativa_id donde tiene rol auditoria. */
    public static function ambitoAuditoria(): array
    {
        $ids = [];
        foreach (self::rolesPorAmbito() as $r) {
            if ($r['rol'] === 'auditoria') {
                $ids[] = (int) $r['cooperativa_id'];
            }
        }
        return $ids;
    }
}
