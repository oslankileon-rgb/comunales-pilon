<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_post()) {
    abort_request(405, 'La acción de cierre de sesión debe realizarse desde el botón Salir.');
}

require_csrf();
logout_user();
flash('info', 'Ha cerrado sesión de forma segura.');
redirect('/auth/login.php');
