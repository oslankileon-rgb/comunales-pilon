<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_auth();

$pageTitle = 'Mi perfil';
$pageDescription = 'Actualice su teléfono de contacto, la dirección de su vivienda y la contraseña de su cuenta.';

$contactErrors = [];
$addressErrors = [];
$passwordErrors = [];

/*
 * La cuenta se vuelve a leer de la base porque current_user() no devuelve
 * la fecha de alta ni el hash de la contraseña.
 */
$accountStatement = db()->prepare(
    'SELECT id, nombre, apellidos, carnet_identidad, telefono, calle_reparto,
            numero_vivienda, entrecalles, latitud, longitud, rol, activo,
            ultimo_acceso, created_at
     FROM usuarios
     WHERE id = :id
     LIMIT 1'
);
$accountStatement->execute([':id' => (int) $user['id']]);
$account = $accountStatement->fetch();

if (!$account) {
    logout_user();
    flash('warning', 'Su cuenta ya no está disponible. Inicie sesión nuevamente.');
    redirect('/auth/login.php');
}

$activeContracts = 0;
if ($account['rol'] === 'CLIENTE') {
    $contractStatement = db()->prepare(
        'SELECT COUNT(*) FROM contratos_desechos WHERE usuario_id = :id AND estado = "ACTIVO"'
    );
    $contractStatement->execute([':id' => (int) $account['id']]);
    $activeContracts = (int) $contractStatement->fetchColumn();
}

/*
 * La dirección se copia al crear un contrato y define la ruta del cochero.
 * Mientras exista un contrato activo, el cambio lo hace la oficina para no
 * dejar la hoja de ruta apuntando a una vivienda distinta.
 */
$canEditAddress = !($account['rol'] === 'CLIENTE' && $activeContracts > 0);

$contact = [
    'telefono' => (string) $account['telefono'],
];

$address = [
    'calle_reparto' => (string) $account['calle_reparto'],
    'numero_vivienda' => (string) $account['numero_vivienda'],
    'entrecalles' => (string) $account['entrecalles'],
    'latitud' => (string) $account['latitud'],
    'longitud' => (string) $account['longitud'],
];

