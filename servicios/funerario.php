<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_roles(['CLIENTE', 'ADMIN']);
$pageTitle = 'Servicios funerarios y cementerio';
$errors = [];
$today = new DateTimeImmutable('today');
$cementerios = [
    'Cementerio Municipal de Pilón',
    'Cementerio de Marea del Portillo',
];

$form = [
    'fallecido_nombre' => '',
    'fallecido_ci' => '',
    'cementerio' => $cementerios[0],
    'ubicacion_boveda' => '',
    'fecha_servicio' => '',
    'notas' => '',
];
$selectedServices = [];

if (is_post() && $user['rol'] === 'CLIENTE') {
    require_csrf();

    $form = [
        'fallecido_nombre' => post_text('fallecido_nombre', 180),
        'fallecido_ci' => post_text('fallecido_ci', 11),
        'cementerio' => post_text('cementerio', 180),
        'ubicacion_boveda' => post_text('ubicacion_boveda', 120),
        'fecha_servicio' => post_text('fecha_servicio', 10),
        'notas' => post_text('notas', 1000),
    ];

    $rawServices = $_POST['servicios'] ?? [];
    if (is_array($rawServices)) {
        foreach ($rawServices as $serviceId) {
            $id = filter_var($serviceId, FILTER_VALIDATE_INT);
            if ($id && $id > 0) {
                $selectedServices[] = (int) $id;
            }
        }
    }
    $selectedServices = array_values(array_unique($selectedServices));

    if (strlen($form['fallecido_nombre']) < 3) {
        $errors[] = 'Indique el nombre completo del fallecido.';
    }
    if (!valid_ci($form['fallecido_ci'])) {
        $errors[] = 'El carnet de identidad del fallecido debe tener 11 dígitos.';
    }
    if (!in_array($form['cementerio'], $cementerios, true)) {
        $errors[] = 'Seleccione un cementerio válido.';
    }
    if ($form['ubicacion_boveda'] === '') {
        $errors[] = 'Indique el número de cuartel, fosa o bóveda.';
    }

    $serviceDate = DateTimeImmutable::createFromFormat('!Y-m-d', $form['fecha_servicio']);
    if (!$serviceDate || $serviceDate->format('Y-m-d') !== $form['fecha_servicio']) {
        $errors[] = 'Seleccione una fecha válida para el servicio.';
    } elseif ($serviceDate < $today) {
        $errors[] = 'La fecha del servicio no puede estar en el pasado.';
    }

    if (!$selectedServices) {
        $errors[] = 'Seleccione al menos un servicio del catálogo.';
    }

    $catalogItems = [];
    if (!$errors) {
        $placeholders = [];
        $params = [];
        foreach ($selectedServices as $index => $serviceId) {
            $key = ':id' . $index;
            $placeholders[] = $key;
            $params[$key] = $serviceId;
        }

        $catalogStatement = db()->prepare(
            'SELECT s.id, s.nombre, s.categoria, s.precio, c.tipo_servicio
             FROM catalogo_servicios s
             INNER JOIN catalogo_categorias c ON c.codigo = s.categoria
             WHERE s.activo = 1 AND s.id IN (' . implode(', ', $placeholders) . ')
             ORDER BY c.orden, s.orden'
        );
        $catalogStatement->execute($params);
        $catalogItems = $catalogStatement->fetchAll();

        if (count($catalogItems) !== count($selectedServices)) {
            $errors[] = 'Uno de los servicios seleccionados ya no está disponible. Actualice la página.';
        }
    }

    if (!$errors) {
        $categories = array_values(array_unique(array_column($catalogItems, 'tipo_servicio')));
        $type = count($categories) > 1
            ? 'MIXTO'
            : ($categories[0] === 'MANTENIMIENTO_BOVEDA' ? 'MANTENIMIENTO_BOVEDA' : 'FUNERARIO');
        $budget = 0.0;
        foreach ($catalogItems as $item) {
            $budget += (float) $item['precio'];
        }
        $budget = round($budget, 2);

        $pdo = db();
        try {
            $pdo->beginTransaction();

            $serviceStatement = $pdo->prepare(
                'INSERT INTO servicios_funerarios
                    (usuario_id, tipo, fallecido_nombre, fallecido_ci, cementerio, ubicacion_boveda,
                     fecha_servicio, presupuesto, estado, notas)
                 VALUES
                    (:usuario, :tipo, :fallecido, :ci, :cementerio, :ubicacion,
                     :fecha, :presupuesto, "SOLICITADO", :notas)'
            );
            $serviceStatement->execute([
                ':usuario' => (int) $user['id'],
                ':tipo' => $type,
                ':fallecido' => $form['fallecido_nombre'],
                ':ci' => $form['fallecido_ci'],
                ':cementerio' => $form['cementerio'],
                ':ubicacion' => $form['ubicacion_boveda'],
                ':fecha' => $form['fecha_servicio'],
                ':presupuesto' => $budget,
                ':notas' => $form['notas'] !== '' ? $form['notas'] : null,
            ]);
            $serviceId = (int) $pdo->lastInsertId();

            $itemStatement = $pdo->prepare(
                'INSERT INTO servicios_funerarios_items
                    (servicio_id, catalogo_id, nombre_snapshot, precio_snapshot, cantidad, subtotal)
                 VALUES
                    (:servicio, :catalogo, :nombre, :precio, 1, :subtotal)'
            );
            foreach ($catalogItems as $item) {
                $itemStatement->execute([
                    ':servicio' => $serviceId,
                    ':catalogo' => (int) $item['id'],
                    ':nombre' => $item['nombre'],
                    ':precio' => $item['precio'],
                    ':subtotal' => $item['precio'],
                ]);
            }

            $pdo->commit();
            flash('success', 'Solicitud funeraria registrada. Presupuesto estimado: ' . format_money($budget) . '. Conserve el número de solicitud #' . $serviceId . '.');
            redirect('/servicios/funerario.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Funeral request error: ' . $exception->getMessage());
            $errors[] = 'No fue posible registrar la solicitud. Intente nuevamente.';
        }
    }
}

