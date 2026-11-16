<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_roles(['CLIENTE', 'ADMIN']);
$isAdmin = $user['rol'] === 'ADMIN';
$pageTitle = $isAdmin ? 'Pagos y conciliación' : 'Registrar pago';
$errors = [];
$methods = ['TRANSFERMOVIL', 'ENZONA', 'EFECTIVO'];
$paymentConfig = db()->query('SELECT beneficiario, cuenta, qr_filename FROM configuracion_pagos WHERE id = 1')->fetch();

if (is_post()) {
    require_csrf();
    $decision = post_text('decision', 20);

    if ($isAdmin) {
        $paymentId = filter_var($_POST['pago_id'] ?? null, FILTER_VALIDATE_INT);
        $observation = post_text('observacion_admin', 500);

        if (!$paymentId || !in_array($decision, ['aprobar', 'rechazar'], true)) {
            flash('error', 'La decisión administrativa no es válida.');
            redirect('/pagos/registrar_pago.php');
        }
        if ($decision === 'rechazar' && $observation === '') {
            flash('error', 'Explique el motivo del rechazo para que el cliente pueda corregir el pago.');
            redirect('/pagos/registrar_pago.php');
        }

        $newStatus = $decision === 'aprobar' ? 'APROBADO' : 'RECHAZADO';
        $statement = db()->prepare(
            'UPDATE pagos
             SET estado = :estado, observacion_admin = :observacion,
                 validado_por = :admin, validado_en = :validado_en
             WHERE id = :id AND estado = "PENDIENTE"'
        );
        $statement->execute([
            ':estado' => $newStatus,
            ':observacion' => $observation !== '' ? $observation : null,
            ':admin' => (int) $user['id'],
            ':validado_en' => date('Y-m-d H:i:s'),
            ':id' => $paymentId,
        ]);

        if ($statement->rowCount() !== 1) {
            flash('warning', 'El pago ya había sido procesado o no existe.');
        } else {
            flash('success', 'Pago ' . ($newStatus === 'APROBADO' ? 'aprobado' : 'rechazado') . ' correctamente.');
        }
        redirect('/pagos/registrar_pago.php');
    }

    if ($decision !== 'crear') {
        abort_request(403, 'La acción solicitada no está permitida.');
    }

    $target = parse_payment_target(post_text('destino', 50));
    $method = post_text('metodo', 20);
    $amountRaw = trim((string) ($_POST['monto'] ?? ''));
    $operation = post_text('numero_operacion', 80);
    $reference = post_text('referencia', 150);
    $clientNote = post_text('observacion_cliente', 500);

    $formData = [
        'destino' => post_text('destino', 50),
        'metodo' => $method,
        'monto' => $amountRaw,
        'numero_operacion' => $operation,
        'referencia' => $reference,
        'observacion_cliente' => $clientNote,
    ];

    if (!$target) {
        $errors[] = 'Seleccione el contrato o servicio que desea pagar.';
    }
    if (!in_array($method, $methods, true)) {
        $errors[] = 'Seleccione un método de pago válido.';
    }

    $amount = filter_var($amountRaw, FILTER_VALIDATE_FLOAT);
    if ($amount === false || $amount <= 0 || $amount > 999999.99) {
        $errors[] = 'El monto debe ser mayor que cero y menor que 1 000 000 CUP.';
    }

    $validOperation = $operation === '' || (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{3,79}$/', $operation);
    if (!$validOperation) {
        $errors[] = 'El número de operación solo puede contener letras, números, punto, guion y guion bajo.';
    }
    if ($method !== 'EFECTIVO' && $operation === '') {
        $errors[] = 'Escriba el número de operación de Transfermóvil o EnZona.';
    }

    $targetLabel = '';
    if (!$errors && $target) {
        if ($target['tipo'] === 'contrato') {
            $targetStatement = db()->prepare(
                'SELECT c.id, c.tarifa_mensual, z.nombre AS zona
                 FROM contratos_desechos c
                 INNER JOIN zonas_calles z ON z.id = c.zona_calle_id
                 WHERE c.id = :id AND c.usuario_id = :usuario AND c.estado <> "CANCELADO"
                 LIMIT 1'
            );
            $targetStatement->execute([':id' => $target['id'], ':usuario' => (int) $user['id']]);
            $targetRow = $targetStatement->fetch();
            if ($targetRow) {
                $targetLabel = 'Contrato de desechos · ' . $targetRow['zona'];
            }
        } else {
            $targetStatement = db()->prepare(
                'SELECT id, fallecido_nombre
                 FROM servicios_funerarios
                 WHERE id = :id AND usuario_id = :usuario AND estado <> "CANCELADO"
                 LIMIT 1'
            );
            $targetStatement->execute([':id' => $target['id'], ':usuario' => (int) $user['id']]);
            $targetRow = $targetStatement->fetch();
            if ($targetRow) {
                $targetLabel = 'Servicio funerario · ' . $targetRow['fallecido_nombre'];
            }
        }

        if (!$targetRow) {
            $errors[] = 'El contrato o servicio seleccionado no pertenece a su cuenta o no está disponible.';
        }
    }

    if ($method === 'EFECTIVO' && $operation === '') {
        $operation = 'EFE-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
    }

    if (!$errors && $operation !== '') {
        $duplicate = db()->prepare(
            'SELECT id FROM pagos WHERE metodo = :metodo AND numero_operacion = :operacion LIMIT 1'
        );
        $duplicate->execute([':metodo' => $method, ':operacion' => $operation]);
        if ($duplicate->fetch()) {
            $errors[] = 'Ese número de operación ya fue registrado. Verifique el comprobante.';
        }
    }

    $receiptPath = null;
    $receiptFullPath = null;
    $upload = $_FILES['comprobante'] ?? null;
    if (!$errors && is_array($upload) && (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadError = (int) $upload['error'];
        if ($uploadError !== UPLOAD_ERR_OK) {
            $errors[] = $uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE
                ? 'La captura supera el tamaño permitido por el servidor.'
                : 'No fue posible recibir la captura. Intente nuevamente.';
        } elseif ((int) $upload['size'] > MAX_UPLOAD_BYTES) {
            $errors[] = 'La captura no puede superar 4 MB.';
        } elseif (!is_uploaded_file($upload['tmp_name'])) {
            $errors[] = 'El archivo de captura no es válido.';
        } else {
            $mime = null;
            if (class_exists('finfo')) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($upload['tmp_name']) ?: null;
            } elseif (function_exists('mime_content_type')) {
                $mime = mime_content_type($upload['tmp_name']) ?: null;
            }

            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'application/pdf' => 'pdf',
            ];

            if (!$mime || !isset($allowedMimes[$mime])) {
                $errors[] = 'La captura debe ser una imagen JPG, PNG, WEBP o un PDF.';
            } else {
                $relativeDirectory = date('Y') . '/' . date('m');
                $absoluteDirectory = COMPROBANTES_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDirectory);
                if (!is_dir($absoluteDirectory) && !mkdir($absoluteDirectory, 0775, true) && !is_dir($absoluteDirectory)) {
                    $errors[] = 'No fue posible preparar el almacenamiento de comprobantes.';
                } else {
                    $filename = bin2hex(random_bytes(16)) . '.' . $allowedMimes[$mime];
                    $receiptPath = $relativeDirectory . '/' . $filename;
                    $receiptFullPath = $absoluteDirectory . DIRECTORY_SEPARATOR . $filename;

                    if (!move_uploaded_file($upload['tmp_name'], $receiptFullPath)) {
                        $errors[] = 'No fue posible guardar la captura del comprobante.';
                        $receiptPath = null;
                        $receiptFullPath = null;
                    }
                }
            }
        }
    }

    if (!$errors) {
        if ($method === 'EFECTIVO' && $reference === '') {
            $reference = 'Ventanilla / cobrador';
        }

        try {
            $statement = db()->prepare(
                'INSERT INTO pagos
                    (usuario_id, contrato_id, servicio_funerario_id, metodo, monto, numero_operacion,
                     referencia, comprobante_path, estado, observacion_cliente, registrado_por)
                 VALUES
                    (:usuario, :contrato, :servicio, :metodo, :monto, :operacion,
                     :referencia, :comprobante, "PENDIENTE", :observacion, :registrado_por)'
            );
            $statement->execute([
                ':usuario' => (int) $user['id'],
                ':contrato' => $target['tipo'] === 'contrato' ? $target['id'] : null,
                ':servicio' => $target['tipo'] === 'servicio' ? $target['id'] : null,
                ':metodo' => $method,
                ':monto' => $amount,
                ':operacion' => $operation,
                ':referencia' => $reference !== '' ? $reference : null,
                ':comprobante' => $receiptPath,
                ':observacion' => $clientNote !== '' ? $clientNote : null,
                ':registrado_por' => (int) $user['id'],
            ]);

            flash('success', 'Pago registrado para ' . $targetLabel . '. Queda pendiente de conciliación por la administración.');
            redirect('/pagos/registrar_pago.php');
        } catch (PDOException $exception) {
            if ($receiptFullPath && is_file($receiptFullPath)) {
                @unlink($receiptFullPath);
            }
            error_log('Payment registration error: ' . $exception->getMessage());
            if ($exception->getCode() === '23000') {
                $errors[] = 'El número de operación ya existe. Verifique los datos.';
            } else {
                $errors[] = 'No fue posible registrar el pago. Intente nuevamente.';
            }
        }
    } elseif ($receiptFullPath && is_file($receiptFullPath)) {
        @unlink($receiptFullPath);
    }
}