if (is_post()) {
    require_csrf();
    $action = post_text('action', 20);

    if ($action === 'contacto') {
        $contact['telefono'] = post_text('telefono', 20);
        $phone = normalize_phone($contact['telefono']);

        if ($phone === null) {
            $contactErrors[] = 'El teléfono móvil debe tener 8 dígitos y comenzar por 5.';
        }

        if (!$contactErrors) {
            db()->prepare('UPDATE usuarios SET telefono = :telefono WHERE id = :id')->execute([
                ':telefono' => $phone,
                ':id' => (int) $account['id'],
            ]);

            flash('success', 'Teléfono de contacto actualizado. La caja usará este número para verificar sus pagos.');
            redirect('/perfil.php');
        }
    } elseif ($action === 'direccion') {
        if (!$canEditAddress) {
            $addressErrors[] = 'Tiene un contrato de desechos activo: la dirección la actualiza la oficina de Servicios Comunales para no alterar la ruta de recogida.';
        }

        foreach (['calle_reparto' => 150, 'numero_vivienda' => 30, 'entrecalles' => 150] as $field => $limit) {
            $address[$field] = post_text($field, $limit);
        }
        $address['latitud'] = trim((string) ($_POST['latitud'] ?? ''));
        $address['longitud'] = trim((string) ($_POST['longitud'] ?? ''));

        if ($address['calle_reparto'] === '' || $address['numero_vivienda'] === '' || $address['entrecalles'] === '') {
            $addressErrors[] = 'Complete la calle, el número de vivienda y las entrecalles.';
        }
        if (!valid_coordinates($address['latitud'], $address['longitud'])) {
            $addressErrors[] = 'Seleccione la ubicación de su vivienda en el mapa.';
        }

        if (!$addressErrors) {
            db()->prepare(
                'UPDATE usuarios
                 SET calle_reparto = :calle, numero_vivienda = :numero, entrecalles = :entrecalles,
                     latitud = :latitud, longitud = :longitud
                 WHERE id = :id'
            )->execute([
                ':calle' => $address['calle_reparto'],
                ':numero' => $address['numero_vivienda'],
                ':entrecalles' => $address['entrecalles'],
                ':latitud' => $address['latitud'],
                ':longitud' => $address['longitud'],
                ':id' => (int) $account['id'],
            ]);

            flash('success', 'Dirección actualizada. Se usará en las próximas solicitudes de contrato.');
            redirect('/perfil.php');
        }
    } elseif ($action === 'password') {
        $current = (string) ($_POST['password_actual'] ?? '');
        $new = (string) ($_POST['password_nueva'] ?? '');
        $confirm = (string) ($_POST['password_confirmar'] ?? '');

        /*
         * Límite simple de intentos en la propia sesión: evita que alguien con
         * una sesión abierta pruebe contraseñas actuales sin límite.
         */
        $now = time();
        $attempts = isset($_SESSION['_pwd_attempts']) && is_array($_SESSION['_pwd_attempts'])
            ? $_SESSION['_pwd_attempts']
            : [];
        $attempts = array_values(array_filter($attempts, static function ($stamp) use ($now) {
            return $now - (int) $stamp < 900;
        }));

        $hashStatement = db()->prepare('SELECT password_hash FROM usuarios WHERE id = :id LIMIT 1');
        $hashStatement->execute([':id' => (int) $account['id']]);
        $hash = (string) $hashStatement->fetchColumn();

        if (count($attempts) >= 5) {
            $passwordErrors[] = 'Demasiados intentos fallidos. Espere 15 minutos o pida a la administración que restablezca su contraseña.';
        } else {
            if ($current === '' || $hash === '' || !password_verify($current, $hash)) {
                $passwordErrors[] = 'La contraseña actual no es correcta.';
                $attempts[] = $now;
            }
            $_SESSION['_pwd_attempts'] = $attempts;

            $strengthError = password_strength_error($new);
            if ($strengthError !== null) {
                $passwordErrors[] = $strengthError;
            }
            if ($new !== $confirm) {
                $passwordErrors[] = 'La confirmación no coincide con la nueva contraseña.';
            }
            if (!$passwordErrors && $current === $new) {
                $passwordErrors[] = 'La nueva contraseña debe ser distinta de la actual.';
            }

            if (!$passwordErrors) {
                db()->prepare('UPDATE usuarios SET password_hash = :hash WHERE id = :id')->execute([
                    ':hash' => password_hash($new, PASSWORD_DEFAULT),
                    ':id' => (int) $account['id'],
                ]);

                unset($_SESSION['_pwd_attempts']);

                // Nueva sesión y nuevo token CSRF después de cambiar la clave.
                $_SESSION['_csrf'] = bin2hex(random_bytes(32));
                session_regenerate_id(true);

                flash('success', 'Contraseña actualizada. Use la nueva la próxima vez que inicie sesión.');
                redirect('/perfil.php');
            }
        }
    } else {
        abort_request(403, 'Acción no permitida.');
    }
}