$catalog = db()->query(
    'SELECT s.id, s.codigo, s.nombre, s.descripcion, s.categoria, s.precio, s.unidad,
            c.nombre AS categoria_nombre, c.tipo_servicio, c.orden AS categoria_orden
     FROM catalogo_servicios s
     INNER JOIN catalogo_categorias c ON c.codigo = s.categoria
     WHERE s.activo = 1
     ORDER BY c.orden, c.nombre, s.orden, s.nombre'
)->fetchAll();

$catalogGroups = [];
foreach ($catalog as $item) {
    $catalogGroups[$item['categoria']][] = $item;
}

if ($user['rol'] === 'ADMIN') {
    $requestsStatement = db()->query(
        'SELECT s.*, u.nombre, u.apellidos, u.telefono,
                (SELECT GROUP_CONCAT(i.nombre_snapshot ORDER BY i.id SEPARATOR "||")
                 FROM servicios_funerarios_items i WHERE i.servicio_id = s.id) AS items
         FROM servicios_funerarios s
         INNER JOIN usuarios u ON u.id = s.usuario_id
         ORDER BY FIELD(s.estado, "SOLICITADO", "PAGADO", "EN_PROCESO", "FINALIZADO", "CANCELADO"), s.created_at DESC
         LIMIT 100'
    );
    $requests = $requestsStatement->fetchAll();
} else {
    $requestsStatement = db()->prepare(
        'SELECT s.*,
                (SELECT GROUP_CONCAT(i.nombre_snapshot ORDER BY i.id SEPARATOR "||")
                 FROM servicios_funerarios_items i WHERE i.servicio_id = s.id) AS items
         FROM servicios_funerarios s
         WHERE s.usuario_id = :usuario
         ORDER BY s.created_at DESC'
    );
    $requestsStatement->execute([':usuario' => (int) $user['id']]);
    $requests = $requestsStatement->fetchAll();
}

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Servicios funerarios y cementerio</p>
        <h1>Estar cerca, con respeto</h1>
        <p class="lead">Solicite los servicios funerarios y el mantenimiento de bóvedas del cementerio municipal, con presupuesto y seguimiento.</p>
    </div>
    <div class="page-head-actions">
        <?php if ($user['rol'] === 'ADMIN'): ?>
            <a class="btn btn-secondary" href="<?= e(url('/admin/servicios.php')) ?>">Gestionar catálogo</a>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e(url($user['rol'] === 'ADMIN' ? '/admin/dashboard.php' : '/cliente/dashboard.php')) ?>">Volver al panel</a>
    </div>
</div>

