<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Preparar periodo</title></head>
<body>
<h1>Preparar periodo (CU02)</h1>
<form method="post" action="/index.php?accion=preparar">
    <label>Cooperativa (código): <input type="text" name="cooperativa_codigo" required placeholder="SOLAR-NORTE"></label><br>
    <label>Código de periodo: <input type="text" name="codigo" required placeholder="P-09"></label><br>
    <label>Fecha de corte: <input type="date" name="fecha_corte" required></label><br>
    <label>Excedente (Wh, entero no negativo): <input type="number" name="excedente_wh" min="0" required></label><br>
    <button type="submit">Crear periodo Pendiente</button>
</form>
</body>
</html>
