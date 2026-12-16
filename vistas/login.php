<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Caso 11 · Ingreso</title></head>
<body>
<h1>Reparto de excedentes de energía solar</h1>
<?php if (!empty($error)) : ?>
    <p style="color:red;"><?= htmlspecialchars($error, ENT_QUOTES) ?></p>
<?php endif; ?>
<form method="post" action="/index.php?accion=login">
    <label>Usuario: <input type="text" name="usuario" required></label><br>
    <label>Contraseña: <input type="password" name="password" required></label><br>
    <button type="submit">Ingresar</button>
</form>
<p>Cuentas de prueba (ver sql/schema.sql y pruebas/bootstrap.php): operador.norte, coord.norte, coord.valle, auditoria.todo</p>
</body>
</html>