$contractTargets = [];
$serviceTargets = [];
if (!$isAdmin) {
    $contractTargets = db()->prepare(
        'SELECT c.id, c.tarifa_mensual, z.nombre AS zona, c.numero_vivienda
         FROM contratos_desechos c
         INNER JOIN zonas_calles z ON z.id = c.zona_calle_id
         WHERE c.usuario_id = :usuario AND c.estado <> "CANCELADO"
         ORDER BY FIELD(c.estado, "ACTIVO", "PENDIENTE", "SUSPENDIDO"), z.nombre'
    );
    $contractTargets->execute([':usuario' => (int) $user['id']]);
    $contractTargets = $contractTargets->fetchAll();

    $serviceTargetsStatement = db()->prepare(
        'SELECT id, fallecido_nombre, presupuesto, estado
         FROM servicios_funerarios
         WHERE usuario_id = :usuario AND estado <> "CANCELADO"
         ORDER BY created_at DESC'
    );
    $serviceTargetsStatement->execute([':usuario' => (int) $user['id']]);
    $serviceTargets = $serviceTargetsStatement->fetchAll();
}

$targetMap = [];
foreach ($contractTargets as $targetRow) {
    $targetMap['contrato:' . $targetRow['id']] = (float) $targetRow['tarifa_mensual'];
}
foreach ($serviceTargets as $targetRow) {
    $targetMap['servicio:' . $targetRow['id']] = (float) $targetRow['presupuesto'];
}

