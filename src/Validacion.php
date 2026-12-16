<?php

namespace App;

/**
 * Funciones de validación reutilizadas en el listado y en los controladores.
 * Todo dato que llega por GET/POST se valida aquí antes de tocar la base.
 */
final class Validacion
{
    public static function codigoValido(?string $v): bool
    {
        return is_string($v) && preg_match('/^[A-Za-z0-9\-]{1,30}$/', $v) === 1;
    }

    public static function fechaValida(?string $v): bool
    {
        if (!is_string($v)) {
            return false;
        }
        $d = \DateTime::createFromFormat('Y-m-d', $v);
        return $d !== false && $d->format('Y-m-d') === $v;
    }

    public static function enteroNoNegativo($v): bool
    {
        if (is_int($v)) {
            return $v >= 0;
        }
        if (!is_string($v) || $v === '') {
            return false;
        }
        return preg_match('/^\d+$/', $v) === 1;
    }

    public static function enteroPositivo($v): bool
    {
        return self::enteroNoNegativo($v) && (int) $v > 0;
    }

    public static function textoNoVacio(?string $v, int $max = 255): bool
    {
        return is_string($v) && trim($v) !== '' && mb_strlen($v) <= $max;
    }

    /** Lanza una excepción de validación legible para el controlador. */
    public static function exigir(bool $condicion, string $mensaje): void
    {
        if (!$condicion) {
            throw new \InvalidArgumentException($mensaje);
        }
    }
}
