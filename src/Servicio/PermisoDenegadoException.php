<?php

namespace App\Servicio;

use RuntimeException;

/** CU06 · El rol o el recurso están fuera del alcance de la cuenta: se responde 403 sin escrituras. */
final class PermisoDenegadoException extends RuntimeException
{
}
