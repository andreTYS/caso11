<?php

namespace App\Reporte;

final class ReporteVista extends ReporteCaso
{
    public function render(array $filas): string
    {
        ob_start();
        $resumen = $filas['resumen'];
        $cooperativa = htmlspecialchars($filas['cooperativa'] ?? '', ENT_QUOTES);
        ?>
        <h2>Resumen de repartos · <?= $cooperativa ?></h2>
        <table border="1" cellpadding="6" cellspacing="0">
            <tr><th>Total distribuido vigente (Wh)</th><td><?= (int) $resumen['total_distribuido_vigente'] ?></td></tr>
            <tr><th>Pendientes</th><td><?= (int) ($resumen['por_estado']['Pendiente'] ?? 0) ?></td></tr>
            <tr><th>Distribuidos</th><td><?= (int) ($resumen['por_estado']['Distribuido'] ?? 0) ?></td></tr>
            <tr><th>Anulados</th><td><?= (int) ($resumen['por_estado']['Anulado'] ?? 0) ?></td></tr>
        </table>
        <p><a href="?accion=resumen&cooperativa=<?= urlencode($filas['cooperativa_codigo']) ?>&desde=<?= urlencode($filas['desde']) ?>&hasta=<?= urlencode($filas['hasta']) ?>&formato=csv">Exportar CSV</a></p>
        <?php
        return (string) ob_get_clean();
    }
}
