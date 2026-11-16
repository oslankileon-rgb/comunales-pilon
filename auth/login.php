<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (current_user()) {
    redirect_by_role(current_user());
}

$pageTitle = 'Iniciar sesión';
$pageDescription = 'Acceda a su cuenta de Servicios Comunales de Pilón.';
$errors = [];
$carnet = '';
$maxAttempts = 5;
$windowSeconds = 900;

$attempts = $_SESSION['login_attempts'] ?? [];
$attempts = is_array($attempts)
    ? array_values(array_filter($attempts, static function ($timestamp) use ($windowSeconds): bool {
        return is_int($timestamp) && $timestamp > time() - $windowSeconds;
    }))
    : [];

if (is_post()) {
    require_csrf();

    $carnet = post_text('carnet_identidad', 20);
    $password = (string) ($_POST['password'] ?? '');

    if (count($attempts) >= $maxAttempts) {
        $waitMinutes = (int) ceil(($windowSeconds - (time() - min($attempts))) / 60);
        $errors[] = 'Demasiados intentos fallidos. Espere ' . max(1, $waitMinutes) . ' minuto(s) o solicite ayuda a la administración.';
    } elseif (!valid_ci($carnet)) {
        $errors[] = 'El carnet de identidad debe tener exactamente 11 dígitos.';
    } elseif ($password === '') {
        $errors[] = 'Escriba su contraseña.';
    } else {
        $statement = db()->prepare(
            'SELECT id, nombre, apellidos, carnet_identidad, telefono, rol, activo, password_hash
             FROM usuarios WHERE carnet_identidad = :carnet LIMIT 1'
        );
        $statement->execute([':carnet' => $carnet]);
        $user = $statement->fetch();

        if ($user && (int) $user['activo'] === 1 && password_verify($password, (string) $user['password_hash'])) {
            if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE usuarios SET password_hash = :hash WHERE id = :id')->execute([
                    ':hash' => password_hash($password, PASSWORD_DEFAULT),
                    ':id' => (int) $user['id'],
                ]);
            }

            unset($_SESSION['login_attempts']);
            login_user($user);
            flash('success', 'Bienvenido(a), ' . $user['nombre'] . '.');
            redirect_by_role($user);
        }

        $attempts[] = time();
        $_SESSION['login_attempts'] = $attempts;
        $errors[] = 'El carnet o la contraseña no son correctos, o la cuenta está desactivada.';
    }

    $_SESSION['login_attempts'] = $attempts;
}

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container auth-shell">
    <section class="auth-panel">
        <div class="auth-intro">
            <p class="eyebrow">Acceso ciudadano y laboral</p>
            <h1>Entre a su cuenta</h1>
            <p>Gestione sus contratos de recogida, solicitudes funerarias y pagos desde un solo lugar.</p>
        </div>

        <?php if ($errors): ?>
            <div class="alert alert-error" role="alert">
                <div>
                    <?php foreach ($errors as $error): ?>
                        <p><?= e($error) ?></p>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <form action="<?= e(url('/auth/login.php')) ?>" method="post" class="form-stack" data-disable-on-submit>
            <?= csrf_field() ?>
            <div class="field">
                <label for="carnet_identidad">Carnet de identidad</label>
                <input id="carnet_identidad" name="carnet_identidad" type="text" inputmode="numeric"
                       autocomplete="username" maxlength="11" pattern="[0-9]{11}" required
                       value="<?= e($carnet) ?>" placeholder="11 dígitos">
                <p class="hint">Sin letras ni espacios.</p>
            </div>

            <div class="field">
                <label for="password">Contraseña</label>
                <div class="password-wrap">
                    <input id="password" name="password" type="password" autocomplete="current-password"
                           required minlength="8" placeholder="Su contraseña">
                    <button type="button" class="password-toggle" data-password-toggle="password"
                            aria-label="Mostrar contraseña">Ver</button>
                </div>
            </div>

            <button class="btn btn-primary btn-block" type="submit">Iniciar sesión</button>
        </form>

        <div class="auth-alt">
            <span>¿Es cliente nuevo?</span>
            <a href="<?= e(url('/auth/registro.php')) ?>">Crear cuenta de cliente</a>
        </div>
        <p class="security-note">Acceso protegido. Si olvidó su contraseña, contacte a la oficina de Servicios Comunales.</p>
    </section>

    <aside class="auth-aside" aria-label="Información de acceso">
        <h2>Un servicio más cerca</h2>
        <ul class="check-list">
            <li>Consulte el estado de su contrato de desechos.</li>
            <li>Sepa cuándo pasó el cochero por su calle.</li>
            <li>Solicite servicios funerarios y de bóvedas.</li>
            <li>Registre pagos por Transfermóvil, EnZona o efectivo.</li>
        </ul>
        <p class="aside-foot">Carnet de identidad y contraseña son sus credenciales.</p>
    </aside>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
