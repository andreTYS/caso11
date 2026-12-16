<?php
/**
 * Copia este archivo a config/config.php (fuera del control de versiones real
 * en un proyecto productivo) y ajusta las credenciales de tu MySQL local.
 *
 * config/config.php está en .gitignore; este ejemplo.php sí se versiona.
 */
return [
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'nombre'   => 'caso11',
        'usuario'  => 'root',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],
    // Zona horaria usada para "fijar" el reloj en pruebas que dependen de la hora (P07).
    'zona_horaria' => 'America/Lima',
];