$formData = $formData ?? [
    'destino' => '',
    'metodo' => 'TRANSFERMOVIL',
    'monto' => '',
    'numero_operacion' => '',
    'referencia' => '',
    'observacion_cliente' => '',
];

$requestedTarget = post_text('destino', 50);
if ($requestedTarget === '' && isset($_GET['destino'])) {
    $requestedTarget = clean_text($_GET['destino'], 50);
}
if (isset($targetMap[$requestedTarget])) {
    $formData['destino'] = $requestedTarget;
    if ($formData['monto'] === '') {
        $formData['monto'] = number_format($targetMap[$requestedTarget], 2, '.', '');
    }
}

$pendingPayments = [];
$historicalPayments = [];
$clientPayments = [];

if ($isAdmin) {
    $pendingPayments = db()->query(
        'SELECT p.*, u.nombre, u.apellidos, u.carnet_identidad, u.telefono,
                c.id AS contrato_id, z.nombre AS zona,
                s.id AS servicio_funerario_id, s.fallecido_nombre
         FROM pagos p
         INNER JOIN usuarios u ON u.id = p.usuario_id
         LEFT JOIN contratos_desechos c ON c.id = p.contrato_id
         LEFT JOIN zonas_calles z ON z.id = c.zona_calle_id
         LEFT JOIN servicios_funerarios s ON s.id = p.servicio_funerario_id
         WHERE p.estado = "PENDIENTE"
         ORDER BY p.created_at ASC
         LIMIT 100'
    )->fetchAll();

    $historicalPayments = db()->query(
        'SELECT p.*, u.nombre, u.apellidos,
                c.id AS contrato_id, z.nombre AS zona,
                s.id AS servicio_funerario_id, s.fallecido_nombre
         FROM pagos p
         INNER JOIN usuarios u ON u.id = p.usuario_id
         LEFT JOIN contratos_desechos c ON c.id = p.contrato_id
         LEFT JOIN zonas_calles z ON z.id = c.zona_calle_id
         LEFT JOIN servicios_funerarios s ON s.id = p.servicio_funerario_id
         WHERE p.estado <> "PENDIENTE"
         ORDER BY p.validado_en DESC, p.created_at DESC
         LIMIT 60'
    )->fetchAll();
} else {
    $clientPaymentsStatement = db()->prepare(
        'SELECT p.*, z.nombre AS zona, s.fallecido_nombre
         FROM pagos p
         LEFT JOIN contratos_desechos c ON c.id = p.contrato_id
         LEFT JOIN zonas_calles z ON z.id = c.zona_calle_id
         LEFT JOIN servicios_funerarios s ON s.id = p.servicio_funerario_id
         WHERE p.usuario_id = :usuario
         ORDER BY p.created_at DESC
         LIMIT 50'
    );
    $clientPaymentsStatement->execute([':usuario' => (int) $user['id']]);
    $clientPayments = $clientPaymentsStatement->fetchAll();
}

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow"><?= $isAdmin ? 'Administración de cobros' : 'Facturación' ?></p>
        <h1><?= $isAdmin ? 'Conciliación de pagos' : 'Registrar un pago' ?></h1>
        <p class="lead">
            <?= $isAdmin
                ? 'Verifique las operaciones reportadas por los clientes y apruebe o rechace cada comprobante.'
                : 'Registre su operación de Transfermóvil, EnZona o efectivo. La administración confirmará el pago.' ?>
        </p>
    </div>
    <a class="btn btn-ghost" href="<?= e(url($isAdmin ? '/admin/dashboard.php' : '/cliente/dashboard.php')) ?>">Volver al panel</a>
