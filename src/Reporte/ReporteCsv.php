<?php

namespace App\Reporte;

final class ReporteCsv extends ReporteCaso
{
    public function render(array $filas): string
    {
        $resumen = $filas['resumen'];

        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['cooperativa', 'desde', 'hasta', 'total_distribuido_vigente', 'pendientes', 'distribuidos', 'anulados']);
        fputcsv($out, [
            $filas['cooperativa_codigo'],
            $filas['desde'],
            $filas['hasta'],
            $resumen['total_distribuido_vigente'],
            $resumen['por_estado']['Pendiente'] ?? 0,
            $resumen['por_estado']['Distribuido'] ?? 0,
            $resumen['por_estado']['Anulado'] ?? 0,
        ]);
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return (string) $csv;
    }
}
