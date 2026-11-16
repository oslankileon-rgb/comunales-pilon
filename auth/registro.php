<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (current_user()) {
    redirect_by_role(current_user());
}

$pageTitle = 'Crear cuenta de cliente';
$pageDescription = 'Regístrese con sus datos y ubique su vivienda en el mapa.';
$pageStyles = ['assets/vendor/leaflet/leaflet.css'];
$pageScripts = ['assets/vendor/leaflet/leaflet.js', 'assets/js/map-picker.js'];
$errors = [];

$data = [
    'nombre' => '',
    'apellidos' => '',
    'carnet_identidad' => '',
    'telefono' => '',
    'calle_reparto' => '',
    'numero_vivienda' => '',
    'entrecalles' => '',
    'latitud' => '',
    'longitud' => '',
];

if (is_post()) {
    require_csrf();

    foreach ($data as $key => $value) {
        if ($key === 'latitud' || $key === 'longitud') {
            $data[$key] = trim((string) ($_POST[$key] ?? ''));
        } else {
            $data[$key] = post_text($key, $key === 'entrecalles' || $key === 'calle_reparto' ? 150 : 120);
        }
    }

    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirmation = (string) ($_POST['password_confirmacion'] ?? '');

    if (strlen($data['nombre']) < 2) {
        $errors[] = 'Escriba su nombre (al menos 2 caracteres).';
    }
    if (strlen($data['apellidos']) < 2) {
        $errors[] = 'Escriba sus apellidos.';
    }
    if (!valid_ci($data['carnet_identidad'])) {
        $errors[] = 'El carnet de identidad debe contener exactamente 11 dígitos numéricos.';
    }

    $telefono = normalize_phone($data['telefono']);
    if ($telefono === null) {
        $errors[] = 'El teléfono móvil debe tener 8 dígitos y comenzar por 5 (ejemplo: 55512345).';
    }

    if ($data['calle_reparto'] === '') {
        $errors[] = 'Indique la calle o reparto.';
    }
    if ($data['numero_vivienda'] === '') {
        $errors[] = 'Indique el número de vivienda.';
    }
    if ($data['entrecalles'] === '') {
        $errors[] = 'Indique las entrecalles.';
    }
    if (!valid_coordinates($data['latitud'], $data['longitud'])) {
        $errors[] = 'Seleccione la ubicación exacta de su vivienda en el mapa.';
    }

    $passwordError = password_strength_error($password);
    if ($passwordError !== null) {
        $errors[] = $passwordError;
    } elseif (!hash_equals($password, $passwordConfirmation)) {
        $errors[] = 'Las contraseñas no coinciden.';
    }

    if (!$errors) {
        $exists = db()->prepare('SELECT id FROM usuarios WHERE carnet_identidad = :carnet LIMIT 1');
        $exists->execute([':carnet' => $data['carnet_identidad']]);

        if ($exists->fetch()) {
            $errors[] = 'Ya existe una cuenta con ese carnet de identidad. Puede iniciar sesión o contactar a la administración.';
        } else {
            try {
                $statement = db()->prepare(
                    'INSERT INTO usuarios
                        (nombre, apellidos, carnet_identidad, telefono, calle_reparto, numero_vivienda,
                         entrecalles, latitud, longitud, password_hash, rol, activo)
                     VALUES
                        (:nombre, :apellidos, :carnet, :telefono, :calle, :numero, :entrecalles,
                         :latitud, :longitud, :password_hash, :rol, 1)'
                );
                $statement->execute([
                    ':nombre' => $data['nombre'],
                    ':apellidos' => $data['apellidos'],
                    ':carnet' => $data['carnet_identidad'],
                    ':telefono' => $telefono,
                    ':calle' => $data['calle_reparto'],
                    ':numero' => $data['numero_vivienda'],
                    ':entrecalles' => $data['entrecalles'],
                    ':latitud' => $data['latitud'],
                    ':longitud' => $data['longitud'],
                    ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    ':rol' => 'CLIENTE',
                ]);

                flash('success', 'Cuenta creada correctamente. Ya puede iniciar sesión con su carnet de identidad.');
                redirect('/auth/login.php');
            } catch (PDOException $exception) {
                error_log('Registration error: ' . $exception->getMessage());
                if ($exception->getCode() === '23000') {
                    $errors[] = 'El carnet de identidad ya está registrado.';
                } else {
                    $errors[] = 'No fue posible crear la cuenta en este momento. Intente nuevamente.';
                }
            }
        }
    }
}

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Registro de clientes</p>
        <h1>Cree su cuenta</h1>
        <p class="lead">Necesitamos sus datos de contacto y la ubicación de su vivienda para organizar la recogida de desechos.</p>
    </div>
    <a class="btn btn-ghost" href="<?= e(url('/auth/login.php')) ?>">Ya tengo cuenta</a>
</div>