</div>

<?php if ($isAdmin): ?>
    <div class="container">
        <?php if ($errors): ?>
            <div class="alert alert-error" role="alert">
                <ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <section class="section-heading section-heading-left">
            <p class="eyebrow">Por conciliar</p>
            <h2><?= count($pendingPayments) ?> pago(s) pendiente(s)</h2>
        </section>

        <?php if (!$pendingPayments): ?>
            <div class="card empty-state">
                <h3>No hay pagos pendientes</h3>
                <p>Todas las operaciones reportadas han sido revisadas.</p>
            </div>
        <?php else: ?>
            <div class="review-list">
                <?php foreach ($pendingPayments as $payment): ?>
                    <article class="review-card">
                        <div class="review-head">
                            <div>
                                <span class="badge badge-tipo"><?= e(payment_method_label((string) $payment['metodo'])) ?></span>
                                <?= status_badge((string) $payment['estado']) ?>
                                <h3><?= e(format_money($payment['monto'])) ?></h3>
                                <p class="review-target"><?= e(payment_target_description($payment)) ?></p>
                            </div>
                            <div class="review-meta">
                                <strong><?= e($payment['nombre'] . ' ' . $payment['apellidos']) ?></strong>
                                <small>CI <?= e($payment['carnet_identidad']) ?> · <?= e($payment['telefono']) ?></small>
                                <small><?= e(format_datetime($payment['created_at'])) ?></small>
                            </div>
                        </div>

                        <dl class="review-details">
                            <div><dt>Operación</dt><dd><?= e($payment['numero_operacion'] ?: '—') ?></dd></div>
                            <div><dt>Referencia</dt><dd><?= e($payment['referencia'] ?: '—') ?></dd></div>
                            <div><dt>Nota del cliente</dt><dd><?= e($payment['observacion_cliente'] ?: '—') ?></dd></div>
                            <div>
                                <dt>Comprobante</dt>
                                <dd>
                                    <?php if ($payment['comprobante_path']): ?>
                                        <a class="text-link" href="<?= e(url('/pagos/comprobante.php?id=' . $payment['id'])) ?>" target="_blank" rel="noopener">Ver captura</a>
                                    <?php else: ?>
                                        Sin captura
                                    <?php endif; ?>
                                </dd>
                            </div>
                        </dl>

                        <form action="<?= e(url('/pagos/registrar_pago.php')) ?>" method="post" class="review-form" data-disable-on-submit>
                            <?= csrf_field() ?>
                            <input type="hidden" name="pago_id" value="<?= (int) $payment['id'] ?>">
                            <div class="field">
                                <label for="obs-<?= (int) $payment['id'] ?>">Observación administrativa</label>
                                <input id="obs-<?= (int) $payment['id'] ?>" name="observacion_admin" type="text"
                                       maxlength="500" placeholder="Obligatoria si rechaza el pago">
                            </div>
                            <div class="review-actions">
                                <button class="btn btn-primary" type="submit" name="decision" value="aprobar">Aprobar pago</button>
                                <button class="btn btn-danger" type="submit" name="decision" value="rechazar">Rechazar</button>
                            </div>
                        </form>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <section class="section-heading section-heading-left section-gap">
            <p class="eyebrow">Historial</p>
            <h2>Pagos procesados</h2>
        </section>
        <div class="table-wrap card">
            <table class="data-table">
                <thead><tr><th>Cliente</th><th>Destino</th><th>Método / operación</th><th>Monto</th><th>Estado</th><th>Validado</th></tr></thead>
                <tbody>
                    <?php if (!$historicalPayments): ?>
                        <tr><td colspan="6" class="empty-cell">No hay pagos procesados.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($historicalPayments as $payment): ?>
                        <tr>
                            <td><?= e($payment['nombre'] . ' ' . $payment['apellidos']) ?></td>
                            <td><?= e(payment_target_description($payment)) ?></td>
                            <td><?= e(payment_method_label((string) $payment['metodo'])) ?><br><small><?= e($payment['numero_operacion'] ?: '—') ?></small></td>
                            <td><?= e(format_money($payment['monto'])) ?></td>
                            <td><?= status_badge((string) $payment['estado']) ?></td>
                            <td><?= e(format_datetime($payment['validado_en'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php else: ?>
    <div class="container form-layout form-layout-wide">
        <section class="card">
            <?php if ($errors): ?>
                <div class="alert alert-error" role="alert">
                    <div>
                        <strong>Revise el pago:</strong>
                        <ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!$targetMap): ?>
                <div class="empty-state">
                    <h2>No tiene servicios pendientes de pago</h2>
                    <p>Primero solicite un contrato de desechos o un servicio funerario.</p>
                    <div class="hero-actions">
                        <a class="btn btn-primary" href="<?= e(url('/cliente/contratos.php')) ?>">Solicitar contrato</a>
                        <a class="btn btn-secondary" href="<?= e(url('/servicios/funerario.php')) ?>">Servicio funerario</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="card-head">
                    <div>
                        <p class="eyebrow">Nueva operación</p>
                        <h2>Datos del pago</h2>
                    </div>
                </div>

                <form action="<?= e(url('/pagos/registrar_pago.php')) ?>" method="post" enctype="multipart/form-data"
                      class="form-stack" data-payment-form data-disable-on-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="decision" value="crear">

                    <div class="field">
                        <label for="destino">¿Qué desea pagar? <span class="required">*</span></label>
                        <select id="destino" name="destino" required data-payment-target>
                            <option value="">Seleccione un contrato o servicio</option>
                            <?php if ($contractTargets): ?>
                                <optgroup label="Contratos de desechos">
                                    <?php foreach ($contractTargets as $targetRow): ?>
                                        <option value="contrato:<?= (int) $targetRow['id'] ?>"
                                                data-amount="<?= e(number_format((float) $targetRow['tarifa_mensual'], 2, '.', '')) ?>"
                                                <?= selected($formData['destino'], 'contrato:' . $targetRow['id']) ?>>
                                            <?= e($targetRow['zona']) ?> · #<?= e($targetRow['numero_vivienda']) ?> · <?= e(format_money($targetRow['tarifa_mensual'])) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                            <?php if ($serviceTargets): ?>
                                <optgroup label="Servicios funerarios">
                                    <?php foreach ($serviceTargets as $targetRow): ?>
                                        <option value="servicio:<?= (int) $targetRow['id'] ?>"
                                                data-amount="<?= e(number_format((float) $targetRow['presupuesto'], 2, '.', '')) ?>"
                                                <?= selected($formData['destino'], 'servicio:' . $targetRow['id']) ?>>
                                            <?= e($targetRow['fallecido_nombre']) ?> · <?= e(format_money($targetRow['presupuesto'])) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label for="metodo">Método de pago <span class="required">*</span></label>
                            <select id="metodo" name="metodo" required data-payment-method>
                                <?php foreach ($methods as $method): ?>
                                    <option value="<?= e($method) ?>"<?= selected($formData['metodo'], $method) ?>><?= e(payment_method_label($method)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label for="monto">Monto (CUP) <span class="required">*</span></label>
                            <input id="monto" name="monto" type="number" min="0.01" max="999999.99" step="0.01"
                                   inputmode="decimal" required value="<?= e($formData['monto']) ?>" data-payment-amount>
                        </div>
                        <div class="payment-qr-inline" data-payment-qr hidden>
                            <strong>Pague con Transfermóvil</strong>
                            <?php if (!empty($paymentConfig['qr_filename'])): ?>
                                <img src="<?= e(url('/pagos/qr_transfermovil.php')) ?>" alt="Código QR de Transfermóvil">
                            <?php else: ?>
                                <p class="hint">El código QR aún no está configurado. Solicítelo a la administración.</p>
                            <?php endif; ?>
                            <?php if (!empty($paymentConfig['beneficiario'])): ?><span><?= e($paymentConfig['beneficiario']) ?></span><?php endif; ?>
                            <?php if (!empty($paymentConfig['cuenta'])): ?><span>Cuenta o teléfono: <?= e($paymentConfig['cuenta']) ?></span><?php endif; ?>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label for="numero_operacion">Número de operación / recibo <span class="required" data-digital-required-mark>*</span></label>
                            <input id="numero_operacion" name="numero_operacion" type="text" maxlength="80"
                                   value="<?= e($formData['numero_operacion']) ?>" data-payment-operation
                                   placeholder="Ej.: TM-2026-000123">
                            <p class="hint" data-payment-operation-hint>Obligatorio para Transfermóvil y EnZona.</p>
                        </div>
                        <div class="field">
                            <label for="referencia">Referencia o concepto</label>
                            <input id="referencia" name="referencia" type="text" maxlength="150"
                                   value="<?= e($formData['referencia']) ?>" placeholder="Ej.: pago mensual de marzo">
                        </div>
                    </div>

                    <div class="field">
                        <label for="comprobante">Captura del comprobante <span class="optional">(opcional)</span></label>
                        <input id="comprobante" name="comprobante" type="file" accept="image/jpeg,image/png,image/webp,application/pdf">
                        <p class="hint">JPG, PNG, WEBP o PDF. Máximo 4 MB. El archivo se guarda con acceso restringido.</p>
                    </div>

                    <div class="field">
                        <label for="observacion_cliente">Nota para la administración</label>
                        <textarea id="observacion_cliente" name="observacion_cliente" rows="2" maxlength="500"
                                  placeholder="Ej.: transferencia realizada desde el móvil del titular"><?= e($formData['observacion_cliente']) ?></textarea>
                    </div>

                    <div class="payment-instructions">
                        <strong>Antes de registrar:</strong>
                        <p>Realice primero la transferencia o el pago en ventanilla y después registre aquí el número exacto de la operación. La aprobación no es automática.</p>
                    </div>

                    <div class="form-actions">
                        <button class="btn btn-primary btn-lg" type="submit">Registrar pago</button>
                        <span class="hint">Solo se aceptan operaciones de su propia cuenta.</span>
                    </div>
                </form>
            <?php endif; ?>
        </section>

        <aside class="card info-card">
            <h2>Métodos disponibles</h2>
            <dl class="detail-list">
                <div><dt>Transfermóvil</dt><dd>Registre el ID de la transacción.</dd></div>
                <div><dt>EnZona</dt><dd>Registre el número de operación.</dd></div>
                <div><dt>Efectivo</dt><dd>Recibo de ventanilla o cobrador.</dd></div>
            </dl>
            <p class="privacy-note">La captura del comprobante solo puede verla usted y la administración de Servicios Comunales.</p>
        </aside>
    </div>

    <div class="container section-gap">
        <div class="section-heading section-heading-left">
            <p class="eyebrow">Historial</p>
            <h2>Mis pagos</h2>
        </div>
        <?php if (!$clientPayments): ?>
            <div class="card empty-state"><p>No ha registrado pagos todavía.</p></div>
        <?php else: ?>
            <div class="payment-list">
                <?php foreach ($clientPayments as $payment): ?>
                    <article class="payment-card">
                        <div>
                            <div class="payment-title">
                                <?= status_badge((string) $payment['estado']) ?>
                                <span class="badge badge-tipo"><?= e(payment_method_label((string) $payment['metodo'])) ?></span>
                            </div>
                            <h3><?= e(format_money($payment['monto'])) ?></h3>
                            <p class="hint"><?= e(payment_target_description($payment)) ?> · <?= e(format_datetime($payment['created_at'])) ?></p>
                            <p class="hint">Operación: <?= e($payment['numero_operacion'] ?: '—') ?></p>
                            <?php if ($payment['observacion_admin']): ?>
                                <p class="payment-admin-note"><strong>Respuesta:</strong> <?= e($payment['observacion_admin']) ?></p>
                            <?php endif; ?>
                            <?php if ($payment['comprobante_path']): ?>
                                <a class="text-link" href="<?= e(url('/pagos/comprobante.php?id=' . $payment['id'])) ?>" target="_blank" rel="noopener">Ver comprobante</a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
