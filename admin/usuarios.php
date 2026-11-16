<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_roles(['ADMIN']);
$pageTitle = 'Usuarios y roles';
$pageStyles = ['assets/vendor/leaflet/leaflet.css'];
$pageScripts = ['assets/vendor/leaflet/leaflet.js', 'assets/js/map-picker.js'];
$errors = [];
$roles = ['ADMIN', 'CAJERO_COMUNALES', 'CLIENTE', 'COCHERO', 'OPERARIO_FUNERARIO'];

$form = [
    'nombre' => '',
    'apellidos' => '',
    'carnet_identidad' => '',
    'telefono' => '',
    'calle_reparto' => '',
    'numero_vivienda' => '',
    'entrecalles' => '',
    'latitud' => '',
    'longitud' => '',
    'rol' => 'COCHERO',
];

if (is_post()) {
    require_csrf();
    $action = post_text('action', 20);

    if ($action === 'toggle') {
        $targetId = filter_var($_POST['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$targetId) {
            flash('error', 'Usuario no válido.');
            redirect('/admin/usuarios.php');
        }
        if ($targetId === (int) $user['id']) {
            flash('error', 'No puede desactivar su propia cuenta.');
            redirect('/admin/usuarios.php');
        }

        $targetStatement = db()->prepare('SELECT id, rol, activo FROM usuarios WHERE id = :id LIMIT 1');
        $targetStatement->execute([':id' => $targetId]);
        $target = $targetStatement->fetch();
        if (!$target) {
            flash('error', 'El usuario no existe.');
            redirect('/admin/usuarios.php');
        }

        if ((int) $target['activo'] === 1 && $target['rol'] === 'ADMIN') {
            $admins = (int) db()->query('SELECT COUNT(*) FROM usuarios WHERE rol = "ADMIN" AND activo = 1')->fetchColumn();
            if ($admins <= 1) {
                flash('error', 'No se puede desactivar el último administrador activo.');
                redirect('/admin/usuarios.php');
            }
        }

        db()->prepare('UPDATE usuarios SET activo = :activo WHERE id = :id')->execute([
            ':activo' => (int) $target['activo'] === 1 ? 0 : 1,
            ':id' => $targetId,
        ]);
        flash('success', (int) $target['activo'] === 1 ? 'Usuario desactivado.' : 'Usuario activado.');
        redirect('/admin/usuarios.php');
    }

    if ($action === 'rol') {
        $targetId = filter_var($_POST['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        $newRole = strtoupper(post_text('nuevo_rol', 30));

        if (!$targetId) {
            flash('error', 'Usuario no válido.');
            redirect('/admin/usuarios.php');
        }
        if ($targetId === (int) $user['id']) {
            flash('error', 'No puede cambiar su propio rol.');
            redirect('/admin/usuarios.php');
        }
        if (!in_array($newRole, $roles, true)) {
            flash('error', 'Seleccione un rol válido.');
            redirect('/admin/usuarios.php');
        }

        $targetStatement = db()->prepare('SELECT id, rol, activo FROM usuarios WHERE id = :id LIMIT 1');
        $targetStatement->execute([':id' => $targetId]);
        $target = $targetStatement->fetch();
        if (!$target) {
            flash('error', 'El usuario no existe.');
            redirect('/admin/usuarios.php');
        }

        if ($target['rol'] === 'ADMIN' && $newRole !== 'ADMIN' && (int) $target['activo'] === 1) {
            $admins = (int) db()->query('SELECT COUNT(*) FROM usuarios WHERE rol = "ADMIN" AND activo = 1')->fetchColumn();
            if ($admins <= 1) {
                flash('error', 'No se puede quitar el rol al último administrador activo.');
                redirect('/admin/usuarios.php');
            }
        }

        db()->prepare('UPDATE usuarios SET rol = :rol WHERE id = :id')->execute([
            ':rol' => $newRole,
            ':id' => $targetId,
        ]);
        flash('success', 'Rol actualizado a ' . role_label($newRole) . '.');
        redirect('/admin/usuarios.php');
    }

    if ($action === 'password') {
        $targetId = filter_var($_POST['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        $newPassword = (string) ($_POST['password_nueva'] ?? '');
        $confirmPassword = (string) ($_POST['password_confirmar'] ?? '');

        if (!$targetId) {
            flash('error', 'Usuario no válido.');
            redirect('/admin/usuarios.php');
        }
        if ($targetId === (int) $user['id']) {
            flash('warning', 'Su propia contraseña se cambia desde Mi perfil.');
            redirect('/perfil.php');
        }

        $targetStatement = db()->prepare('SELECT id FROM usuarios WHERE id = :id LIMIT 1');
        $targetStatement->execute([':id' => $targetId]);
        if (!$targetStatement->fetch()) {
            flash('error', 'El usuario no existe.');
            redirect('/admin/usuarios.php');
        }

        $passwordError = password_strength_error($newPassword);
        if ($passwordError !== null) {
            flash('error', $passwordError);
            redirect('/admin/usuarios.php?clave=' . $targetId);
        }
        if ($newPassword !== $confirmPassword) {
            flash('error', 'La confirmación no coincide con la contraseña escrita.');
            redirect('/admin/usuarios.php?clave=' . $targetId);
        }

        db()->prepare('UPDATE usuarios SET password_hash = :hash WHERE id = :id')->execute([
            ':hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            ':id' => $targetId,
        ]);

        flash('success', 'Contraseña restablecida. Entréguela en persona y pida cambiarla desde Mi perfil.');
        redirect('/admin/usuarios.php');
    }

    if ($action !== 'crear') {
        abort_request(403, 'Acción no permitida.');
    }

    foreach ($form as $key => $value) {
        if ($key === 'latitud' || $key === 'longitud') {
            $form[$key] = trim((string) ($_POST[$key] ?? ''));
        } else {
            $form[$key] = post_text($key, $key === 'entrecalles' || $key === 'calle_reparto' ? 150 : 120);
        }
    }
    $password = (string) ($_POST['password'] ?? '');

    if (strlen($form['nombre']) < 2) {
        $errors[] = 'Escriba el nombre.';
    }
    if (strlen($form['apellidos']) < 2) {
        $errors[] = 'Escriba los apellidos.';
    }
    if (!valid_ci($form['carnet_identidad'])) {
        $errors[] = 'El carnet debe tener exactamente 11 dígitos.';
    }
    $phone = normalize_phone($form['telefono']);
    if ($phone === null) {
        $errors[] = 'El teléfono móvil debe tener 8 dígitos y comenzar por 5.';
    }
    if ($form['calle_reparto'] === '' || $form['numero_vivienda'] === '' || $form['entrecalles'] === '') {
        $errors[] = 'Complete la dirección estructurada.';
    }
    if (!valid_coordinates($form['latitud'], $form['longitud'])) {
        $errors[] = 'Seleccione la ubicación en el mapa.';
    }
    if (!in_array($form['rol'], $roles, true)) {
        $errors[] = 'Seleccione un rol válido.';
    }
    $passwordError = password_strength_error($password);
    if ($passwordError !== null) {
        $errors[] = $passwordError;
    }

    if (!$errors) {
        $duplicate = db()->prepare('SELECT id FROM usuarios WHERE carnet_identidad = :carnet LIMIT 1');
        $duplicate->execute([':carnet' => $form['carnet_identidad']]);
        if ($duplicate->fetch()) {
            $errors[] = 'Ya existe un usuario con ese carnet.';
        }
    }

    if (!$errors) {
        try {
            $statement = db()->prepare(
                'INSERT INTO usuarios
                    (nombre, apellidos, carnet_identidad, telefono, calle_reparto, numero_vivienda,
                     entrecalles, latitud, longitud, password_hash, rol, activo)
                 VALUES
                    (:nombre, :apellidos, :carnet, :telefono, :calle, :numero, :entrecalles,
                     :latitud, :longitud, :hash, :rol, 1)'
            );
            $statement->execute([
                ':nombre' => $form['nombre'],
                ':apellidos' => $form['apellidos'],
                ':carnet' => $form['carnet_identidad'],
                ':telefono' => $phone,
                ':calle' => $form['calle_reparto'],
                ':numero' => $form['numero_vivienda'],
                ':entrecalles' => $form['entrecalles'],
                ':latitud' => $form['latitud'],
                ':longitud' => $form['longitud'],
                ':hash' => password_hash($password, PASSWORD_DEFAULT),
                ':rol' => $form['rol'],
            ]);
            flash('success', 'Usuario creado correctamente con rol ' . role_label($form['rol']) . '.');
            redirect('/admin/usuarios.php');
        } catch (PDOException $exception) {
            error_log('Admin user creation error: ' . $exception->getMessage());
            $errors[] = $exception->getCode() === '23000'
                ? 'El carnet ya está registrado.'
                : 'No fue posible crear el usuario.';
        }
    }
}

$search = clean_text($_GET['q'] ?? '', 80);
$roleFilter = strtoupper(clean_text($_GET['rol'] ?? '', 30));
if (!in_array($roleFilter, $roles, true)) {
    $roleFilter = '';
}

/*
 * Restablecimiento de contraseña: la administración escribe una clave temporal
 * para un usuario que la olvidó. El cambio de la propia clave se hace en Mi perfil.
 */
$resetAccount = null;
$resetId = filter_var($_GET['clave'] ?? null, FILTER_VALIDATE_INT);
if ($resetId) {
    if ($resetId === (int) $user['id']) {
        flash('warning', 'Su propia contraseña se cambia desde Mi perfil.');
        redirect('/perfil.php');
    }

    $resetStatement = db()->prepare(
        'SELECT id, nombre, apellidos, carnet_identidad, rol, activo FROM usuarios WHERE id = :id LIMIT 1'
    );
    $resetStatement->execute([':id' => $resetId]);
    $resetAccount = $resetStatement->fetch();
    if (!$resetAccount) {
        flash('error', 'La cuenta indicada no existe.');
        redirect('/admin/usuarios.php');
    }
}

$sql = 'SELECT id, nombre, apellidos, carnet_identidad, telefono, calle_reparto, numero_vivienda,
               rol, activo, ultimo_acceso, created_at
        FROM usuarios';
$conditions = [];
$params = [];
if ($search !== '') {
    $conditions[] = '(nombre LIKE :q1 OR apellidos LIKE :q2 OR carnet_identidad LIKE :q3 OR telefono LIKE :q4)';
    $needle = '%' . $search . '%';
    $params[':q1'] = $needle;
    $params[':q2'] = $needle;
    $params[':q3'] = $needle;
    $params[':q4'] = $needle;
}
if ($roleFilter !== '') {
    $conditions[] = 'rol = :rol';
    $params[':rol'] = $roleFilter;
}
if ($conditions) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}
$sql .= ' ORDER BY activo DESC, FIELD(rol, "ADMIN", "CAJERO_COMUNALES", "COCHERO", "OPERARIO_FUNERARIO", "CLIENTE"), apellidos, nombre
          LIMIT 300';

$usersStatement = db()->prepare($sql);
$usersStatement->execute($params);
$users = $usersStatement->fetchAll();

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Control de acceso</p>
        <h1>Usuarios y roles</h1>
        <p class="lead">
            Solo la administración puede crear cuentas de trabajadores (cocheros, cajeros, operarios y otros roles).
            El registro público está reservado para clientes.
        </p>
    </div>
    <a class="btn btn-ghost" href="<?= e(url('/admin/dashboard.php')) ?>">Volver al panel</a>
</div>

<div class="container form-layout form-layout-wide">
    <section class="card">
        <div class="card-head">
            <div><p class="eyebrow">Nueva cuenta</p><h2>Crear usuario</h2></div>
            <span class="step-pill"><?= count($users) ?> cuentas</span>
        </div>

        <?php if ($errors): ?>
            <div class="alert alert-error" role="alert">
                <ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <form action="<?= e(url('/admin/usuarios.php')) ?>" method="post" class="form-stack" data-disable-on-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="crear">

            <fieldset>
                <legend>Identidad y rol</legend>
                <div class="form-grid">
                    <div class="field">
                        <label for="nombre">Nombre <span class="required">*</span></label>
                        <input id="nombre" name="nombre" type="text" maxlength="80" required value="<?= e($form['nombre']) ?>">
                    </div>
                    <div class="field">
                        <label for="apellidos">Apellidos <span class="required">*</span></label>
                        <input id="apellidos" name="apellidos" type="text" maxlength="120" required value="<?= e($form['apellidos']) ?>">
                    </div>
                    <div class="field">
                        <label for="carnet_identidad">Carnet de identidad <span class="required">*</span></label>
                        <input id="carnet_identidad" name="carnet_identidad" type="text" inputmode="numeric"
                               maxlength="11" pattern="[0-9]{11}" required value="<?= e($form['carnet_identidad']) ?>">
                    </div>
                    <div class="field">
                        <label for="telefono">Teléfono móvil <span class="required">*</span></label>
                        <input id="telefono" name="telefono" type="tel" inputmode="tel" maxlength="12" required
                               value="<?= e($form['telefono']) ?>" placeholder="55512345">
                    </div>
                    <div class="field">
                        <label for="rol">Rol <span class="required">*</span></label>
                        <select id="rol" name="rol" required>
                            <?php foreach ($roles as $role): ?>
                                <option value="<?= e($role) ?>"<?= selected($form['rol'], $role) ?>><?= e(role_label($role)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="password">Contraseña inicial <span class="required">*</span></label>
                        <div class="password-wrap">
                            <input id="password" name="password" type="password" minlength="8" required
                                   autocomplete="new-password" placeholder="Mínimo 8 caracteres">
                            <button type="button" class="password-toggle" data-password-toggle="password"
                                    aria-label="Mostrar contraseña">Ver</button>
                        </div>
                        <p class="hint">Debe incluir letra y número.</p>
                    </div>
                </div>
            </fieldset>

            <fieldset>
                <legend>Dirección y ubicación</legend>
                <div class="form-grid">
                    <div class="field field-wide">
                        <label for="calle_reparto">Calle o reparto <span class="required">*</span></label>
                        <input id="calle_reparto" name="calle_reparto" type="text" maxlength="150" required value="<?= e($form['calle_reparto']) ?>">
                    </div>
                    <div class="field">
                        <label for="numero_vivienda">Número <span class="required">*</span></label>
                        <input id="numero_vivienda" name="numero_vivienda" type="text" maxlength="30" required value="<?= e($form['numero_vivienda']) ?>">
                    </div>
                    <div class="field">
                        <label for="entrecalles">Entrecalles <span class="required">*</span></label>
                        <input id="entrecalles" name="entrecalles" type="text" maxlength="150" required value="<?= e($form['entrecalles']) ?>">
                    </div>
                </div>
                <div id="map-picker" class="map map-picker"
                     data-center-lat="19.9058000" data-center-lng="-77.3210000" data-zoom="15"
                     role="application" aria-label="Mapa para ubicar al usuario"></div>
                <input type="hidden" id="latitud" name="latitud" value="<?= e($form['latitud']) ?>">
                <input type="hidden" id="longitud" name="longitud" value="<?= e($form['longitud']) ?>">
                <div class="coords-bar">
                    <output id="coordenadas-salida" class="coords" aria-live="polite">
                        <?= $form['latitud'] !== '' ? e($form['latitud'] . ', ' . $form['longitud']) : 'Sin ubicación seleccionada' ?>
                    </output>
                    <button type="button" class="btn btn-secondary btn-sm" data-geolocate>Usar mi ubicación</button>
                </div>
            </fieldset>

            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Crear usuario</button>
            </div>
        </form>
    </section>

    <aside class="card info-card">
        <h2>Buenas prácticas</h2>
        <ul class="check-list">
            <li>Entregue la contraseña inicial en persona y pida cambiarla desde <strong>Mi perfil</strong>.</li>
            <li>Si alguien olvidó su clave, use el botón <strong>Contraseña</strong> de su fila para generar una temporal y entréguela en persona.</li>
            <li>Desactive inmediatamente las cuentas del personal que cause baja.</li>
            <li>Los clientes pueden registrarse solos desde la página pública; ese registro siempre crea un cliente.</li>
            <li>Los roles de cochero, cajero, operario y administrador solo se asignan desde este panel.</li>
            <li>El último administrador activo no puede desactivarse ni perder su rol.</li>
        </ul>
    </aside>
</div>

<?php if ($resetAccount): ?>
    <div class="container section-gap" id="restablecer">
        <section class="card">
            <div class="card-head">
                <div>
                    <p class="eyebrow">Seguridad de la cuenta</p>
                    <h2>Restablecer contraseña</h2>
                </div>
                <a class="text-link" href="<?= e(url('/admin/usuarios.php')) ?>">Cancelar</a>
            </div>

            <p class="hint">
                Cuenta: <strong><?= e($resetAccount['nombre'] . ' ' . $resetAccount['apellidos']) ?></strong>
                · <?= e($resetAccount['carnet_identidad']) ?>
                · <?= e(role_label((string) $resetAccount['rol'])) ?>
                <?php if ((int) $resetAccount['activo'] !== 1): ?>
                    · <span class="badge badge-cancelado">Inactiva</span>
                <?php endif; ?>
            </p>

            <form action="<?= e(url('/admin/usuarios.php')) ?>" method="post" class="form-grid form-stack-mobile" data-disable-on-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="password">
                <input type="hidden" name="usuario_id" value="<?= (int) $resetAccount['id'] ?>">

                <div class="field">
                    <label for="password_nueva">Nueva contraseña temporal <span class="required">*</span></label>
                    <div class="password-wrap">
                        <input id="password_nueva" name="password_nueva" type="password" minlength="8" required
                               autocomplete="new-password" placeholder="Mínimo 8 caracteres">
                        <button type="button" class="password-toggle" data-password-toggle="password_nueva"
                                aria-label="Mostrar nueva contraseña">Ver</button>
                    </div>
                    <p class="hint">Al menos 8 caracteres, con letras y números.</p>
                </div>
                <div class="field">
                    <label for="password_confirmar">Repetir la contraseña <span class="required">*</span></label>
                    <div class="password-wrap">
                        <input id="password_confirmar" name="password_confirmar" type="password" minlength="8" required
                               autocomplete="new-password" placeholder="Escríbala otra vez">
                        <button type="button" class="password-toggle" data-password-toggle="password_confirmar"
                                aria-label="Mostrar repetición de la contraseña">Ver</button>
                    </div>
                </div>

                <div class="field field-submit">
                    <button class="btn btn-primary" type="submit">Restablecer contraseña</button>
                </div>
            </form>

            <p class="hint" style="margin-top:.9rem">
                Entregue la clave temporal en persona. La cuenta no se activa ni se desactiva con esta acción
                y la persona puede cambiarla después en <strong>Mi perfil</strong>.
            </p>
        </section>
    </div>
<?php endif; ?>

<div class="container section-gap">
    <div class="section-heading section-heading-left">
        <p class="eyebrow">Directorio</p>
        <h2>Cuentas registradas</h2>
    </div>

    <form action="<?= e(url('/admin/usuarios.php')) ?>" method="get" class="filter-bar card">
        <div class="field">
            <label for="q">Buscar</label>
            <input id="q" name="q" type="search" maxlength="80" value="<?= e($search) ?>"
                   placeholder="Nombre, carnet o teléfono">
        </div>
        <div class="field">
            <label for="rol-filtro">Rol</label>
            <select id="rol-filtro" name="rol">
                <option value="">Todos los roles</option>
                <?php foreach ($roles as $role): ?>
                    <option value="<?= e($role) ?>"<?= selected($roleFilter, $role) ?>><?= e(role_label($role)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-actions">
            <button class="btn btn-secondary" type="submit">Filtrar</button>
            <?php if ($search !== '' || $roleFilter !== ''): ?>
                <a class="btn btn-ghost" href="<?= e(url('/admin/usuarios.php')) ?>">Limpiar</a>
            <?php endif; ?>
        </div>
    </form>

    <p class="hint table-hint">Cada cuenta tiene sus acciones al final de la fila, en la columna <strong>Acciones</strong>: cambiar rol, activar o desactivar y restablecer la contraseña. En el teléfono, deslice la tabla hacia la izquierda para verlas.</p>

    <div class="table-wrap card">
        <table class="data-table">
            <thead><tr><th>Nombre</th><th>Carnet / teléfono</th><th>Dirección</th><th>Rol</th><th>Estado</th><th>Acceso</th><th class="actions-head">Acciones</th></tr></thead>
            <tbody>
                <?php if (!$users): ?>
                    <tr>
                        <td colspan="7" class="empty-cell">
                            No hay cuentas que coincidan con la búsqueda.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($users as $account): ?>
                    <tr>
                        <td><strong><?= e($account['nombre'] . ' ' . $account['apellidos']) ?></strong></td>
                        <td><?= e($account['carnet_identidad']) ?><br><small><a href="tel:<?= e(phone_tel((string) $account['telefono'])) ?>"><?= e($account['telefono']) ?></a></small></td>
                        <td><?= e($account['calle_reparto']) ?> #<?= e($account['numero_vivienda']) ?></td>
                        <td><span class="badge badge-rol"><?= e(role_label((string) $account['rol'])) ?></span></td>
                        <td><?= (int) $account['activo'] === 1 ? '<span class="badge badge-activo">Activo</span>' : '<span class="badge badge-cancelado">Inactivo</span>' ?></td>
                        <td><?= e($account['ultimo_acceso'] ? format_datetime($account['ultimo_acceso']) : 'Nunca') ?></td>
                        <td class="actions-cell">
                            <?php if ((int) $account['id'] !== (int) $user['id']): ?>
                                <div class="table-actions">
                                    <form action="<?= e(url('/admin/usuarios.php')) ?>" method="post"
                                          class="role-form" data-confirm="¿Confirma el cambio de rol de esta cuenta?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="rol">
                                        <input type="hidden" name="usuario_id" value="<?= (int) $account['id'] ?>">
                                        <label class="sr-only" for="rol-<?= (int) $account['id'] ?>">Nuevo rol</label>
                                        <select id="rol-<?= (int) $account['id'] ?>" name="nuevo_rol">
                                            <?php foreach ($roles as $role): ?>
                                                <option value="<?= e($role) ?>"<?= selected((string) $account['rol'], $role) ?>><?= e(role_label($role)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="btn btn-secondary btn-sm" type="submit">Cambiar rol</button>
                                    </form>

                                    <form action="<?= e(url('/admin/usuarios.php')) ?>" method="post"
                                          data-confirm="¿Confirma cambiar el estado de esta cuenta?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="usuario_id" value="<?= (int) $account['id'] ?>">
                                        <button class="btn btn-ghost btn-sm" type="submit">
                                            <?= (int) $account['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                        </button>
                                    </form>

                                    <a class="btn btn-ghost btn-sm"
                                       href="<?= e(url('/admin/usuarios.php?clave=' . (int) $account['id'])) ?>">Contraseña</a>
                                </div>
                            <?php else: ?>
                                <div class="table-actions">
                                    <span class="hint">Su cuenta</span>
                                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/perfil.php')) ?>">Mi perfil</a>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
