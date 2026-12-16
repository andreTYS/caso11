<?php

namespace App\Servicio;

/** Se lanza cuando las reglas del caso impiden la operación (HTTP 409). */
final class ConflictoNegocioException extends \DomainException
{
}
