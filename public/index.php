<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Auth;
use App\Controlador\Controlador;
use App\Db;
use App\Repositorio\RepositorioPDO;
use App\Servicio\ConflictoNegocioException;
use App\Servicio\PermisoDenegadoException;
use App\Validacion;

Auth::iniciar();

$accion = $_GET['accion'] ?? $_POST['accion'] ?? 'login';

// --- Rutas que no requieren sesión ------------------------------------
if ($accion === 'login') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $usuario = (string) ($_POST['usuario'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        if (Auth::login(Db::conexion(), $usuario, $password)) {
            header('Location: /index.php?accion=resumen&cooperativa=SOLAR-NORTE&desde=2026-01-01&hasta=2026-12-31');
            exit;
        }
        $error = 'Usuario o contraseña incorrectos.';
    }
    require __DIR__ . '/../vistas/login.php';
    exit;
}

if ($accion === 'logout') {
    Auth::logout();
    header('Location: /index.php?accion=login');
    exit;
}

// --- Todo lo demás requiere sesión de PHP entre peticiones -------------
Auth::requiereSesion();

$repo = new RepositorioPDO(Db::conexion());
$controlador = new Controlador(Db::conexion(), $repo);

header('Content-Type: text/html; charset=utf-8');

try {
    switch (true) {
        // CU01 · Consultar periodo y socios (GET)
        case $accion === 'detalle' && $_SERVER['REQUEST_METHOD'] === 'GET':
            Validacion::exigir(Validacion::enteroPositivo($_GET['periodo_id'] ?? null), 'periodo_id inválido.');
            echo $controlador->mostrarDetalle((int) $_GET['periodo_id']);
            break;

        // CU05/CU07 · Consultar y exportar resumen (GET)
        case $accion === 'resumen' && $_SERVER['REQUEST_METHOD'] === 'GET':
            Validacion::exigir(Validacion::codigoValido($_GET['cooperativa'] ?? null), 'cooperativa inválida.');
            Validacion::exigir(Validacion::fechaValida($_GET['desde'] ?? null), 'desde inválida.');
            Validacion::exigir(Validacion::fechaValida($_GET['hasta'] ?? null), 'hasta inválida.');
            $formato = ($_GET['formato'] ?? 'html') === 'csv' ? 'csv' : 'html';
            $salida = $controlador->mostrarResumen($_GET['cooperativa'], $_GET['desde'], $_GET['hasta'], $formato);
            if ($formato === 'csv') {
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="resumen.csv"');
            }
            echo $salida;
            break;

        // CU02 · Preparar periodo (POST)
        case $accion === 'preparar' && $_SERVER['REQUEST_METHOD'] === 'POST':
            $r = $controlador->procesarPreparar($_POST);
            header('Location: /index.php?accion=detalle&periodo_id=' . $r['periodo_id'], true, 303);
            break;

        // CU03 · Confirmar reparto (POST)
        case $accion === 'confirmar' && $_SERVER['REQUEST_METHOD'] === 'POST':
            Validacion::exigir(Validacion::enteroPositivo($_POST['periodo_id'] ?? null), 'periodo_id inválido.');
            $periodoId = (int) $_POST['periodo_id'];
            $controlador->procesarConfirmar($periodoId);
            header('Location: /index.php?accion=detalle&periodo_id=' . $periodoId, true, 303);
            break;

        // CU04 · Anular reparto (POST)
        case $accion === 'anular' && $_SERVER['REQUEST_METHOD'] === 'POST':
            Validacion::exigir(Validacion::enteroPositivo($_POST['periodo_id'] ?? null), 'periodo_id inválido.');
            Validacion::exigir(Validacion::textoNoVacio($_POST['motivo'] ?? null), 'motivo obligatorio.');
            $periodoId = (int) $_POST['periodo_id'];
            $controlador->procesarAnular($periodoId, (string) $_POST['motivo']);
            header('Location: /index.php?accion=detalle&periodo_id=' . $periodoId, true, 303);
            break;

        case $accion === 'preparar' && $_SERVER['REQUEST_METHOD'] === 'GET':
            require __DIR__ . '/../vistas/preparar_periodo.php';
            break;

        default:
            http_response_code(404);
            echo 'Acción no encontrada.';
    }
} catch (PermisoDenegadoException $e) {
    http_response_code(403);
    echo '<p>Acceso denegado (403): ' . htmlspecialchars($e->getMessage(), ENT_QUOTES) . '</p>';
} catch (ConflictoNegocioException $e) {
    http_response_code(409);
    echo '<p>Conflicto de negocio: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES) . '</p>';
} catch (\InvalidArgumentException $e) {
    http_response_code(400);
    echo '<p>Entrada inválida: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES) . '</p>';
} catch (\Throwable $e) {
    http_response_code(500);
    echo '<p>Error controlado: la operación fue revertida.</p>';
    error_log('[caso11] ' . $e->getMessage());
}