$quickLinks = [];
if ($account['rol'] === 'CLIENTE') {
    $quickLinks = [
        ['/cliente/dashboard.php', 'Mi panel', 'Contratos, servicios y estado de sus pagos.'],
        ['/pagos/reportar_transferencia.php', 'Confirmar un pago', 'Reporte el número de la transferencia realizada.'],
        ['/servicios/funerario.php', 'Servicios funerarios', 'Solicitar o revisar una solicitud.'],
    ];
} elseif ($account['rol'] === 'CAJERO_COMUNALES') {
    $quickLinks = [
        ['/pagos/admin_confirmaciones.php', 'Confirmaciones', 'Aprobar o rechazar transferencias reportadas.'],
        ['/pagos/reporte_diario.php', 'Cierre del día', 'Resumen, CSV y documento para auditoría.'],
    ];
} elseif ($account['rol'] === 'COCHERO') {
    $quickLinks = [
        ['/cochero/hoja_ruta.php', 'Mi hoja de ruta', 'Zonas, contratos y marcas del día.'],
    ];
} elseif ($account['rol'] === 'OPERARIO_FUNERARIO') {
    $quickLinks = [
        ['/operario/servicios.php', 'Órdenes funerarias', 'Servicios asignados y en proceso.'],
    ];
} else {
    $quickLinks = [
        ['/admin/dashboard.php', 'Panel', 'Estado general del servicio.'],
        ['/admin/usuarios.php', 'Usuarios y roles', 'Crear cuentas y restablecer contraseñas.'],
        ['/admin/zonas.php', 'Zonas y calles', 'Territorio y orden de ruta.'],
        ['/admin/contratos.php', 'Contratos y tarifas', 'Aprobar solicitudes y ajustar precios.'],
    ];
}

if ($canEditAddress) {
    $pageStyles = ['assets/vendor/leaflet/leaflet.css'];
    $pageScripts = ['assets/vendor/leaflet/leaflet.js', 'assets/js/map-picker.js'];
}

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Cuenta personal</p>
        <h1>Mi perfil</h1>
        <p class="lead">
            Consulte sus datos, mantenga actualizado su teléfono de contacto y cambie su contraseña
            cuando lo necesite.
        </p>
    </div>
    <div class="page-head-actions">
        <a class="btn btn-ghost" href="<?= e(url(role_home((string) $account['rol']))) ?>">Volver a mi panel</a>
    </div>
</div>