<div class="container form-layout">
    <section class="card">
        <?php if ($errors): ?>
            <div class="alert alert-error" role="alert">
                <div>
                    <strong>Revise los siguientes datos:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <form action="<?= e(url('/auth/registro.php')) ?>" method="post" class="form-stack" data-disable-on-submit>
            <?= csrf_field() ?>

            <fieldset>
                <legend>Datos personales</legend>
                <div class="form-grid">
                    <div class="field">
                        <label for="nombre">Nombre <span class="required">*</span></label>
                        <input id="nombre" name="nombre" type="text" maxlength="80" autocomplete="given-name" required
                               value="<?= e($data['nombre']) ?>">
                    </div>
                    <div class="field">
                        <label for="apellidos">Apellidos <span class="required">*</span></label>
                        <input id="apellidos" name="apellidos" type="text" maxlength="120" autocomplete="family-name" required
                               value="<?= e($data['apellidos']) ?>">
                    </div>
                    <div class="field">
                        <label for="carnet_identidad">Carnet de identidad <span class="required">*</span></label>
                        <input id="carnet_identidad" name="carnet_identidad" type="text" inputmode="numeric"
                               autocomplete="off" maxlength="11" pattern="[0-9]{11}" required
                               value="<?= e($data['carnet_identidad']) ?>" placeholder="11 dígitos">
                    </div>
                    <div class="field">
                        <label for="telefono">Teléfono móvil <span class="required">*</span></label>
                        <input id="telefono" name="telefono" type="tel" inputmode="tel" autocomplete="tel"
                               maxlength="12" required value="<?= e($data['telefono']) ?>"
                               placeholder="55512345">
                        <p class="hint">Número cubano de 8 dígitos, comienza por 5.</p>
                    </div>
                </div>
            </fieldset>

            <fieldset>
                <legend>Dirección de la vivienda</legend>
                <div class="form-grid">
                    <div class="field field-wide">
                        <label for="calle_reparto">Calle o reparto <span class="required">*</span></label>
                        <input id="calle_reparto" name="calle_reparto" type="text" maxlength="150" required
                               value="<?= e($data['calle_reparto']) ?>" placeholder="Ej.: Calle Martí">
                    </div>
                    <div class="field">
                        <label for="numero_vivienda">Número de vivienda <span class="required">*</span></label>
                        <input id="numero_vivienda" name="numero_vivienda" type="text" maxlength="30" required
                               value="<?= e($data['numero_vivienda']) ?>" placeholder="Ej.: 45-A">
                    </div>
                    <div class="field">
                        <label for="entrecalles">Entrecalles <span class="required">*</span></label>
                        <input id="entrecalles" name="entrecalles" type="text" maxlength="150" required
                               value="<?= e($data['entrecalles']) ?>" placeholder="Ej.: Maceo y Céspedes">
                    </div>
                </div>
            </fieldset>

            <fieldset>
                <legend>Ubicación en el mapa</legend>
                <p class="hint">Toque el mapa para colocar el pin de su vivienda. Puede arrastrarlo para ajustar.</p>
                <div id="map-picker" class="map map-picker"
                     data-center-lat="19.9058000" data-center-lng="-77.3210000" data-zoom="15"
                     role="application" aria-label="Mapa para seleccionar la ubicación de la vivienda"></div>
                <input type="hidden" id="latitud" name="latitud" value="<?= e($data['latitud']) ?>">
                <input type="hidden" id="longitud" name="longitud" value="<?= e($data['longitud']) ?>">
                <div class="coords-bar">
                    <output id="coordenadas-salida" class="coords" aria-live="polite">
                        <?= $data['latitud'] !== '' && $data['longitud'] !== ''
                            ? e($data['latitud'] . ', ' . $data['longitud'])
                            : 'Sin ubicación seleccionada' ?>
                    </output>
                    <button type="button" class="btn btn-secondary btn-sm" data-geolocate>Usar mi ubicación</button>
                </div>
                <p class="hint">En zonas rurales, acerque el mapa hasta encontrar su vivienda.</p>
            </fieldset>

            <fieldset>
                <legend>Seguridad de la cuenta</legend>
                <div class="form-grid">
                    <div class="field">
                        <label for="password">Contraseña <span class="required">*</span></label>
                        <div class="password-wrap">
                            <input id="password" name="password" type="password" minlength="8"
                                   autocomplete="new-password" required placeholder="Mínimo 8 caracteres">
                            <button type="button" class="password-toggle" data-password-toggle="password"
                                    aria-label="Mostrar contraseña">Ver</button>
                        </div>
                        <p class="hint">Use al menos una letra y un número.</p>
                    </div>
                    <div class="field">
                        <label for="password_confirmacion">Confirmar contraseña <span class="required">*</span></label>
                        <input id="password_confirmacion" name="password_confirmacion" type="password" minlength="8"
                               autocomplete="new-password" required placeholder="Repita la contraseña">
                    </div>
                </div>
            </fieldset>

            <div class="form-actions">
                <button class="btn btn-primary btn-lg" type="submit">Crear mi cuenta</button>
                <a class="btn btn-ghost" href="<?= e(url('/auth/login.php')) ?>">Cancelar</a>
            </div>
        </form>
    </section>

    <aside class="card info-card">
        <h2>Antes de registrarse</h2>
        <ul class="check-list">
            <li>Tenga a mano su carnet de identidad.</li>
            <li>Use un teléfono móvil que esté a su nombre o bajo su control.</li>
            <li>Ubique su vivienda lo más exactamente posible.</li>
            <li>Las cuentas de cochero y operario las crea la administración.</li>
        </ul>
        <p class="privacy-note">Sus datos se usan únicamente para la gestión de servicios comunales y no se comparten con terceros.</p>
    </aside>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
