<?php
declare(strict_types=1);

require_once APP_ROOT . '/config/db.php';
require_once APP_ROOT . '/includes/helpers.php';

/**
 * Devuelve el usuario autenticado. La cuenta se consulta en cada petición
 * para que una desactivación o cambio de rol surta efecto de inmediato.
 */
function current_user()
{
    static $loaded = false;
    static $cachedUser = null;

    if ($loaded) {
        return $cachedUser;
    }
    $loaded = true;

    if (empty($_SESSION['auth_id'])) {
        return null;
    }

    $statement = db()->prepare(
        'SELECT id, nombre, apellidos, carnet_identidad, telefono, calle_reparto,
                numero_vivienda, entrecalles, latitud, longitud, rol, activo, ultimo_acceso
         FROM usuarios
         WHERE id = :id
         LIMIT 1'
    );
    $statement->execute([':id' => (int) $_SESSION['auth_id']]);
    $user = $statement->fetch();

    if (!$user || (int) $user['activo'] !== 1) {
        logout_user(false);
        return null;
    }

    $_SESSION['auth_role'] = $user['rol'];
    $cachedUser = $user;

    return $cachedUser;
}

function login_user(array $user)
{
    session_regenerate_id(true);
    $_SESSION['auth_id'] = (int) $user['id'];
    $_SESSION['auth_role'] = $user['rol'];
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));

    db()->prepare('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = :id')
        ->execute([':id' => (int) $user['id']]);
}

function logout_user(bool $regenerate = true)
{
    unset($_SESSION['auth_id'], $_SESSION['auth_role']);

    if ($regenerate) {
        session_regenerate_id(true);
    }
}

function require_auth(): array
{
    $user = current_user();
    if (!$user) {
        flash('warning', 'Inicie sesión para acceder a esa sección.');
        redirect('/auth/login.php');
    }

    return $user;
}

/**
 * @param string[] $roles
 */
function require_roles(array $roles, bool $json = false): array
{
    $user = current_user();

    if (!$user) {
        if ($json) {
            json_response(['ok' => false, 'message' => 'Sesión expirada. Vuelva a iniciar sesión.'], 401);
        }
        flash('warning', 'Inicie sesión para acceder a esa sección.');
        redirect('/auth/login.php');
    }

    if (!in_array($user['rol'], $roles, true)) {
        if ($json) {
            json_response(['ok' => false, 'message' => 'No tiene permisos para realizar esta acción.'], 403);
        }
        abort_request(403, 'Su cuenta no tiene permisos para acceder a esta sección.');
    }

    return $user;
}

function is_admin(array $user): bool
{
    return $user['rol'] === 'ADMIN';
}

function redirect_by_role(array $user)
{
    redirect(role_home((string) $user['rol']));
}