<div class="container form-layout">
    <div class="form-stack">
        <section class="card">
            <div class="card-head">
                <div>
                    <p class="eyebrow">Identificación</p>
                    <h2>Datos de la cuenta</h2>
                </div>
                <span class="badge badge-rol"><?= e(role_label((string) $account['rol'])) ?></span>
            </div>

            <dl class="detail-list">
                <div>
                    <dt>Nombre</dt>
                    <dd><?= e($account['nombre'] . ' ' . $account['apellidos']) ?></dd>
                </div>
                <div>
                    <dt>Carnet</dt>
                    <dd><?= e($account['carnet_identidad']) ?></dd>
                </div>
                <div>
                    <dt>Teléfono</dt>
                    <dd><a href="tel:<?= e(phone_tel((string) $account['telefono'])) ?>"><?= e($account['telefono']) ?></a></dd>
                </div>
                <div>
                    <dt>Dirección</dt>
                    <dd>
                        <?= e($account['calle_reparto']) ?> #<?= e($account['numero_vivienda']) ?>
                        <br><small>Entre <?= e($account['entrecalles']) ?></small>
                    </dd>
                </div>
                <div>
                    <dt>Alta</dt>
                    <dd><?= e(format_date($account['created_at'])) ?></dd>
                </div>
                <div>
                    <dt>Último acceso</dt>
                    <dd><?= e($account['ultimo_acceso'] ? format_datetime($account['ultimo_acceso']) : 'Primer acceso pendiente') ?></dd>
                </div>
            </dl>

            <p class="hint" style="margin-top:.9rem">
                El nombre y el carnet de identidad solo los corrige la administración.
                Si alguno está mal, solicítelo en la oficina de Servicios Comunales.
            </p>
        </section>

        <section class="card">
            <div class="card-head">
                <div>
                    <p class="eyebrow">Contacto</p>
                    <h2>Teléfono móvil</h2>
                </div>
            </div>

            <?php if ($contactErrors): ?>
                <div class="alert alert-error" role="alert">
                    <div>
                        <strong>No se pudo guardar el teléfono:</strong>
                        <ul>
                            <?php foreach ($contactErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <form action="<?= e(url('/perfil.php')) ?>" method="post" class="form-grid form-stack-mobile" data-disable-on-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="contacto">

                <div class="field field-wide">
                    <label for="telefono">Teléfono móvil <span class="required">*</span></label>
                    <input id="telefono" name="telefono" type="tel" inputmode="tel" maxlength="20" required
                           value="<?= e($contact['telefono']) ?>" placeholder="Ej.: 55512345">
                    <p class="hint">
                        La caja compara este número con el SMS de Transfermóvil o EnZona al aprobar un pago.
                        Si cambia de número, actualícelo aquí de inmediato.
                    </p>
                </div>

                <div class="field field-submit">
                    <button class="btn btn-primary" type="submit">Guardar teléfono</button>
                </div>
            </form>
        </section>

        <section class="card">
            <div class="card-head">
                <div>
                    <p class="eyebrow">Vivienda</p>
                    <h2>Dirección y ubicación</h2>
                </div>
            </div>

            <?php if ($addressErrors): ?>
                <div class="alert alert-error" role="alert">
                    <div>
                        <strong>No se pudo guardar la dirección:</strong>
                        <ul>
                            <?php foreach ($addressErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($canEditAddress): ?>
                <form action="<?= e(url('/perfil.php')) ?>" method="post" class="form-grid form-stack-mobile" data-disable-on-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="direccion">

                    <div class="field">
                        <label for="calle_reparto">Calle o reparto <span class="required">*</span></label>
                        <input id="calle_reparto" name="calle_reparto" type="text" maxlength="150" required
                               value="<?= e($address['calle_reparto']) ?>" placeholder="Ej.: Calle José Martí">
                    </div>
                    <div class="field">
                        <label for="numero_vivienda">Número de vivienda <span class="required">*</span></label>
                        <input id="numero_vivienda" name="numero_vivienda" type="text" maxlength="30" required
                               value="<?= e($address['numero_vivienda']) ?>" placeholder="Ej.: 24 A">
                    </div>
                    <div class="field field-wide">
                        <label for="entrecalles">Entre calles <span class="required">*</span></label>
                        <input id="entrecalles" name="entrecalles" type="text" maxlength="150" required
                               value="<?= e($address['entrecalles']) ?>" placeholder="Ej.: Figueredo y Maceo">
                    </div>

                    <div class="field field-wide">
                        <label>Ubicación en el mapa</label>
                        <p class="hint">Toque el mapa para colocar el pin de su vivienda. Puede arrastrarlo para ajustar.</p>
                        <div id="map-picker" class="map map-picker"
                             data-center-lat="19.9058000" data-center-lng="-77.3210000" data-zoom="15"
                             role="application" aria-label="Mapa para seleccionar la ubicación de la vivienda"></div>
                        <input type="hidden" id="latitud" name="latitud" value="<?= e($address['latitud']) ?>">
                        <input type="hidden" id="longitud" name="longitud" value="<?= e($address['longitud']) ?>">
                        <div class="coords-bar">
                            <output id="coordenadas-salida" class="coords" aria-live="polite">
                                <?= $address['latitud'] !== '' && $address['longitud'] !== ''
                                    ? e($address['latitud'] . ', ' . $address['longitud'])
                                    : 'Sin ubicación seleccionada' ?>
                            </output>
                            <button type="button" class="btn btn-secondary btn-sm" data-geolocate>Usar mi ubicación</button>
                        </div>
                    </div>

                    <div class="field field-submit">
                        <button class="btn btn-primary" type="submit">Guardar dirección</button>
                    </div>
                </form>
                <p class="hint">
                    La dirección de un contrato ya activo no cambia con este formulario:
                    el contrato conserva la vivienda registrada y la ruta del cochero no se altera.
                </p>
            <?php else: ?>
                <p class="hint">
                    Tiene <strong><?= (int) $activeContracts ?></strong> contrato de desechos activo, por lo que la
                    dirección se actualiza desde la oficina de Servicios Comunales. Así la hoja de ruta del cochero
                    y el contrato siguen coincidiendo.
                </p>
                <dl class="detail-list">
                    <div>
                        <dt>Calle o reparto</dt>
                        <dd><?= e($address['calle_reparto']) ?></dd>
                    </div>
                    <div>
                        <dt>Número</dt>
                        <dd><?= e($address['numero_vivienda']) ?></dd>
                    </div>
                    <div>
                        <dt>Entrecalles</dt>
                        <dd><?= e($address['entrecalles']) ?></dd>
                    </div>
                    <div>
                        <dt>Ubicación</dt>
                        <dd><?= e($address['latitud'] . ', ' . $address['longitud']) ?></dd>
                    </div>
                </dl>
                <p class="hint" style="margin-top:.9rem">
                    Lleve su carnet de identidad a la oficina para solicitar el cambio de dirección.
                </p>
            <?php endif; ?>
        </section>
    </div>

    <aside class="form-stack">
        <section class="card">
            <div class="card-head">
                <div>
                    <p class="eyebrow">Seguridad</p>
                    <h2>Cambiar contraseña</h2>
                </div>
            </div>

            <?php if ($passwordErrors): ?>
                <div class="alert alert-error" role="alert">
                    <div>
                        <strong>No se cambió la contraseña:</strong>
                        <ul>
                            <?php foreach ($passwordErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <form action="<?= e(url('/perfil.php')) ?>" method="post" class="form-grid form-stack-mobile" data-disable-on-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="password">

                <div class="field field-wide">
                    <label for="password_actual">Contraseña actual <span class="required">*</span></label>
                    <div class="password-wrap">
                        <input id="password_actual" name="password_actual" type="password" required
                               autocomplete="current-password" placeholder="La que usa ahora">
                        <button type="button" class="password-toggle" data-password-toggle="password_actual"
                                aria-label="Mostrar contraseña actual">Ver</button>
                    </div>
                </div>
                <div class="field field-wide">
                    <label for="password_nueva">Nueva contraseña <span class="required">*</span></label>
                    <div class="password-wrap">
                        <input id="password_nueva" name="password_nueva" type="password" minlength="8" required
                               autocomplete="new-password" placeholder="Mínimo 8 caracteres">
                        <button type="button" class="password-toggle" data-password-toggle="password_nueva"
                                aria-label="Mostrar nueva contraseña">Ver</button>
                    </div>
                    <p class="hint">Al menos 8 caracteres, con letras y números.</p>
                </div>
                <div class="field field-wide">
                    <label for="password_confirmar">Repetir la nueva contraseña <span class="required">*</span></label>
                    <div class="password-wrap">
                        <input id="password_confirmar" name="password_confirmar" type="password" minlength="8" required
                               autocomplete="new-password" placeholder="Escríbala otra vez">
                        <button type="button" class="password-toggle" data-password-toggle="password_confirmar"
                                aria-label="Mostrar repetición de la contraseña">Ver</button>
                    </div>
                </div>

                <div class="field field-submit">
                    <button class="btn btn-primary" type="submit">Cambiar contraseña</button>
                </div>
            </form>

            <ul class="check-list" style="margin-top:1rem">
                <li>No comparta su contraseña con otras personas.</li>
                <li>No use su carnet, su teléfono ni el nombre del municipio como contraseña.</li>
                <li>Si alguien más la conoce, cámbiela ahora mismo.</li>
            </ul>
        </section>

        <section class="card">
            <div class="card-head">
                <div>
                    <p class="eyebrow">Atajos</p>
                    <h2>Accesos rápidos</h2>
                </div>
            </div>

            <ul class="check-list">
                <?php foreach ($quickLinks as $link): ?>
                    <li>
                        <a class="text-link" href="<?= e(url($link[0])) ?>"><?= e($link[1]) ?></a>
                        <br><small class="muted"><?= e($link[2]) ?></small>
                    </li>
                <?php endforeach; ?>
            </ul>

            <form action="<?= e(url('/auth/logout.php')) ?>" method="post" style="margin-top:1rem">
                <?= csrf_field() ?>
                <button class="btn btn-ghost" type="submit">Cerrar sesión en este dispositivo</button>
            </form>
        </section>
    </aside>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