<div class="container">
    <?php if ($errors): ?>
        <div class="alert alert-error" role="alert">
            <div>
                <strong>No se pudo enviar la solicitud:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($user['rol'] === 'CLIENTE'): ?>
        <div class="form-layout form-layout-wide">
            <section class="card">
                <div class="card-head">
                    <div>
                        <p class="eyebrow">Nueva solicitud</p>
                        <h2>Datos del servicio</h2>
                    </div>
                    <span class="step-pill">Paso 1 de 1</span>
                </div>

                <form action="<?= e(url('/servicios/funerario.php')) ?>" method="post" class="form-stack"
                      data-service-form data-disable-on-submit>
                    <?= csrf_field() ?>

                    <fieldset>
                        <legend>Persona fallecida</legend>
                        <div class="form-grid">
                            <div class="field field-wide">
                                <label for="fallecido_nombre">Nombre y apellidos <span class="required">*</span></label>
                                <input id="fallecido_nombre" name="fallecido_nombre" type="text" maxlength="180" required
                                       value="<?= e($form['fallecido_nombre']) ?>">
                            </div>
                            <div class="field">
                                <label for="fallecido_ci">Carnet de identidad <span class="required">*</span></label>
                                <input id="fallecido_ci" name="fallecido_ci" type="text" inputmode="numeric" maxlength="11"
                                       pattern="[0-9]{11}" required value="<?= e($form['fallecido_ci']) ?>">
                            </div>
                            <div class="field">
                                <label for="fecha_servicio">Fecha del servicio <span class="required">*</span></label>
                                <input id="fecha_servicio" name="fecha_servicio" type="date" required
                                       min="<?= e($today->format('Y-m-d')) ?>" value="<?= e($form['fecha_servicio']) ?>">
                            </div>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>Ubicación</legend>
                        <div class="form-grid">
                            <div class="field">
                                <label for="cementerio">Cementerio <span class="required">*</span></label>
                                <select id="cementerio" name="cementerio" required>
                                    <?php foreach ($cementerios as $cementerio): ?>
                                        <option value="<?= e($cementerio) ?>"<?= selected($form['cementerio'], $cementerio) ?>><?= e($cementerio) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="ubicacion_boveda">Cuartel, fosa o bóveda <span class="required">*</span></label>
                                <input id="ubicacion_boveda" name="ubicacion_boveda" type="text" maxlength="120" required
                                       value="<?= e($form['ubicacion_boveda']) ?>" placeholder="Ej.: Cuartel 2, bóveda 18">
                            </div>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>Servicios solicitados</legend>
                        <div class="catalog-total">
                            <span>Presupuesto estimado</span>
                            <strong data-service-total><?= e(format_money(0)) ?></strong>
                        </div>

                        <?php foreach ($catalogGroups as $groupItems): ?>
                            <div class="catalog-group">
                                <h3><?= e($groupItems[0]['categoria_nombre']) ?></h3>
                                <div class="catalog-options">
                                <?php foreach ($groupItems as $item): ?>
                                    <label class="catalog-option">
                                        <input type="checkbox" name="servicios[]" value="<?= (int) $item['id'] ?>"
                                               data-service-price="<?= e($item['precio']) ?>"
                                               <?= checked(in_array((int) $item['id'], $selectedServices, true)) ?>>
                                        <span class="catalog-option-body">
                                            <span class="catalog-option-top">
                                                <strong><?= e($item['nombre']) ?></strong>
                                                <span><?= e(format_money($item['precio'])) ?></span>
                                            </span>
                                            <small><?= e($item['descripcion']) ?></small>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </fieldset>

                    <div class="field">
                        <label for="notas">Indicaciones adicionales</label>
                        <textarea id="notas" name="notas" rows="3" maxlength="1000"
                                  placeholder="Horario, contacto, condiciones especiales de la bóveda..."><?= e($form['notas']) ?></textarea>
                    </div>

                    <div class="form-actions">
                        <button class="btn btn-primary btn-lg" type="submit">Enviar solicitud</button>
                        <span class="hint">El presupuesto final se confirma en la oficina de Servicios Comunales.</span>
                    </div>
                </form>
            </section>

            <aside class="card info-card">
                <h2>Acompañamiento</h2>
                <p>Una vez enviada la solicitud, la administración asignará un operario y confirmará el presupuesto.</p>
                <ul class="check-list">
                    <li>El servicio puede pagarse por Transfermóvil, EnZona o efectivo.</li>
                    <li>Conserve el número de operación bancaria.</li>
                    <li>El seguimiento estará disponible en su panel.</li>
                </ul>
                <div class="contact-box">
                    <strong>Oficina de Servicios Comunales</strong>
                    <p>Pilón, Granma</p>
                    <p class="hint">Atención de lunes a viernes.</p>
                </div>
            </aside>
        </div>
    <?php else: ?>
        <div class="alert alert-info" role="status">
            <span>Vista administrativa: aquí puede consultar todas las solicitudes. La gestión de estado se realiza desde el panel operativo.</span>
        </div>
    <?php endif; ?>
