<?php

namespace App\Reporte;

/**
 * "Una consulta, dos formatos de salida": la clase abstracta recibe las
 * mismas filas filtradas por el servicio; cada subclase decide cómo
 * representarlas (CU05 vista HTML, CU07 exportar CSV).
 */
abstract class ReporteCaso
{
    abstract public function render(array $filas): string;
}