</div>

<div class="container section-gap">
    <div class="section-heading section-heading-left">
        <p class="eyebrow"><?= $user['rol'] === 'ADMIN' ? 'Todas las solicitudes' : 'Seguimiento' ?></p>
        <h2><?= $user['rol'] === 'ADMIN' ? 'Solicitudes funerarias' : 'Mis solicitudes' ?></h2>
    </div>

    <?php if (!$requests): ?>
        <div class="card empty-state">
            <h3>No hay solicitudes registradas</h3>
            <p><?= $user['rol'] === 'ADMIN' ? 'Las nuevas solicitudes de los clientes aparecerán aquí.' : 'Puede crear una solicitud desde el formulario superior.' ?></p>
        </div>
    <?php else: ?>
        <div class="request-list">
            <?php foreach ($requests as $request): ?>
                <article class="request-card">
                    <div class="request-main">
                        <div class="request-title">
                            <span class="badge badge-tipo"><?= e(service_type_label((string) $request['tipo'])) ?></span>
                            <?= status_badge((string) $request['estado']) ?>
                            <span class="request-id">Solicitud #<?= (int) $request['id'] ?></span>
                        </div>
                        <h3><?= e($request['fallecido_nombre']) ?></h3>
                        <p class="hint">CI <?= e($request['fallecido_ci']) ?> · <?= e($request['cementerio']) ?> · <?= e($request['ubicacion_boveda']) ?></p>
                        <p class="request-items"><?= e(str_replace('||', ' · ', (string) ($request['items'] ?? 'Sin detalle'))) ?></p>
                        <?php if ($request['notas']): ?><p class="request-notes"><?= e($request['notas']) ?></p><?php endif; ?>
                        <?php if ($user['rol'] === 'ADMIN'): ?>
                            <p class="hint">Solicita: <?= e($request['nombre'] . ' ' . $request['apellidos']) ?> · <?= e($request['telefono']) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="request-side">
                        <span class="request-date"><?= e(format_date($request['fecha_servicio'])) ?></span>
                        <strong class="request-budget"><?= e(format_money($request['presupuesto'])) ?></strong>
                        <span class="hint">Creada <?= e(format_datetime($request['created_at'])) ?></span>
                        <?php
                        $confirmationType = $request['tipo'] === 'MANTENIMIENTO_BOVEDA'
                            ? 'MANTENIMIENTO_BOVEDA'
                            : 'SERVICIO_FUNERARIO';
                        $paymentBlocked = in_array($request['estado'], ['CANCELADO', 'FINALIZADO', 'PAGADO'], true);
                        ?>
                        <?php if ($user['rol'] === 'CLIENTE' && !$paymentBlocked): ?>
                            <a class="btn btn-secondary btn-sm"
                               href="<?= e(url('/pagos/reportar_transferencia.php?destino=' . $confirmationType . ':' . $request['id'])) ?>">Confirmar transferencia</a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="container section-gap">
    <div class="section-heading section-heading-left">
        <p class="eyebrow">Tarifario</p>
        <h2>Catálogo completo</h2>
    </div>
    <div class="table-wrap card">
        <table class="data-table">
            <thead>
                <tr><th>Servicio</th><th>Categoría</th><th>Unidad</th><th class="text-right">Precio</th></tr>
            </thead>
            <tbody>
                <?php foreach ($catalog as $item): ?>
                    <tr>
                        <td><strong><?= e($item['nombre']) ?></strong><br><small><?= e($item['descripcion']) ?></small></td>
                        <td><?= e($item['categoria_nombre']) ?></td>
                        <td><?= e($item['unidad']) ?></td>
                        <td class="text-right"><?= e(format_money($item['precio'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="hint">Los precios son datos de demostración y deben validarse contra el tarifario oficial vigente.</p>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
